<?php

namespace App\Domaine\Business\Facturation;

use App\Application\Typst\TypstTemplate;
use App\Application\Typst\TypstToPdfGenerator;
use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\InterventionBusiness;
use App\Domaine\Business\SisParamBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\ExerciceComptable;
use App\Models\Facture;
use App\Models\FactureRappel;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\SisParam;
use App\Models\Travail;
use App\Models\TypeUnite;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Factures émises : émission depuis la préparation d'une intervention, étapes jusqu'au paiement
 * et rappels. Une étape ne peut être défaite que si la suivante n'est pas faite.
 */
class FactureBusiness
{
    // factures.statut
    public const STATUT_ANNULEE = -1;
    public const STATUT_EMISE = 0;
    public const STATUT_COMPTABILISEE = 1;
    public const STATUT_PAYEE = 2;
    public const STATUT_PAIEMENT_COMPTABILISE = 3;

    /**
     * Une intervention facturée ne se modifie plus, sinon la facture ne lui correspondrait plus.
     * Une facture annulée ne bloque pas.
     */
    public static function controlerInterventionModifiable(int $interventionId): void
    {
        if (Facture::where('intervention_id', $interventionId)->where('statut', '<>', self::STATUT_ANNULEE)->exists()) {
            throw new InvalidActionException(message: 'Cette intervention est facturée, annulez ou supprimez sa facture pour la modifier.');
        }
    }

    /**
     * Pour les suppressions : même annulée, la facture garde le lien de ses lignes avec l'intervention.
     */
    public static function controlerAucuneFacture(int $interventionId): void
    {
        if (Facture::where('intervention_id', $interventionId)->exists()) {
            throw new InvalidActionException(message: "Supprimez d'abord la facture de cette intervention.");
        }
    }

    /**
     * Copie la préparation dans une facture, avec le numéro suivant de l'année d'émission (ex : 2026-0042).
     */
    public static function emettre(int $interventionId, string $dateEmission): Facture
    {
        $intervention = Intervention::findOrFail($interventionId);

        if (Facture::where('intervention_id', $interventionId)->exists()) {
            throw new InvalidActionException(message: 'Cette intervention a déjà une facture.');
        }
        if ($intervention->statut_facturation !== InterventionFacturationBusiness::STATUT_A_FACTURER) {
            throw new InvalidActionException(message: "Cette intervention n'est pas à facturer.");
        }
        if ($intervention->statut < InterventionBusiness::INTERVENTION_STATUT_VALIDE) {
            throw new InvalidActionException(message: "L'intervention doit être validée avant d'émettre sa facture.");
        }

        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        if (trim($facturation->debiteur) === '') {
            throw new InvalidActionException(message: 'Le débiteur de la facture doit être renseigné.');
        }

        // Le coût effectif vient des écritures : elles n'existent qu'une fois l'intervention imputée
        if (!$facturation->forfait && $intervention->statut < InterventionBusiness::INTERVENTION_STATUT_IMPUTE) {
            $personnelAuCoutEffectif = $facturation->facturation_personnel !== null && $facturation->tarif_personnel_id === null;
            $travauxAuCoutEffectif = Travail::where('intervention_id', $interventionId)
                ->where('statut', '<>', TravauxBusiness::TRAVAIL_STATUT_INVALIDE)
                ->whereNotNull('facturation')
                ->whereNull('tarif_id')
                ->exists();
            if ($personnelAuCoutEffectif || $travauxAuCoutEffectif) {
                throw new InvalidActionException(message: "L'intervention doit être imputée pour facturer au coût effectif.");
            }
        }

        $lignes = InterventionFacturationBusiness::lignes($interventionId);
        $total = round($lignes->where('facturation', InterventionFacturationBusiness::FACTURATION_FACTURE)->sum('total'), 2);
        if ($total <= 0) {
            throw new InvalidActionException(message: 'Le total de la facture doit être supérieur à 0.');
        }

        return DB::transaction(function () use ($intervention, $facturation, $lignes, $total, $dateEmission): Facture {
            $date = Carbon::parse($dateEmission);
            $dernierNumero = Facture::where('numero', 'like', "$date->year-%")->max('numero');
            $suivant = $dernierNumero === null ? 1 : (int) Str::after($dernierNumero, '-') + 1;

            $facture = Facture::create([
                'numero' => sprintf('%d-%04d', $date->year, $suivant),
                'intervention_id' => $intervention->id,
                'total' => $total,
                'statut' => self::STATUT_EMISE,
                'debiteur' => $facturation->debiteur,
                'reference_debiteur' => $facturation->reference_debiteur,
                'remarque' => $facturation->remarque,
                'compte_id' => $facturation->compte_id,
                'date_emission' => $date,
                'date_echeance' => $date->copy()->addDays($facturation->delai_paiement),
            ]);
            $facture->lignes()->saveMany($lignes);

            $intervention->statut_facturation = InterventionFacturationBusiness::STATUT_FACTUREE;
            $intervention->save();

            return $facture;
        });
    }

