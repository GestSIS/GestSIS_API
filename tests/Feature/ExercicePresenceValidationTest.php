<?php

namespace Tests\Feature;

use App\Application\Http\Controllers\ConvocationsController;
use App\Domaine\Business\ExerciceBusiness;
use App\Domaine\Exceptions\ArrayException;
use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use App\Models\Sapeur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Une fois l'exercice validé, ses présences ne changent plus sans la permission de validation.
 */
class ExercicePresenceValidationTest extends TestCase
{
    use DatabaseTransactions;

    private const PRESENCE = ['exercice.presence'];
    private const VALIDATION = ['exercice.presence', 'exercice.validation'];

    private Exercice $exercice;
    private int $presentId;
    private int $newId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->presentId, $this->newId] = Sapeur::factory()->count(2)->create()->pluck('id')->all();
        $this->exercice = Exercice::factory()->create(['statut' => ExerciceBusiness::EXERCICE_STATUT_VALIDE]);
        ExerciceBusiness::addSapeurToExercice($this->exercice->id, $this->presence($this->presentId));
    }

    /**
     * @return array<string, mixed>
     */
    private function presence(int $sapeurId): array
    {
        return [
            'id' => null,
            'sapeur_id' => $sapeurId,
            'convoque' => true,
            'present' => true,
            'absent' => false,
            'remplace' => false,
            'amende' => false,
            'excuse_type_id' => null,
        ];
    }

    /**
     * @param array<int, string> $permissions
     * @param array<string, mixed> $data
     */
    private function callAction(string $action, array $permissions, array $data): void
    {
        $request = Request::create('/', 'POST', $data);
        $request->attributes->set('permissions', $permissions);
        (new ConvocationsController())->$action($request, $this->exercice->id);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertRefused(string $action, array $data): void
    {
        try {
            $this->callAction($action, self::PRESENCE, $data);
            $this->fail('ArrayException attendue');
        } catch (ArrayException $e) {
            $this->assertSame('Permissions insuffisantes pour modifier les présences.', $e->getMessage());
        }
        $this->assertPresences([$this->presentId]);
    }

    /**
     * @param array<int, int> $sapeurIds
     */
    private function assertPresences(array $sapeurIds): void
    {
        $this->assertEqualsCanonicalizing(
            $sapeurIds,
            ExerciceSapeur::where('exercice_id', $this->exercice->id)->pluck('sapeur_id')->all()
        );
        $this->assertSame(ExerciceBusiness::EXERCICE_STATUT_VALIDE, $this->exercice->fresh()->statut);
    }

    public function testAddSapeurs(): void
    {
        $data = ['sapeurs' => [$this->presence($this->newId)]];

        $this->assertRefused('store', $data);

        $this->callAction('store', self::VALIDATION, $data);
        $this->assertPresences([$this->presentId, $this->newId]);
    }

    public function testUpdatePresences(): void
    {
        $data = ['sapeurs' => [$this->presence($this->newId)]];

        $this->assertRefused('updatePresences', $data);

        $this->callAction('updatePresences', self::VALIDATION, $data);
        $this->assertPresences([$this->presentId, $this->newId]);
    }

    public function testRemoveSapeurs(): void
    {
        $data = ['sapeurs' => [$this->presentId]];

        $this->assertRefused('destroy', $data);

        $this->callAction('destroy', self::VALIDATION, $data);
        $this->assertPresences([]);
    }

    public function testPresencePermissionIsEnoughBeforeValidation(): void
    {
        $this->exercice->update(['statut' => ExerciceBusiness::EXERCICE_STATUT_SAISI]);

        $this->callAction('store', self::PRESENCE, ['sapeurs' => [$this->presence($this->newId)]]);
        $this->callAction('destroy', self::PRESENCE, ['sapeurs' => [$this->presentId]]);

        $this->assertSame([$this->newId], ExerciceSapeur::where('exercice_id', $this->exercice->id)->pluck('sapeur_id')->all());
    }

    /**
     * Un seul exercice imputé dans la liste suffit à tout refuser.
     */
    public function testSupprimerConvocationsBlockedWhenExerciceImpute(): void
    {
        $imputed = Exercice::factory()->create(['statut' => ExerciceBusiness::EXERCICE_STATUT_IMPUTE]);
        ExerciceBusiness::addSapeurToExercice($imputed->id, $this->presence($this->presentId));

        $this->json('POST', "/api/v2/sapeurs/{$this->presentId}/supprimer-convocations", [
            'convocations' => [$this->exercice->id, $imputed->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Impossible de modifier un exercice déjà imputé');

        $this->assertSame(2, ExerciceSapeur::where('sapeur_id', $this->presentId)->count());
    }
}
