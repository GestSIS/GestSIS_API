<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\InterventionBusiness;
use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\Article;
use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Materiel;
use App\Models\MaterielCategorie;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MaterielMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private function materiel(array $extra = []): Materiel
    {
        return Materiel::create(array_merge(
            ['designation' => 'Ancien matériel', 'statut' => 1, 'tri' => 1, 'forfait' => 0, 'unite' => 0],
            $extra
        ));
    }

    private function vehicule(array $extra = []): Article
    {
        $type = MaterielType::factory()->create(['type' => MaterielTypeBusiness::TYPE_VEHICULE, 'est_emplacement' => true]);

        return Article::factory()->create(array_merge(['materiel_type_id' => $type->id], $extra));
    }

    private function ligne(Intervention $intervention, Materiel $materiel, float $quantite): InterventionMateriel
    {
        return InterventionMateriel::factory()->create([
            'intervention_id' => $intervention->id, 'materiel_id' => $materiel->id, 'quantite' => $quantite,
        ]);
    }

    private function migrer(Materiel $materiel, array $cible): TestResponse
    {
        return $this->json('POST', "/api/v2/materiels/{$materiel->id}/migrer", ['champ' => 'quantite', ...$cible], ['Sis-Key' => 1]);
    }

    private function migrerVersVehicule(Materiel $materiel, Article $vehicule, ?string $champ): TestResponse
    {
        return $this->json('POST', "/api/v2/materiels/{$materiel->id}/migrer-vehicule", ['vehicule_id' => $vehicule->id, 'champ' => $champ], ['Sis-Key' => 1]);
    }

    public function testMigrerRepointeLesLignesEtRendLeTypeDisponible(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_HEURE]);
        $type = MaterielType::factory()->create();
        // L'historique est imputé : la migration doit passer quand même.
        $intervention = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE]);
        $ligne = $this->ligne($intervention, $materiel, 3);

        $this->migrer($materiel, ['materiel_type_id' => $type->id])->assertNoContent();

        $this->assertDatabaseHas('intervention_materiel', [
            'id' => $ligne->id, 'materiel_id' => null, 'materiel_type_id' => $type->id, 'quantite' => 3, 'heures_utilisation' => null,
        ]);
        $this->assertDatabaseHas('materiel_types', [
            'id' => $type->id, 'disponible_intervention' => true, 'a_heures_utilisation' => false,
        ]);
        // Conservé jusqu'à l'étape C : les anciens mobiles lisent encore GET /materiels.
        $this->assertDatabaseHas('materiels', ['id' => $materiel->id]);
    }

    public function testDeuxMaterielsVersLeMemeTypeFusionnentSurUneIntervention(): void
    {
        $type = MaterielType::factory()->create();
        $intervention = Intervention::factory()->create();
        $materielA = $this->materiel();
        $materielB = $this->materiel();
        $this->ligne($intervention, $materielA, 2);
        $this->ligne($intervention, $materielB, 3);

        $this->migrer($materielA, ['materiel_type_id' => $type->id])->assertNoContent();
        $this->migrer($materielB, ['materiel_type_id' => $type->id])->assertNoContent();

        $lignes = InterventionMateriel::where('intervention_id', $intervention->id)->get();
        $this->assertCount(1, $lignes);
        $this->assertSame($type->id, $lignes[0]->materiel_type_id);
        $this->assertNull($lignes[0]->materiel_id);
        $this->assertSame('5.00', $lignes[0]->quantite);
    }

    public function testMigrerEnHeuresRemplitLesHeuresEtCompteUnElement(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_HEURE]);
        $type = MaterielType::factory()->create();
        $intervention = Intervention::factory()->create();
        $autreIntervention = Intervention::factory()->create();
        $ligne = $this->ligne($intervention, $materiel, 3);
        $this->ligne($autreIntervention, $materiel, 4);
        // Déjà 2 éléments et 1.5 h du même type sur la seconde intervention : tout s'additionne.
        $existante = InterventionMateriel::factory()->pourType($type)->create([
            'intervention_id' => $autreIntervention->id, 'quantite' => 2, 'heures_utilisation' => 1.5,
        ]);

        $this->migrer($materiel, ['materiel_type_id' => $type->id, 'champ' => 'heures_utilisation'])->assertNoContent();

        $this->assertDatabaseHas('intervention_materiel', [
            'id' => $ligne->id, 'materiel_id' => null, 'materiel_type_id' => $type->id, 'quantite' => 1, 'heures_utilisation' => 3,
        ]);
        $this->assertDatabaseHas('intervention_materiel', ['id' => $existante->id, 'quantite' => 3, 'heures_utilisation' => 5.5]);
        $this->assertSame(1, InterventionMateriel::where('intervention_id', $autreIntervention->id)->count());
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'a_heures_utilisation' => true]);
    }

    public function testMigrerExigeUnChampValide(): void
    {
        $materiel = $this->materiel();
        $type = MaterielType::factory()->create();
        $ligne = $this->ligne(Intervention::factory()->create(), $materiel, 3);

        foreach ([[], ['champ' => 'materiel_id']] as $champ) {
            $this->json('POST', "/api/v2/materiels/{$materiel->id}/migrer", ['materiel_type_id' => $type->id, ...$champ], ['Sis-Key' => 1])
                ->assertStatus(422)->assertJsonValidationErrors('champ');
        }

        $this->assertDatabaseHas('intervention_materiel', ['id' => $ligne->id, 'materiel_id' => $materiel->id]);
    }

    public function testMigrerUnMaterielSansLigneRendLeTypeDisponible(): void
    {
        $type = MaterielType::factory()->create();

        $this->migrer($this->materiel(), ['materiel_type_id' => $type->id])->assertNoContent();

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'disponible_intervention' => true]);
    }

    public function testMigrerVersUnNouveauType(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_AN]);
        $ligne = $this->ligne(Intervention::factory()->create(), $materiel, 12);
        $categorie = MaterielCategorie::factory()->create();

        $this->migrer($materiel, ['nouveau_type' => [
            'designation' => 'Sac de produit absorbant',
            'materiel_categorie_id' => $categorie->id,
        ]])->assertNoContent();

        $type = MaterielType::where('designation', 'Sac de produit absorbant')->sole();
        $this->assertDatabaseHas('materiel_types', [
            'id' => $type->id,
            'type' => MaterielTypeBusiness::TYPE_NONE,
            'materiel_categorie_id' => $categorie->id,
            'a_heures_utilisation' => false,
            'disponible_intervention' => true,
            'est_numerote' => false,
            'est_attribuable' => false,
            'est_taillee' => false,
            'a_batterie' => false,
        ]);
        $this->assertDatabaseHas('intervention_materiel', [
            'id' => $ligne->id, 'materiel_id' => null, 'materiel_type_id' => $type->id, 'quantite' => 12,
        ]);
    }

    public function testMigrerRefuseVehiculeHangarOuCibleAmbigue(): void
    {
        $materiel = $this->materiel();
        $type = MaterielType::factory()->create();
        $cibles = [
            ['materiel_type_id' => MaterielType::factory()->create(['type' => MaterielTypeBusiness::TYPE_VEHICULE])->id],
            ['materiel_type_id' => MaterielType::factory()->create(['type' => MaterielTypeBusiness::TYPE_HANGAR])->id],
            ['materiel_type_id' => $type->id, 'nouveau_type' => [
                'designation' => 'Ambigu',
                'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
            ]],
            [],
        ];
        $count = MaterielType::count();

        foreach ($cibles as $cible) {
            $this->migrer($materiel, $cible)->assertStatus(422)->assertJsonValidationErrors('materiel_type_id');
        }

        $this->assertSame($count, MaterielType::count());
    }

    public function testMigrerUnMaterielInexistantRenvoieUne404(): void
    {
        $type = MaterielType::factory()->create();

        $this->json('POST', '/api/v2/materiels/999999/migrer', ['materiel_type_id' => $type->id, 'champ' => 'quantite'], ['Sis-Key' => 1])->assertNotFound();
    }

    public function testMigrerVersVehiculeAjouteLesHeures(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_HEURE]);
        $vehicule = $this->vehicule();
        $intervention = Intervention::factory()->create();
        InterventionVehicule::create(['intervention_id' => $intervention->id, 'vehicule_id' => $vehicule->id, 'heures_engagement' => 1.5]);
        $ligne = $this->ligne($intervention, $materiel, 5);

        $this->migrerVersVehicule($materiel, $vehicule, 'heures_engagement')->assertNoContent();

        $engagement = InterventionVehicule::where('intervention_id', $intervention->id)->sole();
        $this->assertSame('6.50', $engagement->heures_engagement);
        $this->assertNull($engagement->km);
        $this->assertModelMissing($ligne);
    }

    public function testMigrerVersVehiculeCreeLEngagementEtAjouteLesKm(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_KM]);
        $vehicule = $this->vehicule(['supprime_le' => '2026-01-01']);
        $intervention = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE]);
        $ligne = $this->ligne($intervention, $materiel, 12);

        $this->migrerVersVehicule($materiel, $vehicule, 'km')->assertNoContent();

        $this->assertDatabaseHas('intervention_vehicule', [
            'intervention_id' => $intervention->id, 'vehicule_id' => $vehicule->id, 'km' => 12, 'heures_engagement' => null,
        ]);
        $this->assertModelMissing($ligne);
    }

    public function testMigrerVersVehiculeSansChampNeGardeQueLEngagement(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_FORFAIT]);
        $vehicule = $this->vehicule();
        $intervention = Intervention::factory()->create();
        $ligne = $this->ligne($intervention, $materiel, 1);

        $this->migrerVersVehicule($materiel, $vehicule, null)->assertNoContent();

        $this->assertDatabaseHas('intervention_vehicule', [
            'intervention_id' => $intervention->id, 'vehicule_id' => $vehicule->id, 'km' => null, 'heures_engagement' => null,
        ]);
        $this->assertModelMissing($ligne);
    }

    public function testMigrerVersVehiculeSuitLeChampChoisiEtNonLUnite(): void
    {
        $materiel = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_FORFAIT]);
        $vehicule = $this->vehicule();
        $intervention = Intervention::factory()->create();
        $this->ligne($intervention, $materiel, 3);

        $this->migrerVersVehicule($materiel, $vehicule, 'heures_engagement')->assertNoContent();

        $this->assertDatabaseHas('intervention_vehicule', [
            'intervention_id' => $intervention->id, 'vehicule_id' => $vehicule->id, 'km' => null, 'heures_engagement' => 3,
        ]);
    }

    public function testMigrerVersVehiculeExigeUnChampValide(): void
    {
        $materiel = $this->materiel();
        $vehicule = $this->vehicule();
        $ligne = $this->ligne(Intervention::factory()->create(), $materiel, 1);

        $this->migrerVersVehicule($materiel, $vehicule, 'vehicule_id')->assertStatus(422)->assertJsonValidationErrors('champ');
        $this->json('POST', "/api/v2/materiels/{$materiel->id}/migrer-vehicule", ['vehicule_id' => $vehicule->id], ['Sis-Key' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('champ');

        $this->assertModelExists($ligne);
    }

    public function testMigrerVersVehiculeRefuseUnArticleQuiNEstPasUnVehicule(): void
    {
        $materiel = $this->materiel();
        $article = Article::factory()->create(['materiel_type_id' => MaterielType::factory()->create()->id]);
        $ligne = $this->ligne(Intervention::factory()->create(), $materiel, 1);

        $this->migrerVersVehicule($materiel, $article, null)->assertStatus(422)->assertJsonValidationErrors('vehicule_id');

        $this->assertModelExists($ligne);
    }

    public function testSupprimerLesLignesDUnMateriel(): void
    {
        $materiel = $this->materiel();
        $autre = $this->materiel();
        // L'historique est imputé : la suppression doit passer quand même.
        $intervention = Intervention::factory()->create(['statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE]);
        $this->ligne($intervention, $materiel, 2);
        $this->ligne(Intervention::factory()->create(), $materiel, 4);
        $conservee = $this->ligne($intervention, $autre, 1);

        $this->json('DELETE', "/api/v2/materiels/{$materiel->id}/lignes", [], ['Sis-Key' => 1])->assertNoContent();

        $this->assertDatabaseMissing('intervention_materiel', ['materiel_id' => $materiel->id]);
        $this->assertModelExists($conservee);
        $this->assertModelExists($intervention);
        $this->assertModelExists($materiel);
        $this->json('DELETE', '/api/v2/materiels/999999/lignes', [], ['Sis-Key' => 1])->assertNotFound();
    }

    public function testListeDeMigration(): void
    {
        $utilise = $this->materiel();
        $ancienne = Intervention::factory()->create(['date_debut' => '2025-03-01', 'objet' => 'Inondation', 'statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE]);
        $recente = Intervention::factory()->create(['date_debut' => '2026-05-02', 'objet' => 'Incendie', 'statut' => InterventionBusiness::INTERVENTION_STATUT_SAISI]);
        $this->ligne($ancienne, $utilise, 2);
        $this->ligne($recente, $utilise, 3.5);
        $inutilise = $this->materiel(['type_unite_id' => ImputationBusiness::UNITE_HEURE]);
        $categorie = MaterielCategorie::factory()->create();
        $type = MaterielType::factory()->create(['materiel_categorie_id' => $categorie->id]);
        $vehicule = MaterielType::factory()->create(['type' => MaterielTypeBusiness::TYPE_VEHICULE]);
        $hangar = MaterielType::factory()->create(['type' => MaterielTypeBusiness::TYPE_HANGAR]);
        $typeInutilise = MaterielType::factory()->create();
        InterventionMateriel::factory()->pourType($type)->create(['intervention_id' => $ancienne->id, 'quantite' => 4]);
        InterventionMateriel::factory()->pourType($type)->create(['intervention_id' => $recente->id, 'quantite' => 2.5, 'heures_utilisation' => 1.5]);

        $data = $this->json('GET', '/api/v2/materiels/migration', [], ['Sis-Key' => 1])->assertStatus(200)->json('data');

        $materiels = collect($data['materiels'])->keyBy('id');
        $this->assertEquals([
            'id' => $utilise->id,
            'designation' => 'Ancien matériel',
            'type_unite_id' => null,
            'unite' => 'pièce',
            'statut' => 1,
            'nb_lignes' => 2,
            'quantite' => 5.5,
            'interventions' => [
                ['id' => $recente->id, 'date_debut' => '2026-05-02', 'objet' => 'Incendie', 'statut' => 1, 'quantite' => 3.5],
                ['id' => $ancienne->id, 'date_debut' => '2025-03-01', 'objet' => 'Inondation', 'statut' => 3, 'quantite' => 2],
            ],
        ], $materiels[$utilise->id]);
        $this->assertSame('heure', $materiels[$inutilise->id]['unite']);
        $this->assertSame(0, $materiels[$inutilise->id]['nb_lignes']);
        $this->assertSame([], $materiels[$inutilise->id]['interventions']);

        $types = collect($data['types'])->keyBy('id');
        $this->assertEquals([
            'id' => $type->id,
            'designation' => $type->designation,
            'categorie' => $categorie->designation,
            'materiel_categorie_id' => $categorie->id,
            'a_heures_utilisation' => false,
            'disponible_intervention' => false,
            'nb_lignes' => 2,
            'quantite' => 6.5,
            'heures_utilisation' => 1.5,
        ], $types[$type->id]);
        $this->assertSame(0, $types[$typeInutilise->id]['quantite']);
        $this->assertSame(0, $types[$typeInutilise->id]['heures_utilisation']);
        $this->assertFalse($types->has($vehicule->id));
        $this->assertFalse($types->has($hangar->id));
    }
}
