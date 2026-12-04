<?php

namespace Tests\Feature;

use App\Models\AspsmsParam;
use App\Models\Exercice;
use App\Models\Mutation;
use App\Models\Sms;
use App\Models\SmsNumero;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Annulation automatique des SMS planifiés d'un sapeur retiré d'un exercice
 * postérieur à sa sortie.
 */
class ExerciceSapeurSmsCancelTest extends TestCase
{
    use DatabaseTransactions;

    private const CANCEL_URL = 'webapi.aspsms.com/ASPSMSDeactivatePendingSMSWithTransactionReferenceNumber*';
    private const DEPARTED_SAPEUR_ID = 1;
    private const ACTIVE_SAPEUR_ID = 2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceMutations(self::DEPARTED_SAPEUR_ID, [['2020-01-01', '2026-11-30']]);
        $this->replaceMutations(self::ACTIVE_SAPEUR_ID, [['2020-01-01', null]]);
        $this->travelTo('2026-12-04 11:00:00');
        Http::preventStrayRequests();
    }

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
     * @param array<int, array{0: string, 1: string|null}> $periods [incorporation, sortie]
     */
    private function replaceMutations(int $sapeurId, array $periods): void
    {
        Mutation::where('sapeur_id', $sapeurId)->delete();
        foreach ($periods as [$incorporation, $sortie]) {
            Mutation::create([
                'sapeur_id' => $sapeurId,
                'incorporation' => $incorporation,
                'sortie' => $sortie,
                'motif' => '',
            ]);
        }
    }

    /**
     * @param array<int, int> $sapeurIds
     */
    private function createExerciceWithSapeurs(array $sapeurIds): int
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');
        $sapeurs = array_map(fn($sapeurId) => [
            'sapeur_id' => $sapeurId,
            'convoque' => 1,
            'present' => 0,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
        ], $sapeurIds);
        $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs])->assertStatus(201);
        Exercice::find($exerciceId)->update(['date' => '2026-12-10']);

        return $exerciceId;
    }

    /**
     * @param array<int, string> $references sapeur_id => transaction_reference
     * @return array<int, SmsNumero> sapeur_id => destinataire
     */
    private function createSms(int $exerciceId, array $references): array
    {
        $sms = Sms::create([
            'message' => 'Exercice le 10',
            'date_envoie' => '2026-12-10 18:30:00',
            'date_programme' => '2026-12-04 10:00:00',
            'exercice_id' => $exerciceId,
        ]);

        return array_map(fn($sapeurId) => SmsNumero::create([
            'sms_id' => $sms->id,
            'sapeur_id' => $sapeurId,
            'numero' => '+4179111111' . $sapeurId,
            'transaction_reference' => $references[$sapeurId],
        ]), array_combine(array_keys($references), array_keys($references)));
    }

    private function assertPresence(int $exerciceId, int $sapeurId, bool $exists): void
    {
        $presence = ['exercice_id' => $exerciceId, 'sapeur_id' => $sapeurId];
        $exists ? $this->assertDatabaseHas('exercice_sapeur', $presence) : $this->assertDatabaseMissing('exercice_sapeur', $presence);
    }

    public function testRemoveSapeursCancelsPendingSmsOfDepartedSapeur(): void
    {
        $this->createParams();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID, self::ACTIVE_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A', self::ACTIVE_SAPEUR_ID => '1-REF-B']);
        $otherExerciceId = $this->createExerciceWithSapeurs([self::ACTIVE_SAPEUR_ID]);
        $otherRecipients = $this->createSms($otherExerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-C']);
        Http::fake([self::CANCEL_URL => Http::response('1')]);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        $this->assertNotNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        $this->assertNull($recipients[self::ACTIVE_SAPEUR_ID]->fresh()->date_annulation);
        $this->assertNull($otherRecipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        Http::assertSentCount(1);
        Http::assertSent(fn(Request $request) => $request->data() === ['1-REF-A']);
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, false);
    }

    public function testRemoveSapeursKeepsSmsOfSapeurActiveAtExerciceDate(): void
    {
        $this->createParams();
        $this->replaceMutations(self::DEPARTED_SAPEUR_ID, [['2020-01-01', '2021-01-01'], ['2022-01-01', null]]);
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        Http::assertNothingSent();
        $this->assertNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, false);
    }

    public function testRemoveSapeursKeepsSmsOfSapeurWithoutMutation(): void
    {
        $this->createParams();
        Mutation::where('sapeur_id', self::DEPARTED_SAPEUR_ID)->delete();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        Http::assertNothingSent();
        $this->assertNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
    }

    public function testRemoveSapeursKeepsSmsOfRecrueIncorporatedAfterExercice(): void
    {
        $this->createParams();
        $this->replaceMutations(self::DEPARTED_SAPEUR_ID, [['2027-01-01', null]]);
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        Http::assertNothingSent();
        $this->assertNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
    }

    public function testRemoveSapeursWithoutPendingSmsDoesNotCallAspsms(): void
    {
        AspsmsParam::query()->delete();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        Http::assertNothingSent();
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, false);
    }

    public function testRemoveSapeursKeepsPresenceWhenAspsmsFails(): void
    {
        $this->createParams();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);
        Http::fake([self::CANCEL_URL => Http::response(['ErrorCode' => 9])]);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertUnprocessable();
        $this->assertNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, true);
    }

    public function testRemoveSapeursSucceedsWhenAspsmsCancelsNothing(): void
    {
        $this->createParams();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);
        Http::fake([self::CANCEL_URL => Http::response('0')]);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => [self::DEPARTED_SAPEUR_ID]]);

        $response->assertOk();
        $this->assertNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, false);
    }

    public function testSupprimerConvocationsCancelsPendingSmsOfDepartedSapeur(): void
    {
        $this->createParams();
        $exerciceId = $this->createExerciceWithSapeurs([self::DEPARTED_SAPEUR_ID]);
        $recipients = $this->createSms($exerciceId, [self::DEPARTED_SAPEUR_ID => '1-REF-A']);
        Http::fake([self::CANCEL_URL => Http::response('1')]);

        $response = $this->json('POST', '/api/v2/sapeurs/' . self::DEPARTED_SAPEUR_ID . '/supprimer-convocations', ['convocations' => [$exerciceId]]);

        $response->assertOk();
        $this->assertNotNull($recipients[self::DEPARTED_SAPEUR_ID]->fresh()->date_annulation);
        Http::assertSent(fn(Request $request) => $request->data() === ['1-REF-A']);
        $this->assertPresence($exerciceId, self::DEPARTED_SAPEUR_ID, false);
    }
}
