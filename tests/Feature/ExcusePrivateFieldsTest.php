<?php

namespace Tests\Feature;

use App\Application\Http\Controllers\ExerciceController;
use App\Application\Http\Controllers\SapeurExerciceController;
use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use App\Models\Sapeur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Le motif personnel d'une excuse n'est lisible qu'avec la saisie des présences ou la validation.
 */
class ExcusePrivateFieldsTest extends TestCase
{
    use DatabaseTransactions;

    private ExerciceSapeur $presence;
    private int $exerciceComptableId;

    protected function setUp(): void
    {
        parent::setUp();
        $exercice = Exercice::factory()->create(['exercice_categorie_id' => 1, 'date' => now()->subDay()->toDateString()]);
        $this->exerciceComptableId = $exercice->exercice_comptable_id;
        $this->presence = ExerciceSapeur::create([
            'exercice_id' => $exercice->id,
            'sapeur_id' => Sapeur::firstOrFail()->id,
            'convoque' => 1,
            'present' => 0,
            'absent' => 1,
            'remplace' => 0,
            'remarque' => 'Opération',
            'justification' => 'Certificat reçu',
            'justificatif_filename' => 'certificat.pdf',
        ]);
    }

    /**
     * @param array<int, string> $permissions
     * @return array<string, array<string, mixed>> présence renvoyée par chaque route
     */
    private function presences(array $permissions): array
    {
        $request = Request::create('/');
        $request->attributes->set('permissions', $permissions);
        $exercices = app(ExerciceController::class);
        $exerciceId = $this->presence->exercice_id;
        $sapeurId = $this->presence->sapeur_id;

        return [
            'show' => collect($exercices->show($request, $exerciceId)->getData(true)['data']['sapeurs'])
                ->firstWhere('id', $this->presence->id),
            'absences' => collect($exercices->absences($request, $this->exerciceComptableId)->getData(true)['data'])
                ->firstWhere('id', $this->presence->id),
            'sapeur' => collect(app(SapeurExerciceController::class)->index($request, $sapeurId, $this->exerciceComptableId)->getData(true)['data'])
                ->firstWhere('id', $exerciceId)['presence'],
        ];
    }

    public function testReadersDoNotSeeExcuseDetails(): void
    {
        foreach ($this->presences(['exercice.lecture', 'comptabilite.lecture', 'sapeur.lecture']) as $route => $presence) {
            $this->assertSame(1, $presence['absent'], $route);
            foreach (ExerciceSapeur::PRIVATE_FIELDS as $field) {
                $this->assertArrayNotHasKey($field, $presence, $route);
            }
        }
    }

    public function testPresenceAndValidationSeeExcuseDetails(): void
    {
        foreach (['exercice.presence', 'exercice.validation'] as $permission) {
            foreach ($this->presences([$permission]) as $route => $presence) {
                $this->assertSame('Opération', $presence['remarque'], $route);
                $this->assertSame('Certificat reçu', $presence['justification'], $route);
                $this->assertSame('certificat.pdf', $presence['justificatif_filename'], $route);
            }
        }
    }

    public function testStatistiquesNeverContainExcuseDetails(): void
    {
        $presence = collect($this->getJson("/api/v2/statistiques/{$this->exerciceComptableId}/presence-exercice")->assertOk()->json('data'))
            ->firstWhere('id', $this->presence->id);

        $this->assertSame(1, $presence['absent']);
        foreach (ExerciceSapeur::PRIVATE_FIELDS as $field) {
            $this->assertArrayNotHasKey($field, $presence);
        }
    }
}
