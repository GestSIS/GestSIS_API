<?php

namespace Tests\Feature;

use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class InterventionStatistiqueTest extends TestCase
{
    use DatabaseTransactions;

    public function testStatistiqueMaterielGroupeParType(): void
    {
        $motopompe = MaterielType::factory()->create(['designation' => 'Motopompe', 'a_heures_utilisation' => true]);
        $tuyau = MaterielType::factory()->create(['designation' => 'Tuyau']);

        $exerciceComptableId = null;
        foreach ([[2, 1], [3, 4]] as [$quantiteMotopompe, $quantiteTuyau]) {
            $intervention = Intervention::factory()->create($exerciceComptableId === null ? [] : ['exercice_comptable_id' => $exerciceComptableId]);
            $exerciceComptableId = $intervention->exercice_comptable_id;
            InterventionMateriel::factory()->pourType($motopompe)->create(['intervention_id' => $intervention->id, 'quantite' => $quantiteMotopompe, 'heures_utilisation' => 1.5]);
            InterventionMateriel::factory()->pourType($tuyau)->create(['intervention_id' => $intervention->id, 'quantite' => $quantiteTuyau]);
        }

        $data = collect($this->json('GET', "/api/v2/statistiques/{$exerciceComptableId}/materiel", [], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->json('data'));

        $this->assertCount(2, $data);
        $this->assertEquals([
            'materiel_type_id' => $motopompe->id,
            'designation' => 'Motopompe',
            'nb' => 5,
            'heures' => 3,
        ], $data->firstWhere('materiel_type_id', $motopompe->id));
        $this->assertEquals([
            'materiel_type_id' => $tuyau->id,
            'designation' => 'Tuyau',
            'nb' => 5,
            'heures' => null,
        ], $data->firstWhere('materiel_type_id', $tuyau->id));
    }
}
