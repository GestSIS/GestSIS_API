<?php

namespace Tests\Feature;

use App\Models\AspsmsParam;
use App\Models\Sms;
use App\Models\SmsNumero;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AspsmsSendTest extends TestCase
{
    use DatabaseTransactions;

    private function createParams(): void
    {
        AspsmsParam::query()->delete();
        AspsmsParam::create([
            'username' => Crypt::encryptString('compte'),
            'password' => Crypt::encryptString('secret'),
            'origin' => 'GestSIS',
        ]);
    }

    public function testSendPostsDeferredSmsToWebApiWithOneReferencePerRecipient(): void
    {
        $this->createParams();
        Str::createUlidsUsingSequence(['01KBZ0A1B2C3D4E5F6G7H8J9K0', '01KBZ0A1B2C3D4E5F6G7H8J9K1']);
        Http::preventStrayRequests();
        Http::fake(['webapi.aspsms.com/ASPSMSSendSMS*' => Http::response(['ErrorCode' => 1, 'ErrorDescription' => 'Ok'])]);

        $response = $this->json('POST', '/api/v2/aspsms/send', [
            'message' => 'Exercice ce soir',
            'differe' => true,
            'date' => '2026-12-10 18:30:00',
            'contacts' => [['numero' => '+41791111111'], ['numero' => '+41792222222']],
        ], ['Sis-Key' => 1]);

        $response->assertOk();

        $sms = Sms::latest('id')->first();
        $smsNumeros = SmsNumero::where('sms_id', $sms->id)->orderBy('id')->get();
        $this->assertSame('Exercice ce soir', $sms->message);
        $this->assertSame(['+41791111111', '+41792222222'], $smsNumeros->pluck('numero')->all());
        $this->assertSame(
            ['1-01KBZ0A1B2C3D4E5F6G7H8J9K0', '1-01KBZ0A1B2C3D4E5F6G7H8J9K1'],
            $smsNumeros->pluck('transaction_reference')->all()
        );

        Http::assertSent(fn(Request $request) => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://webapi.aspsms.com/ASPSMSSendSMS?')
            && str_contains($request->url(), 'Userkey=compte')
            && str_contains($request->url(), 'Password=secret')
            && $request['Operation'] === 'SendTextSMS'
            && $request['MessageData'] === 'Exercice ce soir'
            && $request['Recipients'] === [
                ['PhoneNumber' => '+41791111111', 'TransactionReferenceNumber' => '1-01KBZ0A1B2C3D4E5F6G7H8J9K0'],
                ['PhoneNumber' => '+41792222222', 'TransactionReferenceNumber' => '1-01KBZ0A1B2C3D4E5F6G7H8J9K1'],
            ]
            && $request['DeferredDeliveryTime'] === '2026-12-10T18:30:00+01:00');
    }

    public function testSendRejectsInvalidAccountWithoutSavingSms(): void
    {
        $this->createParams();
        $smsCount = Sms::count();
        $smsNumeroCount = SmsNumero::count();
        Http::preventStrayRequests();
        Http::fake(['webapi.aspsms.com/ASPSMSSendSMS*' => Http::response(['ErrorCode' => 3, 'ErrorDescription' => 'Authorization failed'])]);

        $response = $this->json('POST', '/api/v2/aspsms/send', [
            'message' => 'Exercice ce soir',
            'differe' => false,
            'contacts' => [['numero' => '+41791111111']],
        ], ['Sis-Key' => 1]);

        $response->assertUnprocessable()->assertJsonPath('message', 'Informations de connexion invalides');
        $this->assertSame($smsCount, Sms::count());
        $this->assertSame($smsNumeroCount, SmsNumero::count());
    }
}
