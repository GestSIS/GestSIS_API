<?php

namespace Tests\Feature;

use App\Domaine\Business\Materiel\ControleExecBusiness;
use App\Models\Article;
use App\Models\AspsmsParam;
use App\Models\Controle;
use App\Models\ControleExec;
use App\Models\ControleMaterielType;
use App\Models\Exercice;
use App\Models\MaterielType;
use App\Models\Sapeur;
use App\Models\Sms;
use App\Models\SmsNumero;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Hors de la fiche du sapeur, les routes matériel et SMS n'exposent que son identité.
 */
class SapeurPrivateFieldsTest extends TestCase
{
    use DatabaseTransactions;

    private const HEADERS = ['Sis-Key' => 1];

    private Sapeur $sapeur;
    private Article $article;
    private Controle $controle;
    private ControleExec $exec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sapeur = Sapeur::factory()->inactif()->create();
        $type = MaterielType::factory()->create(['est_numerote' => true]);
        $this->article = Article::factory()->create([
            'materiel_type_id' => $type->id,
            'sapeur_id' => $this->sapeur->id,
            'emplacement_id' => null,
        ]);
        $this->controle = Controle::create(['nom' => 'Contrôle visuel', 'recurrence_type' => 'NON_PERIODIQUE']);
        ControleMaterielType::create(['controle_id' => $this->controle->id, 'materiel_type_id' => $type->id]);
        $this->exec = ControleExec::create([
            'controle_id' => $this->controle->id,
            'article_id' => $this->article->id,
            'executed_at' => now(),
            'executed_by' => $this->sapeur->id,
            'trigger_type' => 'NON_PERIODIQUE',
        ]);
    }

    private function createSms(): Sms
    {
        $sms = Sms::create([
            'message' => 'Exercice ce soir',
            'date_envoie' => now()->addDays(2),
            'date_programme' => now(),
            'exercice_id' => Exercice::factory()->create()->id,
        ]);
        SmsNumero::create([
            'sms_id' => $sms->id,
            'numero' => '+41791111111',
            'sapeur_id' => $this->sapeur->id,
            'transaction_reference' => '1-REF-A',
        ]);

        return $sms;
    }

    private function assertOnlyIdentity(?array $sapeur): void
    {
        $this->assertEquals([
            'id' => $this->sapeur->id,
            'nom' => $this->sapeur->nom,
            'prenom' => $this->sapeur->prenom,
        ], $sapeur);
    }

    public function testArticlesARecuperer(): void
    {
        $response = $this->json('GET', '/api/v2/articles/a-recuperer', [], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity(collect($response->json('data'))->firstWhere('id', $this->article->id)['sapeur']);
    }

    public function testControleExecsForArticle(): void
    {
        $response = $this->json('GET', "/api/v2/articles/{$this->article->id}/controle-execs", [], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity($response->json('data.0.executeur'));
    }

    public function testUpdateControleExec(): void
    {
        $response = $this->json('PUT', "/api/v2/controle-execs/{$this->exec->id}", [
            'executed_at' => now()->toDateString(),
        ], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity($response->json('data.executeur'));
    }

    public function testCreateControleExec(): void
    {
        $exec = ControleExecBusiness::createExec($this->controle->id, $this->article->id, [
            'executed_at' => now()->toDateString(),
            'trigger_type' => 'NON_PERIODIQUE',
        ], $this->sapeur->id);

        $this->assertOnlyIdentity($exec->toArray()['executeur']);
    }

    public function testSmsOfExerciceComptable(): void
    {
        $sms = $this->createSms();

        $response = $this->json('GET', "/api/v2/sms/{$sms->exercice->exercice_comptable_id}", [], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity(collect($response->json('data'))->firstWhere('id', $sms->id)['sms_numeros'][0]['sapeur']);
    }

    public function testSmsOfExercice(): void
    {
        $sms = $this->createSms();

        $response = $this->json('GET', "/api/v2/exercices/{$sms->exercice_id}/sms", [], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity($response->json('data.0.sms_numeros.0.sapeur'));
    }

    public function testCancelSms(): void
    {
        AspsmsParam::query()->delete();
        AspsmsParam::create([
            'username' => Crypt::encryptString('compte'),
            'password' => Crypt::encryptString('secret'),
            'origin' => 'GestSIS',
        ]);
        Http::preventStrayRequests();
        Http::fake(['webapi.aspsms.com/*' => Http::response('1')]);

        $response = $this->json('POST', "/api/v2/aspsms/{$this->createSms()->id}/cancel", [], self::HEADERS)->assertOk();

        $this->assertOnlyIdentity($response->json('data.sms_numeros.0.sapeur'));
    }
}
