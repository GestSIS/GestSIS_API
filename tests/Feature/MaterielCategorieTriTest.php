<?php

namespace Tests\Feature;

use App\Models\MaterielCategorie;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MaterielCategorieTriTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Crée les catégories A, B, C et D à la suite des existantes.
     * @return array{0: int, 1: array<string, MaterielCategorie>}
     */
    private function createCategories(): array
    {
        $base = (int) MaterielCategorie::max('tri');
        $categories = [];
        foreach (['A', 'B', 'C', 'D'] as $index => $designation) {
            $categories[$designation] = MaterielCategorie::factory()->create([
                'designation' => $designation,
                'tri' => $base + $index + 1,
            ]);
        }
        return [$base, $categories];
    }

    private function assertOrdre(array $attendu, int $base, array $categories): void
    {
        $tris = MaterielCategorie::whereIn('id', collect($categories)->pluck('id'))
            ->orderBy('tri')
            ->pluck('tri', 'designation')
            ->all();
        $this->assertSame($attendu, array_map(fn (int $tri) => $tri - $base, $tris));
    }

    public function testMoveUpShiftsCategoriesInBetween(): void
    {
        [$base, $categories] = $this->createCategories();

        $response = $this->json('PUT', "/api/v2/materiel-categories/{$categories['D']->id}/tri", ['tri' => $base + 2]);

        $response->assertStatus(200)->assertJsonStructure(['data' => [['id', 'tri']]]);
        $this->assertOrdre(['A' => 1, 'D' => 2, 'B' => 3, 'C' => 4], $base, $categories);
    }

    public function testMoveDownShiftsCategoriesInBetween(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['A']->id}/tri", ['tri' => $base + 3])
            ->assertStatus(200);

        $this->assertOrdre(['B' => 1, 'C' => 2, 'A' => 3, 'D' => 4], $base, $categories);
    }

    public function testMoveRejectsUnknownPosition(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['A']->id}/tri", ['tri' => $base + 5])
            ->assertStatus(422);

        $this->assertOrdre(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4], $base, $categories);
    }

    public function testParentChangeMovesCategorieToTheEndOfItsNewParent(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['B']->id}", [
            'designation' => 'B',
            'parent_id' => $categories['C']->id,
            'couleur_id' => $categories['B']->couleur_id,
        ])->assertStatus(200)->assertJsonPath('data.tri', $base + 3);

        $this->assertOrdre(['A' => 1, 'C' => 2, 'B' => 3, 'D' => 4], $base, $categories);
    }

    public function testRenameKeepsOrder(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['B']->id}", [
            'designation' => 'Z',
            'parent_id' => null,
            'couleur_id' => $categories['B']->couleur_id,
        ])->assertStatus(200);

        $this->assertOrdre(['A' => 1, 'Z' => 2, 'C' => 3, 'D' => 4], $base, $categories);
    }

    public function testCreateAddsCategorieAtTheEnd(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('POST', '/api/v2/materiel-categories', [
            'designation' => 'E',
            'couleur_id' => $categories['A']->couleur_id,
        ])->assertStatus(201)->assertJsonPath('data.tri', $base + 5);
    }

    public function testCreateAddsCategorieAtTheEndOfItsParent(): void
    {
        [$base, $categories] = $this->createCategories();
        $categories['B']->update(['parent_id' => $categories['A']->id]);

        $this->json('POST', '/api/v2/materiel-categories', [
            'designation' => 'E',
            'parent_id' => $categories['A']->id,
            'couleur_id' => $categories['A']->couleur_id,
        ])->assertStatus(201)->assertJsonPath('data.tri', $base + 3);

        $this->assertOrdre(['A' => 1, 'B' => 2, 'C' => 4, 'D' => 5], $base, $categories);
    }

    public function testMoveTakesSubCategoriesAlong(): void
    {
        // A > B et C > D : monter C au-dessus de A déplace aussi D
        [$base, $categories] = $this->createCategories();
        $categories['B']->update(['parent_id' => $categories['A']->id]);
        $categories['D']->update(['parent_id' => $categories['C']->id]);

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['C']->id}/tri", ['tri' => $base + 1])
            ->assertStatus(200);
        $this->assertOrdre(['C' => 1, 'D' => 2, 'A' => 3, 'B' => 4], $base, $categories);

        $this->json('PUT', "/api/v2/materiel-categories/{$categories['C']->id}/tri", ['tri' => $base + 3])
            ->assertStatus(200);
        $this->assertOrdre(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4], $base, $categories);
    }

    public function testIndexIsSortedByTri(): void
    {
        [, $categories] = $this->createCategories();
        $categories['A']->update(['tri' => MaterielCategorie::max('tri') + 1]);

        $tris = $this->json('GET', '/api/v2/materiel-categories')->assertStatus(200)->json('data.*.tri');

        $this->assertSame(collect($tris)->sort()->values()->all(), $tris);
    }

    public function testDeleteClosesTheGap(): void
    {
        [$base, $categories] = $this->createCategories();

        $this->json('DELETE', "/api/v2/materiel-categories/{$categories['B']->id}")->assertStatus(204);

        $this->assertOrdre(['A' => 1, 'C' => 2, 'D' => 3], $base, $categories);
    }
}
