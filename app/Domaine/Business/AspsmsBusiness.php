<?php

namespace App\Domaine\Business;

use App\Domaine\Exceptions\ArrayException;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\AspsmsParam;
use App\Models\Sms;
use App\Models\SmsNumero;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AspsmsBusiness
{
    private const WEBAPI_URL = 'https://webapi.aspsms.com/';

    public static function updateParams($data)
    {
        // Check validity of the account
        AspsmsParam::updateOrCreate([], [
            'username' => Crypt::encryptString($data['username']),
            'password' => Crypt::encryptString($data['password']),
            'origin' => $data['origin'] ?? 'GestSIS',
        ]);
        $params = self::getParams();

        // À l'enregistrement, un compte invalide reste une erreur signalée à l'utilisateur
        if (isset($params['credit_error'])) {
            throw new ArrayException([], $params['credit_error']);
        }

        return $params;
    }

    public static function send($data, $sisKey)
    {
        // TODO: A corriger, sans conversion en ascii, apostrophes manquantes
        $message = iconv('UTF-8', 'ASCII//TRANSLIT', $data['message']);
        $origin = "GestSIS"; // $data['origin']; // Pas pour le moment
        $differe = $data['differe'];
        $date = $data['date'] ?? "";
        if ($differe) {
            $date = Carbon::parse($date, "Europe/Zurich")->toIso8601String();
        }

        try {
            $params = AspsmsParam::first();
            if (!$params) {
                throw new InvalidActionException([], 'ASPSMS non configuré');
            }
            $username = Crypt::decryptString($params->username);
            $password = Crypt::decryptString($params->password);

            // Préfixé par la clé du SIS pour rester unique sur un compte ASPSMS partagé
            $smsNumeros = collect($data['contacts'])->map(fn($contact) => [
                'numero' => $contact['numero'],
                'sapeur_id' => $contact['sapeurId'] ?? null,
                'transaction_reference' => $sisKey . '-' . Str::ulid(),
            ])->toArray();

            $response = self::sendTextSMS($username, $password, $message, $origin, $differe, $date, array_map(fn($smsNumero) => [
                'PhoneNumber' => $smsNumero['numero'],
                'TransactionReferenceNumber' => $smsNumero['transaction_reference'],
            ], $smsNumeros));

            $now = Carbon::now();
            $sms = Sms::create([
                'message' => $message,
                'date_envoie' => $differe ? Carbon::parse($date, "Europe/Zurich") : $now,
                'date_programme' => $now,
                'exercice_id' => $data['exerciceId'] ?? null,
            ]);
            SmsNumero::insert(array_map(fn($smsNumero) => [...$smsNumero, 'sms_id' => $sms->id], $smsNumeros));

            return $response;
        } catch (DecryptException $e) {
            throw new InvalidActionException([], 'ASPSMS non configuré');
        }
    }

    /**
     * Annule chez ASPSMS les destinataires d'un SMS pas encore parti et pas encore annulés :
     * tous, ou seulement ceux de $numeroIds.
     *
     * @param array<int, int>|null $numeroIds
     */
    public static function cancel(int $smsId, ?array $numeroIds = null): Sms
    {
        $sms = Sms::with('smsNumeros')->findOrFail($smsId);

        // date_envoie contient l'heure de Zurich telle que saisie, l'application tournant en UTC
        if (Carbon::parse($sms->date_envoie->toDateTimeString(), 'Europe/Zurich')->isPast()) {
            throw new InvalidActionException([], 'SMS déjà envoyé, annulation impossible');
        }

        // Les SMS envoyés avant la WebAPI n'ont pas d'identifiant ASPSMS
        $smsNumeros = $sms->smsNumeros->whereNotNull('transaction_reference');
        if ($numeroIds !== null) {
            $smsNumeros = $smsNumeros->whereIn('id', $numeroIds);
        }
        if ($smsNumeros->isEmpty()) {
            throw new InvalidActionException([], 'Ce SMS ne peut pas être annulé');
        }
        $smsNumeros = $smsNumeros->whereNull('date_annulation');
        if ($smsNumeros->isEmpty()) {
            throw new InvalidActionException([], 'SMS déjà annulé');
        }

        if (self::cancelRecipients($smsNumeros) === 0) {
            throw new InvalidActionException([], 'SMS déjà envoyé, annulation impossible');
        }

        return $sms->load('smsNumeros.sapeur:id,nom,prenom');
    }

    /**
     * Annule les destinataires en attente des SMS d'un exercice adressés à ces sapeurs.
     * Aucun appel à ASPSMS s'il n'y a rien à annuler ; un SMS parti entre-temps n'est pas une erreur.
     *
     * @param array<int, int> $sapeurIds
     */
    public static function cancelPendingForSapeurs(int $exerciceId, array $sapeurIds): void
    {
        // date_envoie contient l'heure de Zurich telle que saisie
        $smsNumeros = SmsNumero::whereIn('sapeur_id', $sapeurIds)
            ->whereNotNull('transaction_reference')
            ->whereNull('date_annulation')
            ->whereHas('sms', fn($query) => $query
                ->where('exercice_id', $exerciceId)
                ->where('date_envoie', '>', Carbon::now('Europe/Zurich')->toDateTimeString()))
            ->get();

        if ($smsNumeros->isNotEmpty()) {
            self::cancelRecipients($smsNumeros);
        }
    }

    /**
     * Désactive ces destinataires chez ASPSMS et les marque annulés.
     *
     * @return int nombre de SMS annulés par ASPSMS (0 s'ils sont déjà partis)
     */
    public static function cancelRecipients(Collection $smsNumeros): int
    {
        $references = $smsNumeros->pluck('transaction_reference')->values()->all();

        try {
            $params = AspsmsParam::first();
            if (!$params) {
                throw new InvalidActionException([], 'ASPSMS non configuré');
            }
            $username = Crypt::decryptString($params->username);
            $password = Crypt::decryptString($params->password);
        } catch (DecryptException $e) {
            throw new InvalidActionException([], 'ASPSMS non configuré');
        }

        try {
            $response = Http::withQueryParameters([
                'Userkey' => $username,
                'Password' => $password,
            ])->post(self::WEBAPI_URL . 'ASPSMSDeactivatePendingSMSWithTransactionReferenceNumber', $references);
        } catch (ConnectionException) {
            // Exception d'origine non chaînée : elle contient les identifiants (URL et arguments)
            throw new ArrayException([], "Erreur lors de la connexion ASPSMS veuillez contacter votre administrateur system");
        }

        // En cas de succès, la WebAPI renvoie uniquement le nombre de SMS annulés, sinon un ErrorCode
        $deactivatedCount = trim($response->body());
        if (!ctype_digit($deactivatedCount)) {
            // TODO: phase de test, à retirer une fois l'annulation validée
            Log::error('Annulation ASPSMS refusée', [
                'sms_ids' => $smsNumeros->pluck('sms_id')->unique()->values()->all(),
                'references' => $references,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            self::assertSuccess($response);
            throw new ArrayException([], "Erreur ASPSMS veuillez contacter votre administrateur system");
        }

        if ((int) $deactivatedCount > 0) {
            SmsNumero::whereIn('id', $smsNumeros->pluck('id'))->update(['date_annulation' => Carbon::now()]);
        }

        return (int) $deactivatedCount;
    }

    public static function getParams()
    {
        try {
            $params = AspsmsParam::first();
            if (!$params) {
                return [];
            }
            $username = Crypt::decryptString($params->username);
            $password = Crypt::decryptString($params->password);
            $result = [
                'username' => $username,
                'password' => '********',
            ];

            // Un compte invalide ou sans crédit ne doit pas empêcher d'ouvrir les paramètres pour le corriger
            try {
                $result['credit'] = self::checkCredit($username, $password);
            } catch (ArrayException $e) {
                $result['credit'] = null;
                $result['credit_error'] = $e->getMessage();
            }

            return $result;
        } catch (DecryptException $e) {
            return [];
        }
    }

    public static function getCredit()
    {
        try {
            $params = AspsmsParam::first();
            if (!$params) {
                return [];
            }
            $username = Crypt::decryptString($params->username);
            $password = Crypt::decryptString($params->password);

            return self::checkCredit($username, $password);
        } catch (DecryptException $e) {
            throw new ArrayException([], 'ASPSMS non configuré');
        }
    }

    private static function checkCredit(#[\SensitiveParameter] $username, #[\SensitiveParameter] $password)
    {
        try {
            $credentials = ['Userkey' => $username, 'Password' => $password];

            // ASPSMSCredits renvoie 0 pour un compte invalide : les identifiants sont donc vérifiés avant
            self::assertSuccess(Http::get(self::WEBAPI_URL . 'CheckUserCredentials', $credentials));

            $response = Http::get(self::WEBAPI_URL . 'ASPSMSCredits', $credentials);
            if (!$response->successful()) {
                throw new ArrayException([], "Erreur ASPSMS veuillez contacter votre administrateur system");
            }

            return trim($response->body());
        } catch (ConnectionException $e) {
            return '?';
        }
    }

    /**
     * @param array<int, array{PhoneNumber: string, TransactionReferenceNumber: string}> $recipients
     */
    private static function sendTextSMS(#[\SensitiveParameter] $username, #[\SensitiveParameter] $password, $message, $origin, $differe, $date, $recipients)
    {
        try {
            $response = Http::withQueryParameters([
                'Userkey' => $username,
                'Password' => $password,
            ])->post(self::WEBAPI_URL . 'ASPSMSSendSMS', [
                'Operation' => 'SendTextSMS',
                'Originator' => $origin,
                'Recipients' => $recipients,
                'MessageData' => $message,
                'DeferredDeliveryTime' => $differe ? $date : null,
                'FlashingSMS' => false,
            ]);

            self::assertSuccess($response);

            return $response;
        } catch (ConnectionException $e) {
            throw new ArrayException([], "Erreur lors de la connexion ASPSMS veuillez contacter votre administrateur system");
        }
    }

    /**
     * La WebAPI signale les erreurs par un ErrorCode dans le corps, même avec un statut HTTP 200.
     */
    private static function assertSuccess(Response $response): void
    {
        $errorCode = $response->json('ErrorCode');
        switch ($errorCode) {
            case 1:
                return;
            case 2:
            // Connect failed
            case 3:
                // Authorization failed
                throw new ArrayException([], "Informations de connexion invalides");
            case 5:
                throw new ArrayException([], "Crédit insuffisant");
            default:
                throw new ArrayException(['ErrorCode' => $errorCode], "Erreur ASPSMS veuillez contacter votre administrateur system");
        }
    }
}
