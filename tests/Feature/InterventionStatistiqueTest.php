<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\Materiel;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class InterventionStatistiqueTest extends TestCase
{
    use DatabaseTransactions;

    public function testStatistiqueMaterielGroupeParTypeEtParAncienMateriel(): void
    {
        $materiel = Materiel::create(['designation' => 'Tuyau', 'statut' => 1, 'tri' => 1, 'forfait' => 0, 'unite' => 0]);
        $type = MaterielType::factory()->create(['designation' => 'Motopompe', 'a_heures_utilisation' => true]);

        $exerciceComptableId = null;
        foreach ([[2, 1], [3, 4]] as [$quantiteType, $quantiteMateriel]) {
            $intervention = Intervention::factory()->create($exerciceComptableId === null ? [] : ['exercice_comptable_id' => $exerciceComptableId]);
            $exerciceComptableId = $intervention->exercice_comptable_id;
            InterventionMateriel::factory()->pourType($type)->create(['intervention_id' => $intervention->id, 'quantite' => $quantiteType, 'heures_utilisation' => 1.5]);
            InterventionMateriel::factory()->create(['intervention_id' => $intervention->id, 'materiel_id' => $materiel->id, 'quantite' => $quantiteMateriel]);
        }

        $data = collect($this->json('GET', "/api/v2/statistiques/{$exerciceComptableId}/materiel", [], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->json('data'));

        $this->assertEquals([
            'materiel_type_id' => $type->id,
            'materiel_id' => null,
            'designation' => 'Motopompe',
            'unite_abreviation' => 'pce',
            'nb' => 5,
            'heures' => 3,
        ], $data->firstWhere('materiel_type_id', $type->id));
        $this->assertEquals([
            'materiel_type_id' => null,
            'materiel_id' => $materiel->id,
            'designation' => 'Tuyau',
            'unite_abreviation' => 'pce',
            'nb' => 5,
            'heures' => null,
        ], $data->firstWhere('materiel_id', $materiel->id));
    }
}
