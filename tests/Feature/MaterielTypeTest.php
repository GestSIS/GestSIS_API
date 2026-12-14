<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\Article;
use App\Models\BatterieType;
use App\Models\Controle;
use App\Models\ControleMaterielType;
use App\Models\ControleTache;
use App\Models\ControleTacheMaterielType;
use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\MaterielCategorie;
use App\Models\MaterielType;
use App\Models\Sapeur;
use App\Models\TuyauDiametre;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MaterielTypeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array<string, mixed>
     */
    private function basePayload(int $type, array $extra = []): array
    {
        $categorie = MaterielCategorie::factory()->create();

        return array_merge([
            'designation' => 'Test type',
            'materiel_categorie_id' => $categorie->id,
            'type' => $type,
            'est_numerote' => false,
            'est_attribuable' => false,
            'est_taillee' => false,
            'a_batterie' => false,
        ], $extra);
    }

    public function testStorePipeTypeCreatesTuyauRow(): void
    {
        $diametre = TuyauDiametre::firstOrCreate(['diametre' => 55]);

        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_TUYAU, [
            'tuyau' => ['tuyau_diametre_id' => $diametre->id, 'longeur' => 20, 'separement' => true],
        ]);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $id = $response->json('data.id');
        $this->assertDatabaseHas('materiel_type_tuyaux', [
            'id' => $id,
            'tuyau_diametre_id' => $diametre->id,
            'longeur' => 20,
        ]);
    }

    public function testStoreABatterieTrueCreatesBatterieRowRegardlessOfType(): void
    {
        $batterieType = BatterieType::firstOrCreate(['nom' => 'AA']);

        // type envoyé en string "0" : sans cast, la comparaison stricte === TYPE_VEHICULE
        // (pour est_emplacement) échouerait déjà ; ici on garde la même couverture du cast
        // tout en vérifiant que la création de la ligne batterie dépend de a_batterie, pas de type.
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE, [
            'type' => (string) MaterielTypeBusiness::TYPE_NONE,
            'a_batterie' => true,
            'batterie' => ['nombre' => 3, 'batterie_type_id' => $batterieType->id],
        ]);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $id = $response->json('data.id');
        $this->assertDatabaseHas('materiel_type_batteries', [
            'id' => $id,
            'nombre' => 3,
            'batterie_type_id' => $batterieType->id,
        ]);
    }

    public function testVehiculeTypeCanAlsoHaveABatterie(): void
    {
        $batterieType = BatterieType::firstOrCreate(['nom' => 'Demarrage']);

        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_VEHICULE, [
            'a_batterie' => true,
            'batterie' => ['nombre' => 1, 'batterie_type_id' => $batterieType->id],
        ]);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $id = $response->json('data.id');
        $this->assertDatabaseHas('materiel_types', [
            'id' => $id,
            'est_emplacement' => true,
            'a_batterie' => true,
        ]);
        $this->assertDatabaseHas('materiel_type_batteries', [
            'id' => $id,
            'nombre' => 1,
            'batterie_type_id' => $batterieType->id,
        ]);
    }

    public function testUpdateBatterieTypeTwiceDoesNotDuplicateRow(): void
    {
        $batterieType = BatterieType::firstOrCreate(['nom' => 'AAA']);
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
        ]);

        $payload = [
            'designation' => 'Lampe',
            'materiel_categorie_id' => $type->materiel_categorie_id,
            'type' => MaterielTypeBusiness::TYPE_NONE,
            'est_numerote' => false,
            'est_attribuable' => false,
            'est_taillee' => false,
            'a_batterie' => true,
            'batterie' => ['nombre' => 2, 'batterie_type_id' => $batterieType->id],
        ];

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1])->assertStatus(200);
        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", array_merge($payload, [
            'batterie' => ['nombre' => 5, 'batterie_type_id' => $batterieType->id],
        ]), ['Sis-Key' => 1])->assertStatus(200);

        // updateOrCreate : une seule ligne, mise à jour (pas de doublon comme avec insert())
        $this->assertSame(1, MaterielType::find($type->id)->batterie()->count());
        $this->assertDatabaseHas('materiel_type_batteries', ['id' => $type->id, 'nombre' => 5]);
    }

    public function testDisablingABatterieDeletesBatterieRow(): void
    {
        $batterieType = BatterieType::firstOrCreate(['nom' => 'CR2032']);
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
        ]);

        $payload = [
            'designation' => $type->designation,
            'materiel_categorie_id' => $type->materiel_categorie_id,
            'type' => MaterielTypeBusiness::TYPE_NONE,
            'est_numerote' => false,
            'est_attribuable' => false,
            'est_taillee' => false,
            'a_batterie' => true,
            'batterie' => ['nombre' => 1, 'batterie_type_id' => $batterieType->id],
        ];
        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1])->assertStatus(200);
        $this->assertDatabaseHas('materiel_type_batteries', ['id' => $type->id]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", array_merge($payload, [
            'a_batterie' => false,
        ]), ['Sis-Key' => 1])->assertStatus(200);

        $this->assertDatabaseMissing('materiel_type_batteries', ['id' => $type->id]);
    }

    public function testStoreVehiculeTypePersistsTypeAndEstEmplacementImmediately(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_VEHICULE);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $id = $response->json('data.id');
        // Régression du bug $fillable : sans 'type' dans le fillable, cette colonne
        // restait à 0 après la création (seul editProduct() fonctionnait).
        $this->assertDatabaseHas('materiel_types', [
            'id' => $id,
            'type' => MaterielTypeBusiness::TYPE_VEHICULE,
            'est_emplacement' => true,
        ]);
    }

    public function testStoreVehiculeTypeForcesEstAttribuableEtEstTailleeToFalse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_VEHICULE, [
            'est_attribuable' => true,
            'est_taillee' => true,
        ]);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('materiel_types', [
            'id' => $response->json('data.id'),
            'est_attribuable' => false,
            'est_taillee' => false,
        ]);
    }

    public function testUpdateVehiculeTypeForcesEstAttribuableEtEstTailleeToFalse(): void
    {
        $categorie = MaterielCategorie::factory()->create();
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => $categorie->id,
            'type' => MaterielTypeBusiness::TYPE_NONE,
            'est_emplacement' => false,
        ]);

        $payload = [
            'designation' => $type->designation,
            'materiel_categorie_id' => $categorie->id,
            'type' => MaterielTypeBusiness::TYPE_VEHICULE,
            'est_numerote' => false,
            'est_attribuable' => true,
            'est_taillee' => true,
            'a_batterie' => false,
        ];

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('materiel_types', [
            'id' => $type->id,
            'est_attribuable' => false,
            'est_taillee' => false,
        ]);
    }

    public function testUpdateTypeInexistantRenvoieUne404(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $idInexistant = (MaterielType::max('id') ?? 0) + 1000;

        $response = $this->json('PUT', "/api/v2/materiel-types/{$idInexistant}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(404);
    }

    public function testStoreVehiculeTypeForcesEstNumeroteToTrue(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_VEHICULE, ['est_numerote' => false]);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('materiel_types', ['id' => $response->json('data.id'), 'est_numerote' => true]);
    }

    public function testUpdateVehiculeTypeForcesEstNumeroteToTrue(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_VEHICULE, ['est_numerote' => false]);
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => $payload['materiel_categorie_id'],
            'type' => MaterielTypeBusiness::TYPE_VEHICULE,
            'est_emplacement' => true,
            'est_numerote' => true,
        ]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_numerote' => true]);
    }

    public function testRetirerLaNumerotationDunTypeControleEstRefuse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE, ['est_numerote' => false]);
        $type = MaterielType::factory()->numerote()->create(['materiel_categorie_id' => $payload['materiel_categorie_id']]);
        $controle = Controle::create(['nom' => 'Contrôle test', 'recurrence_type' => 'NON_PERIODIQUE']);
        ControleMaterielType::create(['controle_id' => $controle->id, 'materiel_type_id' => $type->id]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Contrôle test', $response->json('message'));
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_numerote' => true]);
    }

    public function testRetirerLaNumerotationDunTypeDeComposantEstRefuse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE, ['est_numerote' => false]);
        $type = MaterielType::factory()->numerote()->create(['materiel_categorie_id' => $payload['materiel_categorie_id']]);
        $controle = Controle::create(['nom' => 'Contrôle APR', 'recurrence_type' => 'NON_PERIODIQUE']);
        $tache = ControleTache::create(['controle_id' => $controle->id, 'order' => 1, 'nom' => 'Pulmo', 'type' => 'COMPOSANT']);
        ControleTacheMaterielType::create(['controle_tache_id' => $tache->id, 'materiel_type_id' => $type->id]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Contrôle APR', $response->json('message'));
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_numerote' => true]);
    }

    public function testRetirerLaNumerotationDunTypeNonControleEstAccepte(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE, ['est_numerote' => false]);
        $type = MaterielType::factory()->numerote()->create(['materiel_categorie_id' => $payload['materiel_categorie_id']]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_numerote' => false]);
    }

    public function testStoreStandardTypeEstEmplacementIsFalse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);

        $response = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('materiel_types', [
            'id' => $response->json('data.id'),
            'est_emplacement' => false,
        ]);
    }

    public function testCannotRemoveVehiculeTypeWhenInterventionLinked(): void
    {
        $categorie = MaterielCategorie::factory()->create();
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => $categorie->id,
            'type' => MaterielTypeBusiness::TYPE_VEHICULE,
            'est_emplacement' => true,
        ]);
        $article = Article::factory()->create(['materiel_type_id' => $type->id]);
        $intervention = Intervention::factory()->create();
        InterventionVehicule::create([
            'intervention_id' => $intervention->id,
            'vehicule_id' => $article->id,
        ]);

        $payload = [
            'designation' => $type->designation,
            'materiel_categorie_id' => $categorie->id,
            'type' => MaterielTypeBusiness::TYPE_NONE,
            'est_numerote' => false,
            'est_attribuable' => false,
            'est_taillee' => false,
            'a_batterie' => false,
        ];

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        // Doit être une erreur métier propre (jointure sur le bon nom de table),
        // pas une erreur SQL sur "intervention_vehicules" (qui n'existe pas).
        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'type' => MaterielTypeBusiness::TYPE_VEHICULE]);
    }

    public function testRoutesLavagesSupprimees(): void
    {
        $this->json('GET', '/api/v2/lavages', [], ['Sis-Key' => 1])->assertStatus(404);
        $this->json('POST', '/api/v2/lavages', [], ['Sis-Key' => 1])->assertStatus(404);
        $this->json('DELETE', '/api/v2/lavages', [], ['Sis-Key' => 1])->assertStatus(404);
    }


    /**
     * Basculer un type vers ou depuis le type véhicule change la nature de ses
     * articles (emplacement lié ou non) : refusé tant que des articles existent.
     */
    public function testPasserUnTypeEnVehiculeAvecDesArticlesEstRefuse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $type = MaterielType::factory()->create(['materiel_categorie_id' => $payload['materiel_categorie_id'], 'type' => MaterielTypeBusiness::TYPE_NONE]);
        Article::factory()->create(['materiel_type_id' => $type->id]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", [...$payload, 'type' => MaterielTypeBusiness::TYPE_VEHICULE], ['Sis-Key' => 1]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'type' => MaterielTypeBusiness::TYPE_NONE, 'est_emplacement' => false]);
    }

    public function testRetirerLeTypeVehiculeAvecDesArticlesEstRefuse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => $payload['materiel_categorie_id'],
            'type' => MaterielTypeBusiness::TYPE_VEHICULE,
            'est_emplacement' => true,
        ]);
        Article::factory()->create(['materiel_type_id' => $type->id]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $payload, ['Sis-Key' => 1]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'type' => MaterielTypeBusiness::TYPE_VEHICULE, 'est_emplacement' => true]);
    }

    public function testChangerLeTypeVehiculeSansArticleEstAccepte(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $type = MaterielType::factory()->create(['materiel_categorie_id' => $payload['materiel_categorie_id'], 'type' => MaterielTypeBusiness::TYPE_NONE]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", [...$payload, 'type' => MaterielTypeBusiness::TYPE_VEHICULE], ['Sis-Key' => 1])
            ->assertStatus(200);

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'type' => MaterielTypeBusiness::TYPE_VEHICULE, 'est_emplacement' => true]);
    }

    public function testRetirerEstAttribuableAvecDesArticlesAttribuesEstRefuse(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $type = MaterielType::factory()->create(['materiel_categorie_id' => $payload['materiel_categorie_id'], 'est_attribuable' => true]);
        Article::factory()->create(['materiel_type_id' => $type->id, 'sapeur_id' => Sapeur::factory()->create()->id, 'emplacement_id' => null]);

        $response = $this->json('PUT', "/api/v2/materiel-types/{$type->id}", [...$payload, 'est_attribuable' => false], ['Sis-Key' => 1]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_attribuable' => true]);
    }

    public function testRetirerEstAttribuableSansArticleAttribueEstAccepte(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE);
        $type = MaterielType::factory()->create(['materiel_categorie_id' => $payload['materiel_categorie_id'], 'est_attribuable' => true]);
        Article::factory()->create(['materiel_type_id' => $type->id, 'sapeur_id' => null]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", [...$payload, 'est_attribuable' => false], ['Sis-Key' => 1])
            ->assertStatus(200);

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'est_attribuable' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPourType(MaterielType $type, bool $statut): array
    {
        return [
            'designation' => $type->designation,
            'materiel_categorie_id' => $type->materiel_categorie_id,
            'type' => $type->type,
            'est_numerote' => (bool) $type->est_numerote,
            'est_attribuable' => (bool) $type->est_attribuable,
            'est_taillee' => (bool) $type->est_taillee,
            'a_batterie' => (bool) $type->a_batterie,
            'statut' => $statut,
        ];
    }

    public function testDesactiverTypeSansArticleEstAccepte(): void
    {
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
            'est_emplacement' => false,
            'type' => MaterielTypeBusiness::TYPE_NONE,
        ]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $this->payloadPourType($type, false), ['Sis-Key' => 1])
            ->assertStatus(200);

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'statut' => false]);
    }

    public function testDesactiverTypeAvecArticleNonSupprimeEstRefuse(): void
    {
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
            'est_emplacement' => false,
            'type' => MaterielTypeBusiness::TYPE_NONE,
        ]);
        Article::factory()->create(['materiel_type_id' => $type->id]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $this->payloadPourType($type, false), ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Impossible de désactiver un type qui a encore du matériel']);

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'statut' => true]);
    }

    public function testDesactiverTypeNAyantQueDesArticlesSupprimesEstAccepte(): void
    {
        $type = MaterielType::factory()->create([
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
            'est_emplacement' => false,
            'type' => MaterielTypeBusiness::TYPE_NONE,
        ]);
        Article::factory()->supprime()->create(['materiel_type_id' => $type->id]);

        $this->json('PUT', "/api/v2/materiel-types/{$type->id}", $this->payloadPourType($type, false), ['Sis-Key' => 1])
            ->assertStatus(200);

        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'statut' => false]);
    }

    public function testCreerArticleDUnTypeInactifEstRefuse(): void
    {
        $type = MaterielType::factory()->create(['statut' => false, 'designation' => 'Ancien type']);

        $this->json('POST', '/api/v2/articles', ['articles' => [[
            'materiel_type_id' => $type->id,
            'quantite' => 1,
        ]]], ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => "Le type 'Ancien type' est inactif"]);

        $this->assertDatabaseMissing('articles', ['materiel_type_id' => $type->id]);
    }

    public function testStoreEnregistreDisponibiliteEtUnite(): void
    {
        $payload = $this->basePayload(MaterielTypeBusiness::TYPE_NONE, [
            'disponible_intervention' => true,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
        ]);

        $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.disponible_intervention', true)
            ->assertJsonPath('data.type_unite_id', ImputationBusiness::UNITE_HEURE);
    }

    public function testStoreSansLesNouveauxChampsVautIndisponibleEtPiece(): void
    {
        $this->json('POST', '/api/v2/materiel-types', $this->basePayload(MaterielTypeBusiness::TYPE_NONE), ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.disponible_intervention', false)
            ->assertJsonPath('data.type_unite_id', ImputationBusiness::UNITE_PIECE);
    }

    public function testVehiculeEtHangarNeSontJamaisDisponiblesEnIntervention(): void
    {
        foreach ([MaterielTypeBusiness::TYPE_VEHICULE, MaterielTypeBusiness::TYPE_HANGAR] as $type) {
            $payload = $this->basePayload($type, ['disponible_intervention' => true]);

            $id = $this->json('POST', '/api/v2/materiel-types', $payload, ['Sis-Key' => 1])
                ->assertStatus(201)
                ->assertJsonPath('data.disponible_intervention', false)
                ->json('data.id');

            $this->json('PUT', "/api/v2/materiel-types/$id", $payload, ['Sis-Key' => 1])
                ->assertStatus(200)
                ->assertJsonPath('data.disponible_intervention', false);
        }
    }

    public function testUpdateSansLesNouveauxChampsLesConserve(): void
    {
        $type = MaterielType::factory()->create([
            'disponible_intervention' => true,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
        ]);

        $this->json('PUT', "/api/v2/materiel-types/$type->id", $this->basePayload(MaterielTypeBusiness::TYPE_NONE), ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertJsonPath('data.disponible_intervention', true)
            ->assertJsonPath('data.type_unite_id', ImputationBusiness::UNITE_HEURE);
    }

    public function testChangerLUniteDUnTypeUtiliseEnInterventionEstRefuse(): void
    {
        $type = MaterielType::factory()->create(['type_unite_id' => ImputationBusiness::UNITE_PIECE]);
        InterventionMateriel::factory()->pourType($type)->create(['intervention_id' => Intervention::factory()->create()->id]);

        $this->json('PUT', "/api/v2/materiel-types/$type->id", $this->basePayload(MaterielTypeBusiness::TYPE_NONE, [
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
        ]), ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonPath('message', "Impossible de changer l'unité : ce type est déjà utilisé en intervention");
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id, 'type_unite_id' => ImputationBusiness::UNITE_PIECE]);

        $this->json('PUT', "/api/v2/materiel-types/$type->id", $this->basePayload(MaterielTypeBusiness::TYPE_NONE, [
            'type_unite_id' => ImputationBusiness::UNITE_PIECE,
        ]), ['Sis-Key' => 1])->assertStatus(200);
    }

    public function testSupprimerUnTypeUtiliseEnInterventionEstRefuse(): void
    {
        $type = MaterielType::factory()->create();
        InterventionMateriel::factory()->pourType($type)->create(['intervention_id' => Intervention::factory()->create()->id]);

        $this->json('DELETE', "/api/v2/materiel-types/$type->id", [], ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Impossible de supprimer ce type : il est utilisé dans une intervention');
        $this->assertDatabaseHas('materiel_types', ['id' => $type->id]);
    }
}
