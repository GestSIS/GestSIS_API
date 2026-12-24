<?php

namespace Tests\Feature;

use App\Domaine\Business\Facturation\InterventionFacturationBusiness;
use App\Domaine\Business\Facturation\TarifBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Models\Article;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\EcritureCategorie;
use App\Models\ExerciceComptable;
use App\Models\FacturationParam;
use App\Models\Facture;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionFacturationPosition;
use App\Models\InterventionMateriel;
use App\Models\InterventionSapeur;
use App\Models\InterventionVehicule;
use App\Models\MaterielType;
use App\Models\Sapeur;
use App\Models\Tarif;
use App\Models\TarifGrille;
use App\Models\Travail;
use App\Models\TravailType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InterventionFacturationTest extends TestCase
{
    use DatabaseTransactions;

    private const FACTURE = InterventionFacturationBusiness::FACTURATION_FACTURE;
    private const OFFERT = InterventionFacturationBusiness::FACTURATION_OFFERT;

    private Intervention $intervention;
    private InterventionFacturation $facturation;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->intervention = Intervention::factory()->create();
        $this->facturation = InterventionFacturation::factory()->create(['intervention_id' => $this->intervention->id]);
        $this->url = "/api/v2/interventions/{$this->intervention->id}";
    }

    public function testShowReturnsPreparationWithPositions(): void
    {
        $position = InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $this->facturation->id]);

        $this->appel('GET', 'facturation')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $this->facturation->id)
            ->assertJsonPath('data.positions.0.id', $position->id);
    }

    public function testShowIsNullWithoutPreparation(): void
    {
        $this->facturation->delete();

        $this->appel('GET', 'facturation')->assertStatus(200)->assertExactJson(['data' => null]);
    }

    public function testInterventionsAFacturerOfExercice(): void
    {
        $exercice = ExerciceComptable::create([
            'annee' => 2090,
            'designation' => 'Année comptable 2090',
            'debut' => '2090-01-01',
            'fin' => '2090-12-31',
            'boucle' => false,
        ]);
        $aFacturer = ['statut_facturation' => InterventionFacturationBusiness::STATUT_A_FACTURER];
        $premiere = Intervention::factory()->create(['exercice_comptable_id' => $exercice->id, 'date_debut' => '2090-01-01'] + $aFacturer);
        $derniere = Intervention::factory()->create(['exercice_comptable_id' => $exercice->id, 'date_debut' => '2090-12-01'] + $aFacturer);
        Intervention::factory()->create([
            'exercice_comptable_id' => $exercice->id,
            'statut_facturation' => InterventionFacturationBusiness::STATUT_FACTUREE,
        ]);
        $autreExercice = ExerciceComptable::where('id', '<>', $exercice->id)->value('id');
        Intervention::factory()->create(['exercice_comptable_id' => $autreExercice] + $aFacturer);

        $response = $this->json('GET', '/api/v2/interventions-a-facturer', ['exercice_comptable_id' => $exercice->id], ['Sis-Key' => 1]);

        $response->assertStatus(200);
        $this->assertSame([$derniere->id, $premiere->id], array_column($response->json('data'), 'id'));
        $this->assertSame(['id', 'date_debut', 'objet', 'lieu', 'statut'], array_keys($response->json('data.0')));
    }

    public function testDecisionDoesNotCreatePreparation(): void
    {
        FacturationParam::query()->delete();
        $this->facturation->delete();

        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 1])
            ->assertStatus(200)
            ->assertJsonPath('data.statut_facturation', 1);

        $this->assertFalse($this->intervention->facturation()->exists());
    }

    public function testPreparationIsCreatedFromParams(): void
    {
        $grille = TarifGrille::factory()->create();
        $this->params(['tarif_grille_id' => $grille->id, 'montant_forfait' => 450, 'delai_paiement' => 20]);
        $intervention = Intervention::factory()->create([
            'date_debut' => '2026-10-12',
            'objet' => 'Feu de cuisine',
            'proprietaire' => "Régie\n2000 Neuchâtel",
            'statut_facturation' => InterventionFacturationBusiness::STATUT_A_FACTURER,
        ]);

        $this->json('POST', "/api/v2/interventions/$intervention->id/facturation", [], ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.intervention_id', $intervention->id)
            ->assertJsonPath('data.positions', []);

        $facturation = $intervention->facturation()->sole();
        $this->assertFalse($facturation->forfait);
        $this->assertSame($grille->id, $facturation->tarif_grille_id);
        $this->assertSame('450.00', $facturation->montant_forfait);
        $this->assertSame('Intervention du 12.10.2026 — Feu de cuisine, forfait', $facturation->designation_forfait);
        $this->assertSame("Régie\n2000 Neuchâtel", $facturation->debiteur);
        $this->assertSame(20, $facturation->delai_paiement);
    }

    public function testPreparationWithoutGrilleIsAuForfait(): void
    {
        $this->params(['tarif_grille_id' => null]);
        $this->facturation->delete();
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 1]);

        $this->appel('POST', 'facturation')->assertStatus(201);

        $this->assertTrue($this->intervention->facturation()->sole()->forfait);
    }

    public function testPreparationWithoutParamsIsRefused(): void
    {
        FacturationParam::query()->delete();
        $this->facturation->delete();
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 1]);

        $this->appel('POST', 'facturation')->assertStatus(422);
    }

    public function testPreparationNeedsDecisionAFacturer(): void
    {
        $this->facturation->delete();

        $this->appel('POST', 'facturation')
            ->assertStatus(422)
            ->assertJsonPath('message', "Cette intervention n'est pas à facturer.");
    }

    public function testPreparationIsCreatedOnlyOnce(): void
    {
        $this->params([]);
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 1]);

        $this->appel('POST', 'facturation')
            ->assertStatus(422)
            ->assertJsonPath('message', 'La facture de cette intervention est déjà en préparation.');
    }

    public function testNePasFacturerKeepsPreparation(): void
    {
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 2])->assertJsonPath('data.statut_facturation', 2);
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 1])->assertJsonPath('data.statut_facturation', 1);

        $this->assertModelExists($this->facturation);
    }

    public function testDecisionCanBeResetAndKeepsPreparation(): void
    {
        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 0])
            ->assertStatus(200)
            ->assertJsonPath('data.statut_facturation', 0);

        $this->assertModelExists($this->facturation);
    }

    public function testChangingGrilleResetsTarifsOfLignes(): void
    {
        $vehicule = $this->vehicule(['tarif_id' => $this->tarif(TarifBusiness::SECTION_VEHICULE, [ImputationBusiness::UNITE_KM => 2])->id, 'facturation_km' => self::FACTURE]);
        $travail = $this->travail(['facturation' => self::OFFERT]);

        $this->appel('PUT', 'facturation', $this->entete(['remarque' => 'Même grille']))->assertStatus(200);
        $this->assertSame(self::FACTURE, $vehicule->fresh()->facturation_km);

        $nouvelle = TarifGrille::factory()->create();
        $this->appel('PUT', 'facturation', $this->entete(['tarif_grille_id' => $nouvelle->id]))
            ->assertStatus(200)
            ->assertJsonPath('data.tarif_grille_id', $nouvelle->id)
            ->assertJsonPath('data.debiteur', '');

        $this->assertNull($vehicule->fresh()->tarif_id);
        $this->assertNull($vehicule->fresh()->facturation_km);
        $this->assertNull($travail->fresh()->facturation);
    }

    public function testTarifMustBelongToGrilleAndSection(): void
    {
        $vehicule = $this->vehicule();
        $autreGrille = Tarif::factory()->create(['section' => TarifBusiness::SECTION_VEHICULE]);
        $autreSection = $this->tarif(TarifBusiness::SECTION_MATERIEL, [ImputationBusiness::UNITE_HEURE => 10]);

        foreach ([$autreGrille, $autreSection] as $tarif) {
            $this->appel('PUT', "facturation/vehicules/$vehicule->id", $this->choixVehicule($tarif))->assertStatus(422);
            $this->appel('PUT', 'facturation', $this->entete(['tarif_personnel_id' => $tarif->id]))->assertStatus(422);
        }

        $this->assertNull($vehicule->fresh()->tarif_id);
    }

    public function testStatutWithoutComposanteIsNull(): void
    {
        $vehicule = $this->vehicule();
        $tarif = $this->tarif(TarifBusiness::SECTION_VEHICULE, [ImputationBusiness::UNITE_FORFAIT => 44, ImputationBusiness::UNITE_KM => 1]);

        $this->appel('PUT', "facturation/vehicules/$vehicule->id", $this->choixVehicule($tarif))
            ->assertStatus(200)
            ->assertJsonPath('data.tarif_id', $tarif->id)
            ->assertJsonPath('data.facturation_base', self::FACTURE)
            ->assertJsonPath('data.facturation_heures', null)
            ->assertJsonPath('data.facturation_km', self::FACTURE);

        $this->appel('PUT', "facturation/vehicules/$vehicule->id", $this->choixVehicule(null))
            ->assertStatus(200)
            ->assertJsonPath('data.facturation_base', null);
    }

    public function testLigneOfAnotherInterventionIsNotFound(): void
    {
        $vehicule = $this->vehicule(['intervention_id' => Intervention::factory()->create()->id]);

        $this->appel('PUT', "facturation/vehicules/$vehicule->id", $this->choixVehicule(null))->assertStatus(404);
    }

    public function testMaterielKeepsStatutsOfItsTarif(): void
    {
        $materiel = $this->materiel(['quantite' => 2]);
        $tarif = $this->tarif(TarifBusiness::SECTION_MATERIEL, [ImputationBusiness::UNITE_PIECE => 10]);

        $this->appel('PUT', "facturation/materiels/$materiel->id", ['tarif_id' => $tarif->id, 'facturation_quantite' => self::OFFERT, 'facturation_heures' => self::FACTURE])
            ->assertStatus(200)
            ->assertJsonPath('data.designation', 'Motopompe')
            ->assertJsonPath('data.tarif_id', $tarif->id)
            ->assertJsonPath('data.facturation_quantite', self::OFFERT)
            ->assertJsonPath('data.facturation_heures', null);
    }

    public function testAncienMaterielCannotHaveTarif(): void
    {
        $materiel = InterventionMateriel::factory()->create(['intervention_id' => $this->intervention->id]);
        $tarif = $this->tarif(TarifBusiness::SECTION_MATERIEL, [ImputationBusiness::UNITE_PIECE => 10]);
        $choix = ['tarif_id' => $tarif->id, 'facturation_quantite' => 1, 'facturation_heures' => null];

        $this->appel('PUT', "facturation/materiels/$materiel->id", $choix)->assertStatus(422);
        $this->appel('PUT', "facturation/materiels/$materiel->id", ['tarif_id' => null] + $choix)->assertStatus(200);
    }

    public function testTravailTarifMustHaveUniteOfFiche(): void
    {
        $travail = $this->travail();
        $km = $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_KM => 2]);
        $heure = $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_HEURE => 45]);
        $forfait = $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_FORFAIT => 150]);

        foreach ([[$km, 422], [$heure, 200], [$forfait, 200]] as [$tarif, $status]) {
            $choix = ['tarif_id' => $tarif->id, 'facturation' => self::FACTURE];
            $this->appel('PUT', "facturation/travaux/$travail->id", $choix)->assertStatus($status);
        }

        // Une fois choisi, le tarif ne peut plus changer d'unité
        $tarif = ['section' => TarifBusiness::SECTION_TRAVAIL, 'designation' => 'Dossier', 'tri' => 0, 'actif' => true];
        $composante = ['designation' => 'Dossier', 'prix' => 160, 'tri' => 0];
        foreach ([[ImputationBusiness::UNITE_KM, 422], [ImputationBusiness::UNITE_FORFAIT, 200]] as [$unite, $status]) {
            $this->json(
                'PUT',
                "/api/v2/tarif-grilles/$forfait->tarif_grille_id/tarifs/$forfait->id",
                $tarif + ['composantes' => [$composante + ['type_unite_id' => $unite]]],
                ['Sis-Key' => 1],
            )->assertStatus($status);
        }
    }

    public function testLignesAuForfaitIgnoreDetail(): void
    {
        $this->facturation->update(['forfait' => true, 'montant_forfait' => 400, 'designation_forfait' => 'Forfait']);
        InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $this->facturation->id]);

        $this->appel('GET', 'facturation/lignes')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.section', InterventionFacturationBusiness::SECTION_FORFAIT)
            ->assertJsonPath('data.0.designation', 'Forfait')
            ->assertJsonPath('data.0.total', '400.00');
    }

    public function testLignesVehiculesAndMateriels(): void
    {
        $vehicule = $this->vehicule([
            'tarif_id' => $this->tarif(TarifBusiness::SECTION_VEHICULE, [
                ImputationBusiness::UNITE_FORFAIT => 132,
                ImputationBusiness::UNITE_HEURE => 132,
                ImputationBusiness::UNITE_KM => 2.6,
            ])->id,
            'km' => 18,
            'facturation_base' => self::FACTURE,
            // Heures non renseignées : pas de ligne
            'facturation_heures' => self::FACTURE,
            'facturation_km' => self::OFFERT,
        ]);
        $this->materiel([
            'tarif_id' => $this->tarif(TarifBusiness::SECTION_MATERIEL, [ImputationBusiness::UNITE_PIECE => 55, ImputationBusiness::UNITE_HEURE => 33])->id,
            'quantite' => 2,
            'heures_utilisation' => 5,
            // Pièces pas sur la facture
            'facturation_heures' => self::FACTURE,
        ]);

        $this->assertLignes([
            [1, TarifBusiness::SECTION_VEHICULE, 'Tonne-pompe', '1.00', '132.00', '132.00', self::FACTURE],
            [2, TarifBusiness::SECTION_VEHICULE, 'Tonne-pompe', '18.00', '2.60', '46.80', self::OFFERT],
            [3, TarifBusiness::SECTION_MATERIEL, 'Motopompe', '5.00', '33.00', '165.00', self::FACTURE],
        ]);
        $this->appel('GET', 'facturation/lignes')->assertJsonPath('data.0.intervention_vehicule_id', $vehicule->id);
    }

    public function testLignePersonnelWithTarifCountsHoursWithoutPiquet(): void
    {
        $sapeurs = Sapeur::factory()->count(3)->create();
        $this->presence($sapeurs[0], '2026-01-01 10:00', '2026-01-01 12:30');
        $this->presence($sapeurs[0], '2026-01-01 23:00', '2026-01-02 00:15');
        $this->presence($sapeurs[1], '2026-01-01 10:00', '2026-01-01 11:00');
        $this->presence($sapeurs[2], '2026-01-01 10:00', '2026-01-01 20:00', piquet: true);
        $this->facturation->update([
            'tarif_personnel_id' => $this->tarif(TarifBusiness::SECTION_PERSONNEL, [ImputationBusiness::UNITE_HEURE => 33])->id,
            'facturation_personnel' => self::FACTURE,
        ]);

        $this->assertLignes([[1, TarifBusiness::SECTION_PERSONNEL, null, '4.75', '33.00', '156.75', self::FACTURE]]);
        $this->appel('GET', 'facturation/lignes')->assertJsonPath('data.0.designation', 'Personnel engagé (2 personnes)');
    }

    public function testLignesAuCoutEffectif(): void
    {
        $facture = $this->travail(['facturation' => self::OFFERT, 'quantite' => 4]);
        $refusee = $this->travail(['facturation' => self::FACTURE, 'statut' => TravauxBusiness::TRAVAIL_STATUT_INVALIDE]);
        $nonFacturee = $this->travail();
        $this->ecriture(['total' => 100.5]);
        $this->ecriture(['total' => 50]);
        $this->ecriture(['total' => 120, 'travail_id' => $facture->id]);
        $this->ecriture(['total' => 80, 'travail_id' => $nonFacturee->id]);
        $this->facturation->update(['facturation_personnel' => self::FACTURE]);

        $this->assertLignes([
            [1, TarifBusiness::SECTION_PERSONNEL, null, null, null, '150.50', self::FACTURE],
            [2, TarifBusiness::SECTION_TRAVAIL, null, '4.00', null, '120.00', self::OFFERT],
        ]);
        $this->assertModelExists($refusee);
    }

    public function testLignesTravauxWithTarif(): void
    {
        $this->travail(['facturation' => self::FACTURE, 'quantite' => 2.5, 'tarif_id' => $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_HEURE => 45])->id]);
        $this->travail(['facturation' => self::FACTURE, 'quantite' => 3, 'tarif_id' => $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_FORFAIT => 150])->id]);

        $this->assertLignes([
            [1, TarifBusiness::SECTION_TRAVAIL, null, '2.50', '45.00', '112.50', self::FACTURE],
            [2, TarifBusiness::SECTION_TRAVAIL, null, '1.00', '150.00', '150.00', self::FACTURE],
        ]);
    }

    public function testTotalOfEachLigneIsRoundedTo5Centimes(): void
    {
        $sapeur = Sapeur::factory()->create();
        $this->presence($sapeur, '2026-01-01 10:00', '2026-01-01 10:20');
        $this->facturation->update([
            'tarif_personnel_id' => $this->tarif(TarifBusiness::SECTION_PERSONNEL, [ImputationBusiness::UNITE_HEURE => 72])->id,
            'facturation_personnel' => self::FACTURE,
        ]);
        $this->vehicule([
            'tarif_id' => $this->tarif(TarifBusiness::SECTION_VEHICULE, [ImputationBusiness::UNITE_KM => 2.61])->id,
            'km' => 3,
            'facturation_km' => self::FACTURE,
        ]);
        $this->materiel([
            'tarif_id' => $this->tarif(TarifBusiness::SECTION_MATERIEL, [ImputationBusiness::UNITE_PIECE => 1.03])->id,
            'quantite' => 1,
            'facturation_quantite' => self::FACTURE,
        ]);
        $this->travail(['facturation' => self::FACTURE, 'quantite' => 1, 'tarif_id' => $this->tarif(TarifBusiness::SECTION_TRAVAIL, [ImputationBusiness::UNITE_HEURE => 45.56])->id]);
        $effectif = $this->travail(['facturation' => self::FACTURE, 'quantite' => 1]);
        $this->ecriture(['total' => 20.04, 'travail_id' => $effectif->id]);
        $rabais = ['designation' => 'Rabais', 'information' => false, 'quantite' => 1, 'type_unite_id' => ImputationBusiness::UNITE_PIECE, 'prix' => -10.04];
        $this->appel('POST', 'facturation-positions', ['positions' => [$rabais]])->assertStatus(201);

        $totaux = fn (): array => array_column($this->appel('GET', 'facturation/lignes')->assertStatus(200)->json('data'), 'total');
        $this->assertSame(['23.75', '7.85', '1.05', '45.55', '20.05', '-10.05'], $totaux());

        // Personnel au coût effectif
        $this->ecriture(['total' => 100.02]);
        $this->facturation->update(['tarif_personnel_id' => null]);
        $this->assertSame('100.00', $totaux()[0]);
    }

    public function testPositionsGiveLignes(): void
    {
        $rabais = ['designation' => 'Rabais', 'information' => false, 'quantite' => 1, 'type_unite_id' => ImputationBusiness::UNITE_PIECE, 'prix' => -50];
        $information = ['designation' => 'Tuyau percé', 'information' => true, 'prix' => 12];
        $this->appel('POST', 'facturation-positions', ['positions' => [$rabais, $information]])
            ->assertStatus(201)
            ->assertJsonCount(2, 'data');

        $this->assertLignes([
            [1, TarifBusiness::SECTION_DIVERS, null, '1.00', '-50.00', '-50.00', self::FACTURE],
            [2, TarifBusiness::SECTION_DIVERS, null, null, null, '0.00', null],
        ]);
    }

    public function testPositionTitreIsGivenToLigne(): void
    {
        $position = ['titre' => 'Motopompe', 'information' => false, 'quantite' => 1, 'type_unite_id' => ImputationBusiness::UNITE_PIECE, 'prix' => 80];
        $this->appel('POST', 'facturation-positions', ['positions' => [['designation' => 'Taxe de base'] + $position, ['designation' => 'Engagement'] + $position]])
            ->assertStatus(201)
            ->assertJsonPath('data.0.titre', 'Motopompe');

        $this->assertLignes([
            [1, TarifBusiness::SECTION_DIVERS, 'Motopompe', '1.00', '80.00', '80.00', self::FACTURE],
            [2, TarifBusiness::SECTION_DIVERS, 'Motopompe', '1.00', '80.00', '80.00', self::FACTURE],
        ]);
    }

    public function testNoPositionIsAddedWhenOneIsInvalid(): void
    {
        $valide = ['designation' => 'Taxe de base', 'information' => false, 'quantite' => 1, 'type_unite_id' => ImputationBusiness::UNITE_PIECE, 'prix' => 80];

        $this->appel('POST', 'facturation-positions', ['positions' => [$valide, ['prix' => null] + $valide]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('positions.1.prix');

        $this->assertLignes([]);
    }

    public function testUpdateAndDestroyPosition(): void
    {
        $position = InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $this->facturation->id, 'complement' => 'Ticket']);
        $autre = InterventionFacturationPosition::factory()->create();

        $this->appel('PUT', "facturation-positions/$position->id", ['designation' => 'Information', 'information' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.prix', null)
            ->assertJsonPath('data.complement', null);
        $this->appel('DELETE', "facturation-positions/$autre->id")->assertStatus(404);
        $this->appel('DELETE', "facturation-positions/$position->id")->assertStatus(204);

        $this->assertModelMissing($position);
        $this->assertModelExists($autre);
    }

    public function testJustificatifIsReplacedAndDeletedWithPosition(): void
    {
        Storage::fake();
        $position = InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $this->facturation->id]);
        $url = "facturation-positions/$position->id";

        $this->appel('GET', "$url/justificatif")->assertStatus(404);
        $this->appel('POST', "$url/justificatif", ['justificatif_file' => UploadedFile::fake()->create('ancien.pdf', 10, 'application/pdf')])->assertStatus(201);
        $ancien = $position->fresh()->justificatif_path;
        $this->appel('POST', "$url/justificatif", ['justificatif_file' => UploadedFile::fake()->create('ticket.pdf', 10, 'application/pdf')])
            ->assertStatus(201)
            ->assertJsonPath('data.justificatif_filename', 'ticket.pdf');

        Storage::assertMissing($ancien);
        $this->appel('GET', "$url/justificatif")->assertStatus(200)->assertDownload('ticket.pdf');

        $this->appel('DELETE', $url)->assertStatus(204);
        $this->assertSame([], Storage::allFiles());
    }

    public function testDestroyJustificatifKeepsPosition(): void
    {
        Storage::fake();
        Storage::put('documents/1/facturation/ticket.pdf', 'pdf');
        $position = InterventionFacturationPosition::factory()->create([
            'intervention_facturation_id' => $this->facturation->id,
            'justificatif_path' => 'documents/1/facturation/ticket.pdf',
            'justificatif_filename' => 'ticket.pdf',
        ]);

        $this->appel('DELETE', "facturation-positions/$position->id/justificatif")->assertStatus(204);

        $this->assertNull($position->fresh()->justificatif_path);
        $this->assertSame([], Storage::allFiles());
    }

    public function testPreparationIsReadOnlyOnceFacturee(): void
    {
        $vehicule = $this->vehicule();
        $position = InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $this->facturation->id]);
        Facture::factory()->create(['intervention_id' => $this->intervention->id]);

        $this->appel('PUT', 'statut-facturation', ['statut_facturation' => 2])->assertStatus(422);
        $this->appel('PUT', 'facturation', $this->entete())->assertStatus(422);
        $this->appel('PUT', "facturation/vehicules/$vehicule->id", $this->choixVehicule(null))->assertStatus(422);
        $this->appel('POST', 'facturation-positions', ['positions' => [['designation' => 'Information', 'information' => true]]])->assertStatus(422);
        $this->appel('DELETE', "facturation-positions/$position->id")->assertStatus(422);
        $this->appel('GET', 'facturation')->assertStatus(200);

        $this->assertModelExists($position);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function appel(string $method, string $chemin, array $data = []): TestResponse
    {
        return $this->json($method, "$this->url/$chemin", $data, ['Sis-Key' => 1]);
    }

    /**
     * @param array<int, array<int, mixed>> $attendues tri, section, titre, quantite, prix, total et facturation de chaque ligne
     */
    private function assertLignes(array $attendues): void
    {
        $lignes = array_map(
            fn (array $ligne): array => [$ligne['tri'], $ligne['section'], $ligne['titre'], $ligne['quantite'], $ligne['prix'], $ligne['total'], $ligne['facturation']],
            $this->appel('GET', 'facturation/lignes')->assertStatus(200)->json('data'),
        );

        $this->assertSame($attendues, $lignes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function params(array $attributes): void
    {
        FacturationParam::updateOrCreate([], $attributes + [
            'compte_id' => Compte::where('produit', true)->value('id'),
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function entete(array $attributes = []): array
    {
        return $attributes + [
            'forfait' => false,
            'tarif_grille_id' => $this->facturation->tarif_grille_id,
            'tarif_personnel_id' => null,
            'facturation_personnel' => null,
            'debiteur' => null,
            'reference_debiteur' => null,
            'remarque' => null,
            'compte_id' => $this->facturation->compte_id,
            'delai_paiement' => 30,
        ];
    }

    /**
     * Tarif de la grille de la préparation.
     *
     * @param array<int, float> $prix prix par unité
     */
    private function tarif(int $section, array $prix): Tarif
    {
        $tarif = Tarif::factory()->create(['tarif_grille_id' => $this->facturation->tarif_grille_id, 'section' => $section]);
        foreach (array_keys($prix) as $tri => $unite) {
            $tarif->composantes()->create(['designation' => "Unité $unite", 'prix' => $prix[$unite], 'type_unite_id' => $unite, 'tri' => $tri]);
        }

        return $tarif;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function vehicule(array $attributes = []): InterventionVehicule
    {
        return InterventionVehicule::forceCreate($attributes + [
            'intervention_id' => $this->intervention->id,
            'vehicule_id' => Article::factory()->create(['designation' => 'Tonne-pompe'])->id,
        ]);
    }

    /**
     * @return array<string, ?int>
     */
    private function choixVehicule(?Tarif $tarif): array
    {
        return [
            'tarif_id' => $tarif?->id,
            'facturation_base' => self::FACTURE,
            'facturation_heures' => self::FACTURE,
            'facturation_km' => self::FACTURE,
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function materiel(array $attributes): InterventionMateriel
    {
        return InterventionMateriel::factory()
            ->pourType(MaterielType::factory()->create(['designation' => 'Motopompe']))
            ->create($attributes + ['intervention_id' => $this->intervention->id]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function travail(array $attributes = []): Travail
    {
        $type = TravailType::where('type_unite_id', ImputationBusiness::UNITE_HEURE)->first() ?? TravailType::create([
            'designation' => 'Rédition',
            'actif' => true,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
        ]);

        return Travail::forceCreate($attributes + [
            'designation' => 'Rédition',
            'date' => '2026-01-01',
            'date_demande' => '2026-01-01',
            'quantite' => 1,
            'justification' => '',
            'statut' => TravauxBusiness::TRAVAIL_STATUT_VALIDE,
            'sapeur_id' => $this->intervention->sapeur_id,
            'auteur_id' => $this->intervention->sapeur_id,
            'travail_type_id' => $type->id,
            'exercice_comptable_id' => $this->intervention->exercice_comptable_id,
            'intervention_id' => $this->intervention->id,
        ]);
    }

    private function presence(Sapeur $sapeur, string $debut, string $fin, bool $piquet = false): void
    {
        InterventionSapeur::forceCreate([
            'intervention_id' => $this->intervention->id,
            'sapeur_id' => $sapeur->id,
            'debut' => $debut,
            'fin' => $fin,
            'piquet' => $piquet,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ecriture(array $attributes): void
    {
        Ecriture::create($attributes + [
            'designation' => 'Solde',
            'tarif' => 30,
            'quantite' => 1,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
            'date' => '2026-01-01',
            'sapeur_id' => $this->intervention->sapeur_id,
            'compte_id' => Compte::value('id'),
            'exercice_comptable_id' => $this->intervention->exercice_comptable_id,
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
            'intervention_id' => $this->intervention->id,
            'type' => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
            'module' => ImputationBusiness::ECRITURE_MODULE_INTERVENTION,
        ]);
    }
}
