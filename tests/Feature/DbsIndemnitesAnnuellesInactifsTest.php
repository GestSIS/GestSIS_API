<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Models\Ecriture;
use App\Models\ExerciceComptable;
use App\Models\Fonction;
use App\Models\FonctionSapeur;
use App\Models\Mutation;
use App\Models\Sapeur;
use App\Support\Sis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * La commande bascule la connexion par défaut sur `db_<sis>` : les données du
 * test sont créées sur `db_test`, aussi annulée en fin de test (cf. CloneSapeurTest).
 */
class DbsIndemnitesAnnuellesInactifsTest extends TestCase
{
    use DatabaseTransactions;

    private const SIS = 'test';

    protected $connectionsToTransact = ['testing', 'db_' . self::SIS];

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('database.dbs', [self::SIS]);
        Sis::use(self::SIS);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', 'testing');
        parent::tearDown();
    }

    /**
     * Personne avec 1200 CHF d'indemnité annuelle pour l'exercice 3 (2019).
     */
    private function creerPersonne(string $nom, array $mutations, ?string $finFonction = null): void
    {
        $exercice = ExerciceComptable::findOrFail(3);
        $fonction = Fonction::findOrFail(5);
        // recrue : la factory n'ajoute alors aucune mutation à une date aléatoire
        $sapeur = Sapeur::factory()->recrue()->create(['nom' => $nom]);
        foreach ($mutations as $mutation) {
            Mutation::create($mutation + ['sapeur_id' => $sapeur->id, 'nature' => 0, 'motif' => '', 'localite_id' => 1]);
        }
        FonctionSapeur::insert(['sapeur_id' => $sapeur->id, 'fonction_id' => $fonction->id, 'debut' => '2015-01-01', 'fin' => $finFonction, 'remarque' => '']);
        Ecriture::create([
            'designation' => "Indemnité annuelle ({$fonction->nom})",
            'tarif' => 1200,
            'quantite' => 1,
            'total' => 1200,
            'type_unite_id' => ImputationBusiness::UNITE_AN,
            'sapeur_id' => $sapeur->id,
            'compte_id' => 1,
            'exercice_comptable_id' => $exercice->id,
            'ecriture_categorie_id' => 1,
            'module' => ImputationBusiness::ECRITURE_MODULE_FRAIS_INDEMNITE_ANNUEL,
            'type' => 2,
        ]);
    }

    private function ligne(string $nom): ?string
    {
        $this->assertSame(0, Artisan::call('dbs:indemnites-annuelles-inactifs'));

        return collect(explode("\n", Artisan::output()))->first(fn ($ligne) => str_contains($ligne, $nom));
    }

    public function testListeUnePersonneSortieAvantExercice(): void
    {
        $this->creerPersonne('Zzsortie', [['incorporation' => '2015-01-01', 'sortie' => '2018-12-31']]);

        $this->assertMatchesRegularExpression("/2019 .*2018-12-31 .* 0\/12 .* 1'200\.00 .* 0\.00 .* 1'200\.00 /", $this->ligne('Zzsortie'));
    }

    public function testListeMemeSiLaFonctionAEteTermineeEnsuite(): void
    {
        $this->creerPersonne('Zzterminee', [['incorporation' => '2015-01-01', 'sortie' => '2018-12-31']], '2018-12-31');

        $this->assertMatchesRegularExpression("/ 0\/12 .* 1'200\.00 .* 0\.00 .* 1'200\.00 /", $this->ligne('Zzterminee'));
    }

    public function testEstimeLeTropPercuEnCasDeSortieEnCoursAnnee(): void
    {
        $this->creerPersonne('Zzpartielle', [['incorporation' => '2015-01-01', 'sortie' => '2019-06-15']]);

        $this->assertMatchesRegularExpression("/ 6\/12 .* 1'200\.00 .* 0\.00 .* 600\.00 /", $this->ligne('Zzpartielle'));
    }

    public function testIgnoreLesPersonnesActives(): void
    {
        $this->creerPersonne('Zzsapeur', [['incorporation' => '2015-01-01', 'sortie' => null]]);
        $this->creerPersonne('Zzcivil', [
            ['incorporation' => '2015-01-01', 'sortie' => '2018-12-31'],
            ['incorporation' => '2019-01-01', 'sortie' => null, 'nature' => 1],
        ]);

        $this->assertNull($this->ligne('Zzsapeur'));
        $this->assertNull($this->ligne('Zzcivil'));
    }

    public function testRefuseUnSisInconnu(): void
    {
        $this->artisan('dbs:indemnites-annuelles-inactifs', ['--sis' => ['inconnu']])->assertFailed();
    }
}