    public static function impression(int $id, string $sisKey): StreamedResponse
    {
        $facture = Facture::with('lignes')->findOrFail($id);

        return self::genererPdf($facture, $sisKey, "facture-$facture->numero.pdf");
    }

    /**
     * Le montant dû comprend les frais de ce rappel et des précédents, pas ceux des suivants.
     */
    public static function impressionRappel(int $factureId, int $id, string $sisKey): StreamedResponse
    {
        $facture = Facture::with(['lignes', 'rappels'])->findOrFail($factureId);
        $rappel = $facture->rappels->findOrFail($id);
        $numeroRappel = $facture->rappels->pluck('id')->search($id) + 1;
        $rappels = $facture->rappels->take($numeroRappel);

        return self::genererPdf($facture, $sisKey, "facture-$facture->numero-rappel-$numeroRappel.pdf", [
            'numero' => $numeroRappel,
            'date' => $rappel->date->format('Y-m-d'),
            'date_echeance' => $rappel->date->copy()->addDays($rappel->delai)->format('Y-m-d'),
            'frais' => $rappels->where('frais', '>', 0)->values(),
            'total' => number_format($facture->total + $rappels->sum('frais'), 2, '.', ''),
        ]);
    }

    /**
     * PDF d'une facture avec ses lignes, ou d'un de ses rappels. Une facture sans numéro est un aperçu ;
     * comme une facture annulée, elle n'a pas de bulletin de versement.
     *
     * @param array<string, mixed>|null $rappel
     */
    public static function genererPdf(Facture $facture, string $sisKey, string $fileName, ?array $rappel = null): StreamedResponse
    {
        $sis = SisParam::with('localite')->first();
        if ($sis === null) {
            throw new InvalidActionException(message: 'Les paramètres du SIS doivent être configurés au préalable.');
        }

        $avecBulletin = $facture->numero !== null && $facture->statut !== self::STATUT_ANNULEE;
        if ($avecBulletin && !SisParamBusiness::estIbanValide($sis->iban)) {
            throw new InvalidActionException(message: "L'IBAN du SIS configuré n'est pas valide, le bulletin de versement ne peut pas être imprimé.");
        }

        $content = TypstToPdfGenerator::generateDocument(
            TypstTemplate::Facture,
            [
                'facture' => $facture,
                'rappel' => $rappel,
                'intervention' => Intervention::with('localite')->findOrFail($facture->intervention_id),
                'sis' => $sis,
                'unites' => TypeUnite::pluck('abreviation', 'id'),
            ],
            SisParamBusiness::getLogo($sisKey)
        );

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            str_replace(['/', '\\'], '-', $fileName),
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * Supprime une facture émise ou annulée, avec ses lignes et ses rappels. L'intervention redevient à facturer.
     * Impossible si elle est comptabilisée, même annulée depuis.
     */
    public static function supprimer(int $id): void
    {
        $facture = Facture::with('intervention')->findOrFail($id);
        if ($facture->statut >= self::STATUT_COMPTABILISEE || $facture->date_comptabilisation !== null) {
            throw new InvalidActionException(message: 'Une facture comptabilisée ne peut pas être supprimée.');
        }

        DB::transaction(function () use ($facture): void {
            $facture->delete();

            $facture->intervention->statut_facturation = InterventionFacturationBusiness::STATUT_A_FACTURER;
            $facture->intervention->save();
        });
    }

    /**
     * Plus rien n'est dû, mais la facture garde son numéro et sa comptabilisation.
     */
    public static function annuler(int $id, string $date): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_EMISE && $facture->statut !== self::STATUT_COMPTABILISEE) {
            throw new InvalidActionException(message: 'Une facture payée ou déjà annulée ne peut pas être annulée.');
        }

