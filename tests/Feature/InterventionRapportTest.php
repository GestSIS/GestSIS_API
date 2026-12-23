<?php

namespace Tests\Feature;

use App\Application\Http\Controllers\InterventionController;
use App\Domaine\Business\ImputationBusiness;
use App\Models\Ecriture;
use App\Models\Intervention;
use App\Models\InterventionMateriel;
use App\Models\Materiel;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class InterventionRapportTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Intervention avec un ancien matériel sans unité (3) puis un type avec ses heures d'utilisation (2, 6.5 h).
     */
    private function interventionAvecMateriel(): Intervention
    {
        $intervention = Intervention::factory()->create();
        $materiel = Materiel::create(['designation' => 'Tuyau', 'statut' => 1, 'tri' => 1, 'forfait' => 0, 'unite' => 0]);
        $type = MaterielType::factory()->create(['designation' => 'Motopompe', 'a_heures_utilisation' => true]);

        InterventionMateriel::factory()->create([
            'intervention_id' => $intervention->id, 'materiel_id' => $materiel->id, 'quantite' => 3,
        ]);
        InterventionMateriel::factory()->pourType($type)->create([
            'intervention_id' => $intervention->id, 'quantite' => 2, 'heures_utilisation' => 6.5,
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
            ['designation' => 'Tuyau', 'quantite' => 3, 'unite' => '', 'heures' => null],
            ['designation' => 'Motopompe', 'quantite' => 2, 'unite' => '', 'heures' => 6.5],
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

    public function testLesMontantsDemandentLeDroitComptable(): void
    {
        $intervention = Intervention::factory()->create();
        Ecriture::create([
            'designation' => 'Indemnité',
            'total' => 123.45,
            'tarif' => 123.45,
            'type_unite_id' => ImputationBusiness::UNITE_PIECE,
            'quantite' => 1,
            'sapeur_id' => 1,
            'compte_id' => 1,
            'type' => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
            'module' => ImputationBusiness::ECRITURE_MODULE_INTERVENTION,
            'exercice_comptable_id' => $intervention->exercice_comptable_id,
            'ecriture_categorie_id' => 1,
            'intervention_id' => $intervention->id,
        ]);

        $data = null;
        Process::fake(function (PendingProcess $process) use (&$data) {
            preg_match('/compile (\S+)\.typ/', $process->command, $matches);
            $data = json_decode(file_get_contents("{$matches[1]}.json"), true);
            file_put_contents("{$matches[1]}.pdf", '%PDF');

            return Process::result();
        });

        // Les middlewares JWT sont inactifs en test : les permissions sont données directement au contrôleur.
        $generate = function (array $permissions) use ($intervention): void {
            $request = Request::create('/', 'GET', ['presences' => 'true', 'montants' => 'true']);
            $request->headers->set('Sis-Key', '1');
            $request->attributes->set('permissions', $permissions);
            app(InterventionController::class)->rapport($request, $intervention->id);
        };

        $generate(['intervention.lecture']);
        $this->assertFalse($data['params']['montants']);
        $this->assertSame([], $data['ecritures']);

        $generate(['intervention.lecture', 'comptabilite.lecture']);
        $this->assertTrue($data['params']['montants']);
        $this->assertEquals(['1' => '123.45', 'total' => '123.45'], $data['ecritures']);
    }

    public function testUneErreurDeGenerationNeRenvoiePasLesDonnees(): void
    {
        $intervention = Intervention::factory()->create();
        Process::fake(fn () => Process::result(errorOutput: 'erreur typst', exitCode: 1));

        $this->get("/api/v2/interventions/{$intervention->id}/rapport", ['Sis-Key' => 1])
            ->assertStatus(422)
            ->assertJsonPath('errors', ['output' => "erreur typst\n"]);
    }
}
