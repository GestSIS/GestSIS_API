<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\MaterielCategorie;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MaterielTypeInterventionTest extends TestCase
{
    use DatabaseTransactions;

    public function testNeRenvoieQueLesTypesDisponiblesEnIntervention(): void
    {
        $type = MaterielType::factory()->create([
            'disponible_intervention' => true,
            'materiel_categorie_id' => MaterielCategorie::factory()->create()->id,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
        ]);
        $exclus = [
            MaterielType::factory()->create(['disponible_intervention' => false]),
            MaterielType::factory()->create(['disponible_intervention' => true, 'statut' => false]),
            MaterielType::factory()->create(['disponible_intervention' => true, 'type' => MaterielTypeBusiness::TYPE_VEHICULE]),
            MaterielType::factory()->create(['disponible_intervention' => true, 'type' => MaterielTypeBusiness::TYPE_HANGAR]),
        ];

        $data = collect($this->json('GET', '/api/v2/materiel-types-intervention', [], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->json('data'));

        $this->assertSame([
            'id' => $type->id,
            'designation' => $type->designation,
            'materiel_categorie_id' => $type->materiel_categorie_id,
            'type_unite_id' => ImputationBusiness::UNITE_HEURE,
            'unite_abreviation' => 'h',
        ], $data->firstWhere('id', $type->id));
        $this->assertEmpty($data->pluck('id')->intersect(array_column($exclus, 'id')));
    }
}
