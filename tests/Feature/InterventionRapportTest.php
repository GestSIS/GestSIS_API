<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\Materiel;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class InterventionRapportTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Intervention avec un ancien matériel sans unité (3) puis un type compté en heures (2.5).
     */
    private function interventionAvecMateriel(): Intervention
    {
        $intervention = Intervention::factory()->create();
        $materiel = Materiel::create(['designation' => 'Tuyau', 'statut' => 1, 'tri' => 1, 'forfait' => 0, 'unite' => 0]);
        $type = MaterielType::factory()->create(['designation' => 'Motopompe', 'type_unite_id' => ImputationBusiness::UNITE_HEURE]);

        InterventionMateriel::factory()->create([
            'intervention_id' => $intervention->id, 'materiel_id' => $materiel->id, 'quantite' => 3,
        ]);
        InterventionMateriel::factory()->pourType($type)->create([
            'intervention_id' => $intervention->id, 'quantite' => 2.5,
        ]);

        return $intervention;
    }

    public function testLeRapportListeLesDeuxSortesDeLignes(): void
    {
        $intervention = $this->interventionAvecMateriel();

        // Capture les données transmises à Typst, sans compiler.
        $data = null;
        Process::fake(function (PendingProcess $process) use (&$data) {
            preg_match('/compile (\S+)\.typ/', $process->command, $matches);
            $data = json_decode(file_get_contents("{$matches[1]}.json"), true);
            file_put_contents("{$matches[1]}.pdf", '%PDF');

            return Process::result();
        });

        $this->get("/api/v2/interventions/{$intervention->id}/rapport?materiel=true", ['Sis-Key' => 1])->assertOk();

        $this->assertEquals([
            ['designation' => 'Tuyau', 'quantite' => 3, 'unite' => ''],
            ['designation' => 'Motopompe', 'quantite' => 2.5, 'unite' => 'h'],
        ], $data['materiels']);
    }

    public function testLeRapportSeCompileAvecEtSansMateriel(): void
    {
        foreach ([$this->interventionAvecMateriel(), Intervention::factory()->create()] as $intervention) {
            $this->get("/api/v2/interventions/{$intervention->id}/rapport?materiel=true", ['Sis-Key' => 1])
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }
    }
}
