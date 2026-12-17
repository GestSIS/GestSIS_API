<?php

namespace Tests\Feature;

use App\Domaine\Business\Facturation\FactureBusiness;
use App\Domaine\Business\Facturation\InterventionFacturationBusiness;
use App\Domaine\Business\InterventionBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Domaine\Business\TravauxParamBusiness;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\Article;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionFacturationPosition;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Tarif;
use App\Models\Travail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Une intervention facturée ne se modifie plus tant que sa facture n'est pas annulée ou supprimée.
 */
class InterventionFactureeTest extends TestCase
{
    use DatabaseTransactions;

    private const MESSAGE_FACTUREE = 'Cette intervention est facturée, annulez ou supprimez sa facture pour la modifier.';
    private const MESSAGE_SUPPRESSION = "Supprimez d'abord la facture de cette intervention.";

    private Intervention $intervention;
    private Facture $facture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->intervention = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_VALIDE]);
        $this->facture = Facture::factory()->create(['intervention_id' => $this->intervention->id]);
    }

    public function testVehiculesAndMaterielsAreLocked(): void
    {
        $vehicule = $this->vehicule();
        $materiel = InterventionMateriel::factory()->create(['intervention_id' => $this->intervention->id, 'quantite' => 2]);
        $autreVehicule = Article::factory()->create();

        $appels = [
            ['POST', 'vehicules', ['vehicules' => [$autreVehicule->id]]],
            ['PUT', 'vehicules', ['vehicules' => [['id' => $vehicule->id, 'heures_engagement' => 9, 'km' => 9]]]],
            ['DELETE', 'vehicules', ['vehicules' => [$vehicule->vehicule_id]]],
            ['PUT', 'materiels', ['materiels' => [['id' => $materiel->id, 'quantite' => 9]]]],
            ['DELETE', 'materiels', ['materiels' => [$materiel->id]]],
        ];
        foreach ($appels as [$method, $chemin, $data]) {
            $this->assertRefuse($this->appel($method, "/$chemin", $data), self::MESSAGE_FACTUREE);
        }

        $this->assertSame([$vehicule->id], InterventionVehicule::where('intervention_id', $this->intervention->id)->pluck('id')->all());
        $this->assertEquals(2, $materiel->fresh()->quantite);
    }

    public function testDevalidationNeedsFactureAnnulee(): void
    {
        $this->assertRefuse($this->appel('POST', '/devalider'), self::MESSAGE_FACTUREE);
        $this->assertSame(InterventionBusiness::INTERVENTION_STATUT_VALIDE, $this->intervention->fresh()->statut);

        $this->facture->update(['statut' => FactureBusiness::STATUT_ANNULEE]);
        $this->appel('POST', '/devalider')->assertStatus(200);
    }

    public function testAnnulationImputationNeedsFactureAnnulee(): void
    {
        $this->intervention->update(['statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE]);
        $url = "/api/v2/imputation/intervention/{$this->intervention->id}";

        $this->assertRefuse($this->json('DELETE', $url, [], ['Sis-Key' => 1]), self::MESSAGE_FACTUREE);
        $this->assertSame(InterventionBusiness::INTERVENTION_STATUT_IMPUTE, $this->intervention->fresh()->statut);

        $this->facture->update(['statut' => FactureBusiness::STATUT_ANNULEE]);
        $this->json('DELETE', $url, [], ['Sis-Key' => 1])->assertStatus(200);
    }

    public function testOnlyInformationsPrintedOnFactureAreLocked(): void
    {
        $informations = $this->intervention->fresh()->only(['objet', 'date_debut', 'lieu', 'localite_id']);

        // L'APP renvoie tous les champs : ceux de la facture sont acceptés s'ils ne changent pas
        $this->appel('PUT', '', $informations + ['description' => 'Complétée'])
            ->assertStatus(200)
            ->assertJsonPath('data.description', 'Complétée');

        foreach (['objet' => 'Autre objet', 'date_debut' => '2025-02-03', 'lieu' => 'Autre lieu', 'localite_id' => 999] as $champ => $valeur) {
            $this->assertRefuse($this->appel('PUT', '', [$champ => $valeur]), self::MESSAGE_FACTUREE);
        }
        $this->assertSame($informations, $this->intervention->fresh()->only(array_keys($informations)));
    }

    public function testFactureAnnuleeStillLocksSuppressions(): void
    {
        $vehicule = $this->vehicule();
        $materiel = InterventionMateriel::factory()->create(['intervention_id' => $this->intervention->id]);
        FactureLigne::factory()->create(['facture_id' => $this->facture->id, 'intervention_vehicule_id' => $vehicule->id]);
        FactureLigne::factory()->create(['facture_id' => $this->facture->id, 'intervention_materiel_id' => $materiel->id]);
        $this->facture->update(['statut' => FactureBusiness::STATUT_ANNULEE]);

        $this->appel('PUT', '/vehicules', ['vehicules' => [['id' => $vehicule->id, 'heures_engagement' => 9, 'km' => 9]]])->assertStatus(200);
        $this->assertRefuse($this->appel('DELETE', '/vehicules', ['vehicules' => [$vehicule->vehicule_id]]), self::MESSAGE_SUPPRESSION);
        $this->assertRefuse($this->appel('DELETE', '/materiels', ['materiels' => [$materiel->id]]), self::MESSAGE_SUPPRESSION);
        $this->assertRefuse($this->appel('DELETE', ''), self::MESSAGE_SUPPRESSION);

        $this->facture->delete();
        $this->appel('DELETE', '/vehicules', ['vehicules' => [$vehicule->vehicule_id]])->assertStatus(204);
    }

    public function testDestroyInterventionDeletesJustificatifs(): void
    {
        Storage::fake();
        Storage::put('documents/1/facturation/quittance.pdf', 'contenu');
        $this->facture->delete();
        $facturation = InterventionFacturation::factory()->create(['intervention_id' => $this->intervention->id]);
        InterventionFacturationPosition::factory()->create([
            'intervention_facturation_id' => $facturation->id,
            'justificatif_path' => 'documents/1/facturation/quittance.pdf',
            'justificatif_filename' => 'quittance.pdf',
        ]);

        $this->appel('DELETE', '')->assertSuccessful();

        $this->assertModelMissing($this->intervention);
        $this->assertModelMissing($facturation);
        Storage::assertMissing('documents/1/facturation/quittance.pdf');
    }

    public function testTravauxAreLocked(): void
    {
        $travail = $this->travail();
        $data = $travail->only(['designation', 'date', 'quantite', 'sapeur_id', 'travail_type_id', 'intervention_id', 'exercice_comptable_id']);
        $autre = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_VALIDE]);
        $ailleurs = $this->travail(['intervention_id' => $autre->id]);

        $actions = [
            'ajouter' => fn () => TravauxBusiness::ajouter([$data], $travail->auteur_id, true, true, true),
            'modifier' => fn () => TravauxBusiness::modifier($travail->id, ['quantite' => 9] + $data, $travail->auteur_id, true, true),
            'déplacer ailleurs' => fn () => TravauxBusiness::modifier($travail->id, ['intervention_id' => $autre->id] + $data, $travail->auteur_id, true, true),
            'déplacer ici' => fn () => TravauxBusiness::modifier($ailleurs->id, $data, $travail->auteur_id, true, true),
            'supprimer' => fn () => TravauxBusiness::supprimer($travail->id, $travail->auteur_id, true, true),
            'examiner' => fn () => TravauxBusiness::review($travail->id, false, 'Refus', null, true, true, true),
        ];
        foreach ($actions as $nom => $action) {
            try {
                $action();
                $this->fail("$nom : aurait dû être refusé");
            } catch (InvalidActionException $e) {
                $this->assertSame(self::MESSAGE_FACTUREE, $e->getMessage(), $nom);
            }
        }

        $this->assertSame($autre->id, $ailleurs->fresh()->intervention_id);
        $this->assertSame([$travail->id], Travail::where('intervention_id', $this->intervention->id)->pluck('id')->all());
    }

    public function testTravailOnFactureAnnuleeCannotBeDeleted(): void
    {
        $travail = $this->travail();
        $libre = $this->travail();
        FactureLigne::factory()->create(['facture_id' => $this->facture->id, 'travail_id' => $travail->id]);
        $this->facture->update(['statut' => FactureBusiness::STATUT_ANNULEE]);

        TravauxBusiness::supprimer($libre->id, $libre->auteur_id, true, true);
        $this->assertModelMissing($libre);

        $this->expectExceptionMessage("Cette fiche figure sur une facture annulée, supprimez d'abord la facture.");
        TravauxBusiness::supprimer($travail->id, $travail->auteur_id, true, true);
    }

    public function testTravailMovedToOtherInterventionLosesItsTarif(): void
    {
        $this->facture->delete();
        $tarif = ['tarif_id' => Tarif::factory()->create()->id, 'facturation' => InterventionFacturationBusiness::FACTURATION_FACTURE];
        $travail = $this->travail($tarif);
        $data = $travail->only(['designation', 'date', 'quantite', 'sapeur_id', 'travail_type_id', 'intervention_id', 'exercice_comptable_id']);

        TravauxBusiness::modifier($travail->id, ['quantite' => 9] + $data, $travail->auteur_id, true, true);
        $this->assertSame($tarif, $travail->fresh()->only(['tarif_id', 'facturation']));

        $autre = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_VALIDE]);
        TravauxBusiness::modifier($travail->id, ['intervention_id' => $autre->id] + $data, $travail->auteur_id, true, true);
        $this->assertSame(['tarif_id' => null, 'facturation' => null], $travail->fresh()->only(['tarif_id', 'facturation']));
    }

    private function assertRefuse(TestResponse $response, string $message): void
    {
        $response->assertStatus(422)->assertJsonPath('message', $message);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function appel(string $method, string $chemin, array $data = []): TestResponse
    {
        return $this->json($method, "/api/v2/interventions/{$this->intervention->id}$chemin", $data, ['Sis-Key' => 1]);
    }

    private function vehicule(): InterventionVehicule
    {
        return InterventionVehicule::forceCreate([
            'intervention_id' => $this->intervention->id,
            'vehicule_id' => Article::factory()->create()->id,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function travail(array $attributes = []): Travail
    {
        $type = TravauxParamBusiness::ajouterType([
            'designation' => 'Rédition',
            'actif' => true,
            'ecriture_categorie_id' => 1,
            'type_unite_id' => 2,
            'lien_intervention' => true,
            'fonctions' => [['type' => 1, 'tarif' => 30.00, 'compte_id' => 1, 'fonction_id' => null]],
        ]);

        return Travail::forceCreate($attributes + [
            'designation' => 'Rédition',
            'date' => '2026-01-01',
            'date_demande' => '2026-01-01',
            'quantite' => 2,
            'justification' => '',
            'statut' => TravauxBusiness::TRAVAIL_STATUT_VALIDE,
            'sapeur_id' => $this->intervention->sapeur_id,
            'auteur_id' => $this->intervention->sapeur_id,
            'travail_type_id' => $type->id,
            'exercice_comptable_id' => $this->intervention->exercice_comptable_id,
            'intervention_id' => $this->intervention->id,
        ]);
    }
}
