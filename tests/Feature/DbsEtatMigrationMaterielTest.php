<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\Materiel;
use App\Models\MaterielType;
use App\Support\Sis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * La commande bascule la connexion par défaut sur `db_<sis>` : les données du
 * test sont créées sur `db_test`, aussi annulée en fin de test (cf. CloneSapeurTest).
 */
class DbsEtatMigrationMaterielTest extends TestCase
{
    use DatabaseTransactions;

    private const SIS = 'test';

    protected $connectionsToTransact = ['testing', 'db_' . self::SIS];

    protected function setUp(): void
    {
        parent::setUp();
        Sis::use(self::SIS);
        // Isole le test des lignes déjà présentes dans la base (seed).
        InterventionMateriel::query()->delete();
    }

    protected function tearDown(): void
    {
        Config::set('database.default', 'testing');
        parent::tearDown();
    }

    private function materiel(): Materiel
    {
        return Materiel::create(['designation' => 'Lavage des tenues', 'statut' => 1, 'tri' => 1, 'forfait' => 0, 'unite' => 0]);
    }

    public function testSignaleLesLignesRestantesParMateriel(): void
    {
        $materiel = $this->materiel();
        foreach (['2026-11-01', '2026-12-05'] as $date) {
            InterventionMateriel::factory()->create([
                'intervention_id' => Intervention::factory()->create()->id,
                'materiel_id' => $materiel->id,
                'created_at' => $date,
            ]);
        }

        $this->artisan('dbs:etat-migration-materiel', ['--sis' => [self::SIS]])
            ->expectsOutputToContain('SIS test : 2 lignes à migrer')
            ->expectsTable(['Matériel', 'Lignes', 'Plus récente'], [['Lavage des tenues', 2, '05.12.2026']])
            ->assertExitCode(1);
    }

    public function testUneLigneSansDateUtiliseCelleDeLIntervention(): void
    {
        // Lignes importées du mobile avant que l'import ne renseigne created_at.
        $ligne = InterventionMateriel::factory()->create([
            'intervention_id' => Intervention::factory()->create(['created_at' => '2026-12-01'])->id,
            'materiel_id' => $this->materiel()->id,
        ]);
        InterventionMateriel::whereKey($ligne->id)->toBase()->update(['created_at' => null]);

        $this->artisan('dbs:etat-migration-materiel', ['--sis' => [self::SIS]])
            ->expectsTable(['Matériel', 'Lignes', 'Plus récente'], [['Lavage des tenues', 1, '01.12.2026']])
            ->assertExitCode(1);
    }

    public function testReussitQuandToutEstMigre(): void
    {
        InterventionMateriel::factory()->pourType(MaterielType::factory()->create())->create([
            'intervention_id' => Intervention::factory()->create()->id,
        ]);

        $this->artisan('dbs:etat-migration-materiel', ['--sis' => [self::SIS]])
            ->expectsOutputToContain('SIS test : migration terminée')
            ->assertExitCode(0);
    }

    public function testSisInconnu(): void
    {
        $this->artisan('dbs:etat-migration-materiel', ['--sis' => ['zzz']])
            ->expectsOutputToContain('SIS inconnu : zzz')
            ->assertExitCode(1);
    }
}
