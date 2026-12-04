<?php

namespace Tests\Feature;

use App\Models\ExcuseType;
use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Liste des absences à revoir d'un exercice comptable.
 */
class ExerciceAbsencesTest extends TestCase
{
    use DatabaseTransactions;

    private const AMENDABLE_CATEGORIE_ID = 1;

    private Exercice $exercice;
    private int $excuseTypeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-04 11:00:00');
        $this->exercice = Exercice::factory()->create([
            'exercice_categorie_id' => self::AMENDABLE_CATEGORIE_ID,
            'date' => '2026-12-01',
        ]);
        $this->excuseTypeId = ExcuseType::create(['designation' => 'Vacances', 'abreviation' => 'V', 'amende' => false, 'statut' => 1, 'tri' => 1])->id;
    }

    /**
     * @param array<string, int|null> $attributes
     */
    private function createPresence(int $sapeurId, array $attributes): ExerciceSapeur
    {
        return ExerciceSapeur::create([
            'exercice_id' => $this->exercice->id,
            'sapeur_id' => $sapeurId,
            'convoque' => 1,
            'present' => 0,
            'absent' => 1,
            'remplace' => 0,
            'excuse_type_id' => null,
            ...$attributes,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function absenceIds(): array
    {
        return $this->json('GET', '/api/v2/exercices-absences/' . $this->exercice->exercice_comptable_id)
            ->assertOk()
            ->collect('data')
            ->where('exercice_id', $this->exercice->id)
            ->pluck('id')
            ->all();
    }

    public function testAbsencesIncludeConvoqueAbsentAndExcused(): void
    {
        $absent = $this->createPresence(1, []);
        $excused = $this->createPresence(2, ['absent' => 0, 'excuse_type_id' => $this->excuseTypeId]);

        $this->assertEqualsCanonicalizing([$absent->id, $excused->id], $this->absenceIds());
    }

    public function testAbsencesExcludeNonConvoqueEvenWithExcuse(): void
    {
        $this->createPresence(1, ['convoque' => 0]);
        $this->createPresence(2, ['convoque' => 0, 'excuse_type_id' => $this->excuseTypeId]);

        $this->assertSame([], $this->absenceIds());
    }
}
