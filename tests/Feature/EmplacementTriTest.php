<?php

namespace Tests\Feature;

use App\Domaine\Business\Materiel\TreeOrder;
use App\Models\Article;
use App\Models\Couleur;
use App\Models\Emplacement;
use App\Models\MaterielType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EmplacementTriTest extends TestCase
{
    use DatabaseTransactions;

    private int $base;

    /** @var array<string, Emplacement> */
    private array $emplacements;

    /** Arbre A > B et C > D, à la suite des emplacements existants. */
    protected function setUp(): void
    {
        parent::setUp();
        TreeOrder::renumber(Emplacement::class);
        $this->base = (int) Emplacement::max('tri');
        foreach (['A' => null, 'B' => 'A', 'C' => null, 'D' => 'C'] as $designation => $parent) {
            $this->emplacements[$designation] = Emplacement::factory()->create([
                'designation' => $designation,
                'parent_id' => $parent === null ? null : $this->emplacements[$parent]->id,
                'tri' => $this->base + count($this->emplacements ?? []) + 1,
            ]);
        }
    }

    public function testMoveTakesSubEmplacementsAlong(): void
    {
        $this->json('PUT', "/api/v2/emplacements/{$this->emplacements['C']->id}/tri", ['tri' => $this->base + 1])
            ->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'tri', 'article', 'hangar']]]);
        $this->assertOrdre(['C', 'D', 'A', 'B']);

        $this->json('PUT', "/api/v2/emplacements/{$this->emplacements['C']->id}/tri", ['tri' => $this->base + 3])
            ->assertStatus(200);
        $this->assertOrdre(['A', 'B', 'C', 'D']);
    }

    public function testMoveRejectsUnknownPosition(): void
    {
        $this->json('PUT', "/api/v2/emplacements/{$this->emplacements['A']->id}/tri", ['tri' => $this->base + 5])
            ->assertStatus(422);

        $this->assertOrdre(['A', 'B', 'C', 'D']);
    }

    public function testCreateAddsEmplacementAtTheEndOfItsParent(): void
    {
        $this->json('POST', '/api/v2/emplacements', $this->payload('E', $this->emplacements['A']->id))
            ->assertStatus(201)
            ->assertJsonPath('data.tri', $this->base + 3);

        $this->assertOrdre(['A', 'B', 'E', 'C', 'D']);
    }

    public function testParentChangeMovesEmplacementToTheEndOfItsNewParent(): void
    {
        $this->json('PUT', "/api/v2/emplacements/{$this->emplacements['B']->id}", $this->payload('B', $this->emplacements['C']->id))
            ->assertStatus(200)
            ->assertJsonPath('data.tri', $this->base + 4);

        $this->assertOrdre(['A', 'C', 'D', 'B']);
    }

    public function testRenameKeepsOrder(): void
    {
        $this->json('PUT', "/api/v2/emplacements/{$this->emplacements['A']->id}", $this->payload('Z', null))
            ->assertStatus(200);

        $this->assertOrdre(['Z', 'B', 'C', 'D']);
    }

    public function testDeleteClosesTheGap(): void
    {
        $this->json('DELETE', "/api/v2/emplacements/{$this->emplacements['B']->id}")->assertStatus(204);

        $this->assertOrdre(['A', 'C', 'D']);
    }

    public function testDuplicateKeepsSourceOrder(): void
    {
        Emplacement::factory()->create([
            'designation' => 'D2',
            'parent_id' => $this->emplacements['C']->id,
            'tri' => $this->base + 5,
        ]);

        $response = $this->json('POST', "/api/v2/emplacements/{$this->emplacements['C']->id}/dupliquer-enfants", [
            'cible_id' => $this->emplacements['B']->id,
        ])->assertStatus(201);

        $this->assertSame([$this->base + 3, $this->base + 4], $response->json('data.*.tri'));
        $this->assertOrdre(['A', 'B', 'D', 'D2', 'C', 'D', 'D2']);
    }

    public function testVehicleFollowsTheSameRules(): void
    {
        $type = MaterielType::factory()->create(['est_emplacement' => true, 'est_numerote' => true, 'statut' => true]);
        $couleurId = Couleur::factory()->create()->id;
        $article = [
            'materiel_type_id' => $type->id,
            'designation' => 'V',
            'numero' => 'V-1',
            'emplacement' => ['couleur_id' => $couleurId, 'parent_id' => $this->emplacements['A']->id],
        ];

        $this->json('POST', '/api/v2/articles', ['articles' => [$article]])->assertSuccessful();
        $this->assertOrdre(['A', 'B', 'V', 'C', 'D']);

        $id = Article::where('designation', 'V')->where('materiel_type_id', $type->id)->value('id');
        $article['id'] = $id;
        $article['emplacement']['parent_id'] = $this->emplacements['C']->id;
        $this->json('PUT', '/api/v2/articles', ['articles' => [$article]])->assertSuccessful();
        $this->assertOrdre(['A', 'B', 'C', 'D', 'V']);
    }

    public function testIndexIsSortedByTri(): void
    {
        $this->emplacements['A']->update(['tri' => $this->base + 10]);

        $tris = $this->json('GET', '/api/v2/emplacements')->assertStatus(200)->json('data.*.tri');

        $this->assertSame(collect($tris)->sort()->values()->all(), $tris);
    }

    private function payload(string $designation, ?int $parentId): array
    {
        return [
            'designation' => $designation,
            'remarque' => '',
            'est_etiquete' => false,
            'est_compartimentable' => false,
            'couleur_id' => $this->emplacements['A']->couleur_id,
            'parent_id' => $parentId,
            'statut' => true,
        ];
    }

    /** Vérifie l'ordre et que la numérotation se suit sans trou. */
    private function assertOrdre(array $designations): void
    {
        $actual = Emplacement::where('tri', '>', $this->base)->orderBy('tri')->get(['designation', 'tri']);
        $this->assertSame($designations, $actual->pluck('designation')->all());
        $this->assertSame(range($this->base + 1, $this->base + count($designations)), $actual->pluck('tri')->all());
    }
}
