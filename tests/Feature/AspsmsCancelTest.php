<?php

namespace Tests\Feature;

use App\Models\AspsmsParam;
use App\Models\Sms;
use App\Models\SmsNumero;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AspsmsCancelTest extends TestCase
{
    use DatabaseTransactions;

    private const CANCEL_URL = 'webapi.aspsms.com/ASPSMSDeactivatePendingSMSWithTransactionReferenceNumber*';

    private function createParams(): void
    {
        AspsmsParam::query()->delete();
        AspsmsParam::create([
            'username' => Crypt::encryptString('compte'),
            'password' => Crypt::encryptString('secret'),
            'origin' => 'GestSIS',
        ]);
    }

    /**
     * @param array<int, array{0: string|null, 1?: string}> $recipients [transaction_reference, date_annulation]
     */
    private function createSms(array $recipients): Sms
    {
        $sms = Sms::create([
            'message' => 'Exercice ce soir',
            'date_envoie' => '2026-12-10 18:30:00',
            'date_programme' => '2026-12-04 10:00:00',
        ]);
        foreach ($recipients as $index => $recipient) {
            SmsNumero::create([
                'sms_id' => $sms->id,
                'numero' => '+4179111111' . $index,
                'transaction_reference' => $recipient[0],
                'date_annulation' => $recipient[1] ?? null,
            ]);
        }

        return $sms;
    }

    public function testCancelDeactivatesAllRecipientsAndMarksThemCancelled(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A'], ['1-REF-B']]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
        Http::fake([self::CANCEL_URL => Http::response('2')]);

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertOk();
        $this->assertSame(
            ['2026-12-04 11:00:00', '2026-12-04 11:00:00'],
            $sms->smsNumeros()->orderBy('id')->get()->map(fn($smsNumero) => $smsNumero->date_annulation->format('Y-m-d H:i:s'))->all()
        );
        Http::assertSent(fn(Request $request) => $request->method() === 'POST'
            && str_contains($request->url(), 'Userkey=compte')
            && str_contains($request->url(), 'Password=secret')
            && $request->data() === ['1-REF-A', '1-REF-B']);
    }

    public function testCancelSkipsRecipientsAlreadyCancelled(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A', '2026-12-04 09:00:00'], ['1-REF-B']]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
        Http::fake([self::CANCEL_URL => Http::response('1')]);

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertOk();
        $this->assertSame(
            ['2026-12-04 09:00:00', '2026-12-04 11:00:00'],
            $sms->smsNumeros()->orderBy('id')->get()->map(fn($smsNumero) => $smsNumero->date_annulation->format('Y-m-d H:i:s'))->all()
        );
        Http::assertSent(fn(Request $request) => $request->data() === ['1-REF-B']);
    }

    public function testCancelRejectsSmsWhoseScheduledTimeHasPassedWithoutCallingAspsms(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A']]);
        // 17:45 UTC = 18:45 à Zurich, après l'envoi programmé à 18:30 (heure de Zurich)
        $this->travelTo('2026-12-10 17:45:00');
        Http::preventStrayRequests();

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'SMS déjà envoyé, annulation impossible');
        $this->assertNull($sms->smsNumeros()->first()->date_annulation);
        Http::assertNothingSent();
    }

    public function testCancelRejectsSmsAlreadySent(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A']]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
        Http::fake([self::CANCEL_URL => Http::response('0')]);

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'SMS déjà envoyé, annulation impossible');
        $this->assertNull($sms->smsNumeros()->first()->date_annulation);
    }

    public function testCancelRejectsInvalidAccount(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A']]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
        Http::fake([self::CANCEL_URL => Http::response(['ErrorCode' => 3, 'ErrorDescription' => 'Authorization failed'])]);

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'Informations de connexion invalides');
        $this->assertNull($sms->smsNumeros()->first()->date_annulation);
    }

    public function testCancelRejectsSmsWithoutAspsmsReference(): void
    {
        $this->createParams();
        $sms = $this->createSms([[null]]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'Ce SMS ne peut pas être annulé');
        Http::assertNothingSent();
    }

    public function testCancelRejectsSmsAlreadyCancelled(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A', '2026-12-04 11:00:00']]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", [], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'SMS déjà annulé');
        Http::assertNothingSent();
    }

    public function testCancelOnlyGivenRecipients(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A'], ['1-REF-B']]);
        [$recipientA, $recipientB] = $sms->smsNumeros()->orderBy('id')->get()->all();
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
        Http::fake([self::CANCEL_URL => Http::response('1')]);

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", ['numero_ids' => [$recipientA->id]], ['Sis-Key' => 1]);

        $response->assertOk();
        $this->assertNotNull($recipientA->fresh()->date_annulation);
        $this->assertNull($recipientB->fresh()->date_annulation);
        Http::assertSent(fn(Request $request) => $request->data() === ['1-REF-A']);
    }

    public function testCancelIgnoresRecipientsOfAnotherSms(): void
    {
        $this->createParams();
        $sms = $this->createSms([['1-REF-A']]);
        $otherSms = $this->createSms([['1-REF-B']]);
        $otherRecipient = $otherSms->smsNumeros()->first();
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();

        $response = $this->json('POST', "/api/v2/aspsms/{$sms->id}/cancel", ['numero_ids' => [$otherRecipient->id]], ['Sis-Key' => 1]);

        $response->assertUnprocessable();
        Http::assertNothingSent();
        $this->assertNull($otherRecipient->fresh()->date_annulation);
        $this->assertNull($sms->smsNumeros()->first()->date_annulation);
    }

    public function testCancelReturnsNotFoundForUnknownSms(): void
    {
        $response = $this->json('POST', '/api/v2/aspsms/999999999/cancel', [], ['Sis-Key' => 1]);

        $response->assertNotFound();
    }
}
