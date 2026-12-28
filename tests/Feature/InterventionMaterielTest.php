<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\MaterielType;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class InterventionMaterielTest extends TestCase
{
    use DatabaseTransactions;

    protected $interventionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->interventionId = $this->json('POST', '/api/v2/interventions', Intervention::factory()->make()->toArray())
            ->json('data.id');
    }

    /**
     * Test index interventions
     *
     * @return void
     * @throws Exception
     */
    public function testInterventionIndexMaterielOk()
    {
        $response = $this->json('GET', "/api/v2/interventions/393/materiels");

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'intervention_id',
                        'materiel_type_id',
                        'designation',
                    ]
                ]
            ]);
    }

    /**
     * Test add presence
     *
     * @return void
     * @throws Exception
     */
    public function testAddInterventionMateriels()
    {
        $materiels = InterventionMateriel::factory()->count(1)->make();

        $response = $this->json('POST', '/api/v2/interventions/' . $this->interventionId . '/materiels', ['materiels' => $materiels]);

        $response
            ->assertStatus(201)
            ->assertJson([
                'data' => true
            ]);
    }

    /**
     * Test edit presence
     *
     * @return void
     * @throws Exception
     */
    public function testEditInterventionMateriels()
    {
        $this->interventionId = $this->json('POST', '/api/v2/interventions', Intervention::factory()->make()->toArray())->json('data.id');

        $materiels = InterventionMateriel::factory()->count(1)->make(['intervention_id' => $this->interventionId])->toArray();

        $res = $this->json('POST', '/api/v2/interventions/' . $this->interventionId . '/materiels', ['materiels' => $materiels])->json('data');

        $response = $this->json('PUT', '/api/v2/interventions/' . $this->interventionId . '/materiels', ['materiels' => $res]);

        $response
            ->assertStatus(200)
            ->assertJson([
                'data' => true
            ]);
    }

    /**
     * Test remove presence
     *
     * @return void
     * @throws Exception
     */
    public function testRemoveInterventionMateriels()
    {
        $this->interventionId = $this->json('POST', '/api/v2/interventions', Intervention::factory()->make()->toArray())->json('data.id');

        $materiels = InterventionMateriel::factory()->count(1)->make(['intervention_id' => $this->interventionId])->toArray();

        $ids = array_column(
            $this->json('POST', '/api/v2/interventions/' . $this->interventionId . '/materiels', ['materiels' => $materiels])->json('data'),
            'id'
        );
        $response = $this->json('DELETE', '/api/v2/interventions/' . $this->interventionId . '/materiels', ['materiels' => $ids]);

        $response->assertStatus(204);
    }

    public function testAjouterUnTypeDeMateriel(): void
    {
        // Non disponible en intervention : accepté quand même, une saisie hors ligne
        // ne doit pas rester bloquée parce que le type a été décoché entre-temps.
        $type = MaterielType::factory()->create(['a_heures_utilisation' => true]);

        $this->json('POST', "/api/v2/interventions/{$this->interventionId}/materiels", [
            'materiels' => [['materiel_type_id' => $type->id, 'quantite' => 2, 'heures_utilisation' => 6.5]],
        ], ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.materiel_type_id', $type->id)
            ->assertJsonPath('data.0.designation', $type->designation)
            ->assertJsonPath('data.0.quantite', '2.00')
            ->assertJsonPath('data.0.heures_utilisation', '6.50')
            ->assertJsonPath('data.0.a_heures_utilisation', true);
    }

    public function testModifierLesHeuresDUtilisation(): void
    {
        $type = MaterielType::factory()->create(['a_heures_utilisation' => true]);
        $ligne = InterventionMateriel::factory()->pourType($type)->create([
            'intervention_id' => $this->interventionId, 'quantite' => 2, 'heures_utilisation' => 6.5,
        ]);
        $modifier = fn (array $valeurs) => $this->json('PUT', "/api/v2/interventions/{$this->interventionId}/materiels", [
            'materiels' => [['id' => $ligne->id, ...$valeurs]],
        ], ['Sis-Key' => 1]);

        // Le mobile n'envoie que la quantité : les heures sont conservées.
        $modifier(['quantite' => 3])->assertStatus(200)
            ->assertJsonPath('data.0.quantite', '3.00')->assertJsonPath('data.0.heures_utilisation', '6.50');
        $modifier(['quantite' => 3, 'heures_utilisation' => 8])->assertStatus(200)->assertJsonPath('data.0.heures_utilisation', '8.00');
        $modifier(['quantite' => 3, 'heures_utilisation' => null])->assertStatus(200)->assertJsonPath('data.0.heures_utilisation', null);
        $modifier(['quantite' => 3, 'heures_utilisation' => -1])->assertStatus(422)->assertJsonValidationErrors('materiels.0.heures_utilisation');
        $modifier(['quantite' => 3, 'heures_utilisation' => 10000])->assertStatus(422)->assertJsonValidationErrors('materiels.0.heures_utilisation');
    }

    public function testUneLigneSansTypeEstRefusee(): void
    {
        // Un mobile antérieur à 2.7.0 envoie encore l'ancien `materiel_id`.
        foreach ([['materiel_id' => 1], []] as $identifiants) {
            $this->json('POST', "/api/v2/interventions/{$this->interventionId}/materiels", [
                'materiels' => [[...$identifiants, 'quantite' => 2]],
            ], ['Sis-Key' => 1])
                ->assertStatus(422)
                ->assertJsonValidationErrors('materiels.0.materiel_type_id');
        }

        $this->assertDatabaseMissing('intervention_materiel', ['intervention_id' => $this->interventionId]);
    }

    public function testAjouterDeuxFoisLeMemeTypeEstRefuse(): void
    {
        $type = MaterielType::factory()->create();
        $url = "/api/v2/interventions/{$this->interventionId}/materiels";

        $this->json('POST', $url, ['materiels' => [['materiel_type_id' => $type->id, 'quantite' => 2]]], ['Sis-Key' => 1])
            ->assertStatus(201);
        $this->json('POST', $url, ['materiels' => [['materiel_type_id' => $type->id, 'quantite' => 9]]], ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonPath('message', "Ce matériel est déjà attribué à l'intervention, modifiez plutôt sa quantité.")
            ->assertJsonPath('errors.materiel_type_id', 'Matériel déjà présent');

        $this->assertSame(['2.00'], InterventionMateriel::where('intervention_id', $this->interventionId)->pluck('quantite')->all());
    }

    public function testLAncienneListeDeMaterielNExistePlus(): void
    {
        $this->json('GET', '/api/v2/materiels', [], ['Sis-Key' => 1])->assertNotFound();
    }
}
