<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\PaiementBusiness;
use App\Models\AvsParam;
use App\Models\Ecriture;
use App\Models\ExerciceComptable;
use App\Models\Sapeur;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DecompteImpressionTest extends TestCase
{
    use DatabaseTransactions;

    private const SIS_KEY = 'sis_sans_logo';

    protected function setUp(): void
    {
        parent::setUp();

        // Vrai disque (le logo de remplacement y est versionné), SIS sans dossier logo
        config(['database.dbs' => [self::SIS_KEY]]);

        AvsParam::updateOrCreate([], [
            'taux_avs' => "1.0",
            'taux_ac' => "1.0",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);
    }

    private function creerExerciceComptable(int $annee): int
    {
        return ExerciceComptable::create([
            'annee' => $annee,
            'designation' => "Exercice comptable $annee",
            'debut' => "$annee-01-01",
            'fin' => "$annee-12-31",
            'boucle' => false,
        ])->id;
    }

    /**
     * @param array<int, array{0: int, 1: int, 2: float}> $lignes [sapeur_id, type, total]
     */
    private function creerDecompte(int $exerciceComptableId, array $lignes): int
    {
        Ecriture::insert(array_map(fn(array $ligne) => [
            'designation' => 'test impression',
            'total' => $ligne[2],
            'tarif' => $ligne[2],
            'type_unite_id' => ImputationBusiness::UNITE_PIECE,
            'quantite' => 1,
            'module' => ImputationBusiness::ECRITURE_MODULE_DIVERS,
            'type' => $ligne[1],
            'sapeur_id' => $ligne[0],
            'compte_id' => 1,
            'exercice_comptable_id' => $exerciceComptableId,
            'ecriture_categorie_id' => 1,
            'date' => "2099-03-01",
        ], $lignes));

        $ecritures = Ecriture::where('exercice_comptable_id', $exerciceComptableId)->whereNull('decompte_id')->get();
        return PaiementBusiness::creerDecompte($ecritures, 'Décompte test', $exerciceComptableId, Carbon::parse('2099-06-30'), false)->id;
    }

    private function assertPdf($response, string $fileName): void
    {
        $response->assertStatus(200);
        $response->assertDownload($fileName);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function testImpressionsDecompteEtResumeTelechargentUnPdf()
    {
        $exerciceComptableId = $this->creerExerciceComptable(2099);
        $sapeurId = Sapeur::factory()->create()->id;
        $decompteId = $this->creerDecompte($exerciceComptableId, [
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 100],
        ]);
        $headers = ['Sis-Key' => self::SIS_KEY];

        $this->assertPdf($this->get("/api/v2/decomptes/$decompteId/print-par-sapeur", $headers), 'decompte-par-sapeur.pdf');
        $this->assertPdf($this->get("/api/v2/decomptes/$decompteId/print-par-sapeur/$sapeurId", $headers), 'decompte-par-sapeur.pdf');
        $this->assertPdf($this->get("/api/v2/exercices-comptable/$exerciceComptableId/resume-par-sapeur", $headers), 'resume-par-sapeur.pdf');
        $this->assertPdf($this->get("/api/v2/exercices-comptable/$exerciceComptableId/resume-pour-sapeur/$sapeurId", $headers), 'resume-par-sapeur.pdf');
    }

    public function testImpressionsSansEcritureRetournentUneErreur()
    {
        $exerciceComptableId = $this->creerExerciceComptable(2099);
        $sapeurId = Sapeur::factory()->create()->id;
        $autreSapeurId = Sapeur::factory()->create()->id;
        $decompteId = $this->creerDecompte($exerciceComptableId, [
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 100],
        ]);
        $exerciceComptableVideId = $this->creerExerciceComptable(2098);
        $headers = ['Sis-Key' => self::SIS_KEY];

        $this->getJson("/api/v2/decomptes/$decompteId/print-par-sapeur/$autreSapeurId", $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Aucune écriture pour ce sapeur dans ce décompte.');
        $this->getJson("/api/v2/decomptes/999999/print-par-sapeur", $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Aucune écriture dans ce décompte.');
        $this->getJson("/api/v2/exercices-comptable/$exerciceComptableId/resume-pour-sapeur/$autreSapeurId", $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', "Aucun frais décompté pour ce sapeur sur cet exercice comptable : le résumé ne reprend que les écritures incluses dans un décompte.");
        $this->getJson("/api/v2/exercices-comptable/$exerciceComptableVideId/resume-par-sapeur", $headers)
            ->assertStatus(422)
            ->assertJsonPath('message', "Aucun frais décompté sur cet exercice comptable : le résumé ne reprend que les écritures incluses dans un décompte.");
    }

    /**
     * Les totaux du certificat de salaire cumulent tous les décomptes de l'exercice comptable,
     * pour le seul sapeur demandé.
     */
    public function testTotauxPaiementsSapeurCumulentLesDecomptesDeLExercice()
    {
        $exerciceComptableId = $this->creerExerciceComptable(2099);
        $sapeurId = Sapeur::factory()->create()->id;
        $autreSapeurId = Sapeur::factory()->create()->id;
        $this->creerDecompte($exerciceComptableId, [
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 100],
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_EFFECTIF, 12.5],
            [$autreSapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 1000],
        ]);
        $this->creerDecompte($exerciceComptableId, [
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 50],
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE, 30],
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_FORFAITAIRE, 20],
        ]);
        $autreExerciceComptableId = $this->creerExerciceComptable(2098);
        $this->creerDecompte($autreExerciceComptableId, [
            [$sapeurId, ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE, 500],
        ]);

        $total = PaiementBusiness::totauxPaiementsSapeur($exerciceComptableId, $sapeurId);

        $this->assertEquals(
            ['solde' => 150.0, 'indemnite' => 30.0, 'avs_ac' => 0.0, 'frais_effectif' => 12.5, 'frais_forfaitaire' => 20.0],
            $total
        );
    }

    /**
     * Le décompte annuel ne reprend que les écritures non payées des modules sélectionnés.
     */
    public function testDecompteAnnuelReprendUniquementLesModulesSelectionnes()
    {
        $exerciceComptableId = $this->creerExerciceComptable(2099);
        $sapeurId = Sapeur::factory()->create()->id;
        $modules = [
            ImputationBusiness::ECRITURE_MODULE_EXERCICE,
            ImputationBusiness::ECRITURE_MODULE_INTERVENTION,
            ImputationBusiness::ECRITURE_MODULE_AMENDE,
            ImputationBusiness::ECRITURE_MODULE_COURS,
        ];
        Ecriture::insert(array_map(fn(int $module) => [
            'designation' => "module $module",
            'total' => 10,
            'tarif' => 10,
            'type_unite_id' => ImputationBusiness::UNITE_PIECE,
            'quantite' => 1,
            'module' => $module,
            'type' => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
            'sapeur_id' => $sapeurId,
            'compte_id' => 1,
            'exercice_comptable_id' => $exerciceComptableId,
            'ecriture_categorie_id' => 1,
        ], $modules));

        $response = $this->json('POST', '/api/v2/decomptes/creer-annuel', [
            'exercice_comptable_id' => $exerciceComptableId,
            'date' => '2099-06-30',
            'designation' => 'Décompte annuel',
            'ecrituresAmende' => true,
            'ecrituresAnnuel' => false,
            'ecrituresCours' => false,
            'ecrituresDivers' => false,
            'ecrituresTravail' => false,
            'ecrituresExercice' => true,
            'ecrituresIntervention' => false,
        ]);

        $response->assertStatus(200);
        $this->assertSame(
            [ImputationBusiness::ECRITURE_MODULE_EXERCICE, ImputationBusiness::ECRITURE_MODULE_AMENDE],
            Ecriture::where('exercice_comptable_id', $exerciceComptableId)
                ->where('decompte_id', $response->json('data.id'))
                ->orderBy('module')
                ->pluck('module')
                ->all()
        );
    }
}