        $facture->update(['statut' => self::STATUT_ANNULEE, 'date_annulation' => $date]);
    }

    public static function retablir(int $id): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_ANNULEE) {
            throw new InvalidActionException(message: "Cette facture n'est pas annulée.");
        }

        $facture->update([
            'statut' => $facture->date_comptabilisation === null ? self::STATUT_EMISE : self::STATUT_COMPTABILISEE,
            'date_annulation' => null,
        ]);
    }

    /**
     * L'exercice comptable de la date donnée doit être ouvert. Aucune écriture n'est créée pour le moment.
     */
    public static function comptabiliser(int $id, string $date): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_EMISE) {
            throw new InvalidActionException(message: 'Seule une facture émise et pas encore comptabilisée peut être comptabilisée.');
        }

        $exercice = ExerciceComptable::whereDate('debut', '<=', $date)->whereDate('fin', '>=', $date)->first();
        if ($exercice === null) {
            throw new InvalidActionException(message: "Aucun exercice comptable n'existe à cette date.");
        }
        ImputationBusiness::controlerStatusExerciceComptable($exercice->id);

        // TODO: génération de l'écriture désactivée, le traitement comptable est à clarifier avec les utilisateurs.
        // Réactiver aussi la suppression dans annulerComptabilisation, et mettre les deux opérations dans une transaction.
        //
        // $params = FacturationParam::first();
        // if ($params === null) {
        //     throw new InvalidActionException(message: 'Les paramètres de facturation doivent être configurés au préalable.');
        // }
        //
        // $debiteur = trim(Str::before($facture->debiteur, "\n"));
        //
        // // Sans intervention_id : l'écriture compterait sinon dans le coût effectif du personnel
        // Ecriture::create([
        //     'facture_id' => $facture->id,
        //     'designation' => Str::limit("Facture $facture->numero - $debiteur", 250),
        //     'tarif' => $facture->total,
        //     'quantite' => 1,
        //     'type_unite_id' => ImputationBusiness::UNITE_FORFAIT,
        //     'total' => $facture->total,
        //     'date' => $date,
        //     'compte_id' => $facture->compte_id,
        //     'exercice_comptable_id' => $exercice->id,
        //     'ecriture_categorie_id' => $params->ecriture_categorie_id,
        //     'module' => ImputationBusiness::ECRITURE_MODULE_FACTURATION,
        //     'type' => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_AUTRE,
        // ]);

        $facture->update(['statut' => self::STATUT_COMPTABILISEE, 'date_comptabilisation' => $date]);
    }

    public static function annulerComptabilisation(int $id): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_COMPTABILISEE) {
            throw new InvalidActionException(message: 'Seule une facture comptabilisée et pas encore payée peut être décomptabilisée.');
        }

        // TODO: à réactiver avec la génération de l'écriture dans comptabiliser
        // $ecriture = $facture->ecriture()->firstOrFail();
        // ImputationBusiness::controlerStatusExerciceComptable($ecriture->exercice_comptable_id);
        // $ecriture->delete();

        $facture->update(['statut' => self::STATUT_EMISE, 'date_comptabilisation' => null]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function payer(int $id, array $data): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_COMPTABILISEE) {
            throw new InvalidActionException(message: 'La facture doit être comptabilisée, et pas encore payée, pour enregistrer son paiement.');
        }

        $facture->update([
            'statut' => self::STATUT_PAYEE,
            'date_paiement' => $data['date_paiement'],
            'montant_paiement' => $data['montant_paiement'],
            'reference_paiement' => $data['reference_paiement'] ?? null,
        ]);
    }

    public static function annulerPaiement(int $id): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_PAYEE) {
            throw new InvalidActionException(message: "Seul un paiement enregistré et pas encore comptabilisé peut être annulé.");
        }

        $facture->update([
            'statut' => self::STATUT_COMPTABILISEE,
            'date_paiement' => null,
            'montant_paiement' => null,
            'reference_paiement' => null,
        ]);
    }

    /**
     * Ne crée pas d'écriture : la recette sera comptée par celle de la facture.
     */
    public static function comptabiliserPaiement(int $id, string $date): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_PAYEE) {
            throw new InvalidActionException(message: 'La facture doit être payée pour comptabiliser son paiement.');
        }

        $facture->update(['statut' => self::STATUT_PAIEMENT_COMPTABILISE, 'date_comptabilisation_paiement' => $date]);
    }

    public static function annulerComptabilisationPaiement(int $id): void
    {
        $facture = Facture::findOrFail($id);
        if ($facture->statut !== self::STATUT_PAIEMENT_COMPTABILISE) {
            throw new InvalidActionException(message: "Le paiement de cette facture n'est pas comptabilisé.");
        }

        $facture->update(['statut' => self::STATUT_PAYEE, 'date_comptabilisation_paiement' => null]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function ajouterRappel(int $factureId, array $data): FactureRappel
    {
        $facture = Facture::findOrFail($factureId);
        if ($facture->statut !== self::STATUT_EMISE && $facture->statut !== self::STATUT_COMPTABILISEE) {
            throw new InvalidActionException(message: "Une facture annulée ou payée ne peut pas avoir de nouveau rappel.");
        }

        return $facture->rappels()->create($data);
    }

    public static function supprimerRappel(int $factureId, int $id): void
    {
        $facture = Facture::with('rappels')->findOrFail($factureId);
        $rappel = $facture->rappels()->findOrFail($id);

        if ($facture->statut !== self::STATUT_EMISE && $facture->statut !== self::STATUT_COMPTABILISEE) {
            throw new InvalidActionException(message: "Les rappels d'une facture annulée ou payée ne peuvent plus être supprimés.");
        }
        if ($rappel->id !== $facture->rappels->last()->id) {
            throw new InvalidActionException(message: 'Seul le dernier rappel peut être supprimé.');
        }

        $rappel->delete();
    }
}
