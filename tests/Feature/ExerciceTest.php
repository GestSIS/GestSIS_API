<?php

namespace Tests\Feature;

use App\Models\Exercice;
use App\Models\ExerciceCategorie;
use App\Models\Sapeur;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ExerciceTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Test index exercices with filter
     */
    public function testIndexExercicesWithFilter()
    {
        $exercice1 = Exercice::factory()->create(['exercice_comptable_id' => 2]);
        $exercice2 = Exercice::factory()->create(['exercice_comptable_id' => 2]);
        Exercice::factory()->create(['exercice_comptable_id' => 3]); // Should not appear

        $response = $this->json('GET', "/api/v2/exercices?exercice_comptable_id=2");

        $response
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'designation',
                        'localite_id',
                        'date',
                        'lieu',
                        'heure',
                        'duree',
                        'exercice_comptable_id'
                    ]
                ]
            ]);
    }

    /**
     * Test show exercice successfully
     */
    public function testShowExerciceSuccessfully()
    {
        $exercice = Exercice::factory()->create([
            'designation' => 'Exercice Test',
            'lieu' => 'Caserne'
        ]);

        $response = $this->json('GET', "/api/v2/exercices/{$exercice->id}");

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id' => $exercice->id,
                    'designation' => 'Exercice Test',
                    'lieu' => 'Caserne'
                ]
            ])
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'designation',
                    'localite_id',
                    'date',
                    'lieu',
                    'heure',
                    'duree'
                ]
            ]);
    }

    /**
     * Test show exercice returns 404 when not found
     */
    public function testShowExerciceReturnsNullWhenNotFound()
    {
        $response = $this->json('GET', "/api/v2/exercices/99999");

        $response->assertStatus(404);
    }

    /**
     * Test create exercice successfully
     */
    public function testCreateExerciceSuccessfully()
    {
        $exerciceData = Exercice::factory()->make([
            'designation' => 'Nouvel Exercice',
            'lieu' => 'Centre de formation'
        ])->toArray();

        $response = $this->json('POST', '/api/v2/exercices', $exerciceData);

        $response
            ->assertStatus(201)
            ->assertJson([
                'data' => true
            ]);

        $this->assertDatabaseHas('exercices', [
            'designation' => 'Nouvel Exercice',
            'lieu' => 'Centre de formation'
        ]);
    }

    public function testImportExercicesCreatesAllInOneRequest()
    {
        $source = Exercice::factory()->make();
        $exercices = [
            Exercice::factory()->make(['designation' => 'Import A'])->toArray(),
            Exercice::factory()->make(['designation' => 'Import B', 'lieu' => null])->toArray(),
        ];

        $response = $this->json('POST', '/api/v2/exercices/import', [
            'exercice_comptable_id' => $source->exercice_comptable_id,
            'exercices' => $exercices,
        ]);

        $response->assertStatus(201)->assertJsonCount(2, 'data');
        foreach (['Import A', 'Import B'] as $designation) {
            $this->assertDatabaseHas('exercices', [
                'designation' => $designation,
                'exercice_comptable_id' => $source->exercice_comptable_id,
            ]);
        }
    }

    public function testImportExercicesCreatesNothingWhenOneIsInvalid()
    {
        $source = Exercice::factory()->make();
        $exercices = [
            Exercice::factory()->make(['designation' => 'Import valide'])->toArray(),
            Exercice::factory()->make(['designation' => 'Import invalide', 'heure' => 'pas une heure'])->toArray(),
        ];

        $response = $this->json('POST', '/api/v2/exercices/import', [
            'exercice_comptable_id' => $source->exercice_comptable_id,
            'exercices' => $exercices,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['exercices.1.heure']);
        $this->assertDatabaseMissing('exercices', ['designation' => 'Import valide']);
    }

    /**
     * Test update exercice successfully
     */
    public function testUpdateExerciceSuccessfully()
    {
        $exercice = Exercice::factory()->create(['designation' => 'Ancien nom']);

        $updatedData = Exercice::factory()->make([
            'designation' => 'Nouveau nom',
            'lieu' => 'Nouveau lieu'
        ])->toArray();

        $response = $this->json('PUT', "/api/v2/exercices/{$exercice->id}", $updatedData);

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => true
            ]);

        $this->assertDatabaseHas('exercices', [
            'id' => $exercice->id,
            'designation' => 'Nouveau nom',
            'lieu' => 'Nouveau lieu'
        ]);
    }

    /**
     * Le statut ne change que par les routes valider, devalider, annuler et reactiver
     */
    public function testUpdateExerciceIgnoresStatut()
    {
        $exercice = Exercice::factory()->create(['statut' => 4]); // Imputé

        $this->json('PUT', "/api/v2/exercices/{$exercice->id}", ['designation' => 'Nouveau nom', 'statut' => 3])
            ->assertStatus(200)
            ->assertJsonPath('data.statut', 4);

        $this->assertDatabaseHas('exercices', ['id' => $exercice->id, 'designation' => 'Nouveau nom', 'statut' => 4]);
    }

    /**
     * Test update exercice returns 404 when not found
     */
    public function testUpdateExerciceReturnsErrorWhenNotFound()
    {
        $updatedData = Exercice::factory()->make()->toArray();

        $response = $this->json('PUT', '/api/v2/exercices/99999', $updatedData);

        $response->assertStatus(404);
    }

    /**
     * Test validate exercice without sapeurs
     */
    public function testValidateExerciceWithoutSapeurs()
    {
        $exercice = Exercice::factory()->create();

        $response = $this->json('POST', "/api/v2/exercices/{$exercice->id}/valider");

        $response
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    /**
     * Test validate exercice successfully with sapeurs
     */
    public function testValidateExerciceSuccessfullyWithSapeurs()
    {
        $exercice = Exercice::factory()->create();
        $sapeur = Sapeur::factory()->create();

        $sapeurs = [
            [
                'sapeur_id' => $sapeur->id,
                'convoque' => 1,
                'present' => 1,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => null,
                'excuse_statut' => 1,
            ],
        ];
        $this->json('POST', "/api/v2/exercices/{$exercice->id}/sapeurs", ['sapeurs' => $sapeurs]);

        $response = $this->json('POST', "/api/v2/exercices/{$exercice->id}/valider");

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => true
            ]);
    }

    /**
     * Test dévalider (retour à Saisi) un exercice validé
     */
    public function testDevaliderExerciceSuccessfully()
    {
        $exercice = Exercice::factory()->create(['statut' => 3]); // Validé

        $response = $this->json('POST', "/api/v2/exercices/{$exercice->id}/devalider");

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => true
            ]);

        $this->assertEquals(2, $exercice->fresh()->statut);
    }

    /**
     * Test dévalider un exercice qui n'est pas encore validé échoue
     */
    public function testDevaliderExerciceFailsWhenNotValide()
    {
        $exercice = Exercice::factory()->create(['statut' => 2]); // Saisi, pas encore validé

        $response = $this->json('POST', "/api/v2/exercices/{$exercice->id}/devalider");

        $response
            ->assertStatus(422)
            ->assertJsonStructure(['message']);

        $this->assertEquals(2, $exercice->fresh()->statut);
    }

    /**

     * Test delete exercice successfully
     */
    public function testDeleteExerciceSuccessfully()
    {
        $exercice = Exercice::factory()->create();

        $response = $this->json('DELETE', "/api/v2/exercices/{$exercice->id}");

        $response->assertStatus(204);

        $this->assertDatabaseMissing('exercices', [
            'id' => $exercice->id
        ]);
    }

    /**
     * Test delete exercice returns 404 when not found
     */
    public function testDeleteExerciceReturns404WhenNotFound()
    {
        $response = $this->json('DELETE', "/api/v2/exercices/99999");

        // Returns 404 (probably from route model binding or middleware)
        $response->assertStatus(404);
    }

    /**
     * Test que la relation categorie() résout bien exercice_categorie_id (et pas le nom de méthode
     * "categorie_id" que belongsTo() devinerait par défaut).
     */
    public function testCategorieRelationResolvesCorrectForeignKey()
    {
        $categorie = ExerciceCategorie::create([
            'designation' => 'Catégorie test',
            'amendable' => false,
            'duree_base' => 60,
            'statut' => 1,
            'tri' => 1,
        ]);
        $exercice = Exercice::factory()->create(['exercice_categorie_id' => $categorie->id]);

        $this->assertSame($categorie->id, $exercice->categorie->id);
        $this->assertSame('Catégorie test', $exercice->categorie->designation);
    }
}
