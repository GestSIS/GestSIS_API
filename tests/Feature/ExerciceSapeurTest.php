<?php

namespace Tests\Feature;

use App\Models\Exercice;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ExerciceSapeurTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Test index exercices
     *
     * @return void
     * @throws Exception
     */
    public function testExerciceIndexSapeurOk()
    {
        $response = $this->json('GET', "/api/v2/exercices/1/sapeurs");

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'sapeur_id',
                        'exercice_id'
                    ]
                ]
            ]);
    }

    /**
     * Test add grade
     *
     * @return void
     * @throws Exception
     */
    public function testAddExerciceSapeurs()
    {
        $exercice = Exercice::factory()->create();

        $sapeurs = [
            'sapeurs' => [
                [
                    'sapeur_id' => 1,
                    'convoque' => 1,
                    'present' => 1,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => null,
                    'excuse_statut' => 0,
                ],
                [
                    'sapeur_id' => 2,
                    'convoque' => 1,
                    'present' => 0,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => 4,
                    'excuse_statut' => -2,
                ],
                [
                    'sapeur_id' => 3,
                    'convoque' => 1,
                    'present' => 0,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => null,
                    'excuse_statut' => -1,
                ],
            ]
        ];

        $response = $this->json('POST', '/api/v2/exercices/' . $exercice->id . '/sapeurs', $sapeurs);

        $response
            ->assertStatus(201)
            ->assertJson([
                'data' => true
            ]);
    }

    /**
     * Test edit grade
     *
     * @return void
     * @throws Exception
     */
    public function testEditExerciceSapeurs()
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurs = [
            [
                'sapeur_id' => 1,
                'convoque' => 1,
                'present' => 1,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => null,
                'excuse_statut' => 0,
            ],
            [
                'sapeur_id' => 2,
                'convoque' => 1,
                'present' => 0,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => 4,
                'excuse_statut' => -2,
            ],
            [
                'sapeur_id' => 3,
                'convoque' => 1,
                'present' => 0,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => null,
                'excuse_statut' => 0,
            ]
        ];

        $addResponse = $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs]);
        $sapeurs = $addResponse->json('data.sapeurs');

        $sapeurs[1]['present'] = 0;
        $sapeurs[1]['excuse_type_id'] = 1;

        $response = $this->json('POST', '/api/v2/exercices/presence/' . $sapeurs[1]['id'], ["sapeurs" => $sapeurs[1]]);

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => true
            ]);
    }

    /**
     * Modifier une présence ne doit pas effacer le lieu ni les communications de l'exercice
     *
     * @return void
     * @throws Exception
     */
    public function testUpdatePresenceConserveLieuEtCommunications()
    {
        $exercice = Exercice::factory()->create([
            'lieu' => 'Caserne principale',
            'communications' => 'Tenue de feu',
        ]);

        $addResponse = $this->json('POST', '/api/v2/exercices/' . $exercice->id . '/sapeurs', ['sapeurs' => [[
            'sapeur_id' => 1,
            'convoque' => 1,
            'present' => 0,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
            'excuse_statut' => 0,
        ]]]);
        $presence = $addResponse->json('data.sapeurs.0');

        $this->json('POST', '/api/v2/exercices/presence/' . $presence['id'], [
            'convoque' => 1,
            'present' => 1,
            'absent' => 0,
            'remplace' => 0,
        ])->assertStatus(200);

        $exercice->refresh();
        $this->assertSame('Caserne principale', $exercice->lieu);
        $this->assertSame('Tenue de feu', $exercice->communications);
    }

    /**
     * Test remove grade
     *
     * @return void
     * @throws Exception
     */
    public function testRemoveExerciceSapeurs()
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurs = [
            [
                'sapeur_id' => 1,
                'convoque' => 1,
                'present' => 1,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => null,
                'excuse_statut' => 0,
            ],
            [
                'sapeur_id' => 2,
                'convoque' => 1,
                'present' => 0,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => 4,
                'excuse_statut' => -2,
            ],
            [
                'sapeur_id' => 3,
                'convoque' => 1,
                'present' => 0,
                'absent' => 0,
                'remplace' => 0,
                'amende' => 0,
                'excuse_type_id' => null,
                'excuse_statut' => 0,
            ]
        ];

        $addResponse = $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs]);
        $sapeurs = $addResponse->json('data.sapeurs');

        $ids = array_map(function ($sap) {
            return $sap['id'];
        }, $sapeurs);

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs/', ["sapeurs" => $ids]);
        $response->assertStatus(200)->assertJsonStructure(['data']);
    }

    /**
     * Un exercice validé (statut 3) mais pas encore imputé (statut 4) doit
     * rester modifiable : seule l'imputation bloque la suppression de
     * sapeurs (régression : le seuil utilisait EXERCICE_STATUT_SAISI au lieu
     * de EXERCICE_STATUT_VALIDE).
     *
     * @return void
     * @throws Exception
     */
    public function testRemoveExerciceSapeursAllowedWhenExerciceValide()
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurs = [[
            'sapeur_id' => 1,
            'convoque' => 1,
            'present' => 1,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
            'excuse_statut' => 0,
        ]];

        $addResponse = $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs]);
        $ids = array_map(fn($sap) => $sap['id'], $addResponse->json('data.sapeurs'));

        Exercice::find($exerciceId)->update(['statut' => 3]); // Validé

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs/', ['sapeurs' => $ids]);

        $response->assertStatus(200)->assertJsonPath('data', 3);
    }

    /**
     * Un exercice imputé (statut 4) ne doit en revanche plus être modifiable.
     *
     * @return void
     * @throws Exception
     */
    public function testRemoveExerciceSapeursBlockedWhenExerciceImpute()
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurs = [[
            'sapeur_id' => 1,
            'convoque' => 1,
            'present' => 1,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
            'excuse_statut' => 0,
        ]];

        $addResponse = $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs]);
        $ids = array_map(fn($sap) => $sap['id'], $addResponse->json('data.sapeurs'));

        Exercice::find($exerciceId)->update(['statut' => 4]); // Imputé

        $response = $this->json('DELETE', '/api/v2/exercices/' . $exerciceId . '/sapeurs/', ['sapeurs' => $ids]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Impossible de modifier un exercice déjà imputé');
    }

    /**
     * ConvocationsController::supprimerConvocations (suppression en masse
     * des convocations d'un sapeur, ex. lors de sa désactivation) doit
     * suivre la même règle : autorisé jusqu'à Validé(3), bloqué à
     * Imputé(4) — même régression que testRemoveExerciceSapeursAllowedWhenExerciceValide.
     *
     * @return void
     * @throws Exception
     */
    public function testSupprimerConvocationsAllowedWhenExerciceValide()
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurId = 1;
        $sapeurs = [[
            'sapeur_id' => $sapeurId,
            'convoque' => 1,
            'present' => 1,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
            'excuse_statut' => 0,
        ]];
        $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs]);

        Exercice::find($exerciceId)->update(['statut' => 3]); // Validé

        $response = $this->json(
            'POST',
            '/api/v2/sapeurs/' . $sapeurId . '/supprimer-convocations',
            ['convocations' => [$exerciceId]],
        );

        $response->assertStatus(200)->assertJsonMissingPath('error');
        $this->assertDatabaseMissing('exercice_sapeur', [
            'exercice_id' => $exerciceId,
            'sapeur_id' => $sapeurId,
        ]);
    }

    /**
     * Ajoute les sapeurs donnés à un nouvel exercice, sans convocation ni saisie.
     *
     * @param array<int, int> $sapeurIds
     * @return int id de l'exercice
     */
    private function creerExerciceAvecSapeurs(array $sapeurIds): int
    {
        $exerciceData = Exercice::factory()->make()->toArray();
        $exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $sapeurs = array_map(fn($sapeurId) => [
            'sapeur_id' => $sapeurId,
            'convoque' => 0,
            'present' => 0,
            'absent' => 0,
            'remplace' => 0,
            'amende' => 0,
            'excuse_type_id' => null,
        ], $sapeurIds);
        $this->json('POST', '/api/v2/exercices/' . $exerciceId . '/sapeurs', ['sapeurs' => $sapeurs])->assertStatus(201);

        return $exerciceId;
    }

    /**
     * Seuls les sapeurs envoyés changent de convocation, et le statut est recalculé
     * (des convoqué·e·s sans saisie rendent l'exercice incomplet).
     *
     * @return void
     */
    public function testUpdateConvocationsModifieSeulementLesSapeursEnvoyes()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1, 2, 3]);

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', [
            'sapeurs' => [1, 2],
            'convoque' => true,
        ]);

        $response
            ->assertStatus(200)
            ->assertJsonPath('data.statut', 1)
            ->assertJsonCount(3, 'data.sapeurs');

        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 1, 'convoque' => 1]);
        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 2, 'convoque' => 1]);
        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 3, 'convoque' => 0]);
        $this->assertDatabaseHas('exercices', ['id' => $exerciceId, 'statut' => 1]);
    }

    /**
     * Déconvoquer des sapeurs.
     *
     * @return void
     */
    public function testUpdateConvocationsDeconvoque()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1, 2]);
        $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', ['sapeurs' => [1, 2], 'convoque' => true]);

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', [
            'sapeurs' => [1, 2],
            'convoque' => false,
        ]);

        $response->assertStatus(200)->assertJsonPath('data.statut', 2);
        $this->assertDatabaseMissing('exercice_sapeur', ['exercice_id' => $exerciceId, 'convoque' => 1]);
    }

    /**
     * Un sapeur qui ne fait pas partie de l'exercice est refusé, sans modification partielle.
     *
     * @return void
     */
    public function testUpdateConvocationsRefuseSapeurHorsExercice()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1]);

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', [
            'sapeurs' => [1, 2],
            'convoque' => true,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', "Certains sapeurs ne font pas partie de l'exercice.");
        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 1, 'convoque' => 0]);
    }

    /**
     * Exercice validé : refusé sans la permission de validation (absente en environnement de test).
     *
     * @return void
     */
    public function testUpdateConvocationsRefuseExerciceValideSansPermission()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1]);
        Exercice::find($exerciceId)->update(['statut' => 3]); // Validé

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', [
            'sapeurs' => [1],
            'convoque' => true,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Permissions insuffisantes pour modifier les présences.');
        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 1, 'convoque' => 0]);
    }

    /**
     * Exercice imputé : plus modifiable.
     *
     * @return void
     */
    public function testUpdateConvocationsRefuseExerciceImpute()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1]);
        Exercice::find($exerciceId)->update(['statut' => 4]); // Imputé

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', [
            'sapeurs' => [1],
            'convoque' => true,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Impossible de modifier un exercice déjà imputé');
        $this->assertDatabaseHas('exercice_sapeur', ['exercice_id' => $exerciceId, 'sapeur_id' => 1, 'convoque' => 0]);
    }

    /**
     * La liste des sapeurs et la valeur de convocation sont obligatoires.
     *
     * @return void
     */
    public function testUpdateConvocationsValidation()
    {
        $exerciceId = $this->creerExerciceAvecSapeurs([1]);

        $response = $this->json('PUT', '/api/v2/exercices/' . $exerciceId . '/convocations', []);

        $response->assertStatus(422)->assertJsonValidationErrors(['sapeurs', 'convoque']);
    }
}
