<?php

namespace Tests\Feature;

use App\Domaine\Business\Facturation\TarifBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Models\Article;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Tarif;
use App\Models\TarifComposante;
use App\Models\TarifGrille;
use App\Models\Travail;
use App\Models\TravailType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TarifTest extends TestCase
{
    use DatabaseTransactions;

    public function testStoreCreatesTarifWithComposantes(): void
    {
        $grille = TarifGrille::factory()->create();

        $this->json('POST', "/api/v2/tarif-grilles/$grille->id/tarifs", $this->tarif(), ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.tarif_grille_id', $grille->id)
            ->assertJsonPath('data.composantes.0.type_unite_id', ImputationBusiness::UNITE_FORFAIT)
            ->assertJsonPath('data.composantes.1.prix', '90.00');
    }

    #[DataProvider('unites')]
    public function testStoreChecksUniteOfSection(int $section, int $unite, int $status): void
    {
        $grille = TarifGrille::factory()->create();
        $tarif = $this->tarif(['section' => $section, 'composantes' => [$this->composante($unite)]]);

        $this->json('POST', "/api/v2/tarif-grilles/$grille->id/tarifs", $tarif, ['Sis-Key' => 1])->assertStatus($status);

        $this->assertSame($status === 201 ? 1 : 0, $grille->tarifs()->count());
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function unites(): array
    {
        return [
            'véhicule au km' => [TarifBusiness::SECTION_VEHICULE, ImputationBusiness::UNITE_KM, 201],
            'véhicule à la pièce' => [TarifBusiness::SECTION_VEHICULE, ImputationBusiness::UNITE_PIECE, 422],
            'matériel à la pièce' => [TarifBusiness::SECTION_MATERIEL, ImputationBusiness::UNITE_PIECE, 201],
            'matériel au forfait' => [TarifBusiness::SECTION_MATERIEL, ImputationBusiness::UNITE_FORFAIT, 422],
            'personnel au forfait' => [TarifBusiness::SECTION_PERSONNEL, ImputationBusiness::UNITE_FORFAIT, 422],
            'divers au jour' => [TarifBusiness::SECTION_DIVERS, ImputationBusiness::UNITE_JOUR, 201],
        ];
    }

    public function testStoreRefusesSeveralComposantesForTravail(): void
    {
        $grille = TarifGrille::factory()->create();

        $this->json('POST', "/api/v2/tarif-grilles/$grille->id/tarifs", $this->tarif(['section' => TarifBusiness::SECTION_TRAVAIL]), ['Sis-Key' => 1])
            ->assertStatus(422);
    }

    public function testUpdateReplacesComposantes(): void
    {
        $tarif = TarifComposante::factory()->create(['type_unite_id' => ImputationBusiness::UNITE_HEURE, 'prix' => 50])->tarif;
        $data = $this->tarif(['composantes' => [
            $this->composante(ImputationBusiness::UNITE_HEURE, 60),
            $this->composante(ImputationBusiness::UNITE_KM, 2),
        ]]);

        $this->json('PUT', "/api/v2/tarif-grilles/$tarif->tarif_grille_id/tarifs/$tarif->id", $data, ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.composantes');

        $this->assertEquals(
            [ImputationBusiness::UNITE_HEURE => '60.00', ImputationBusiness::UNITE_KM => '2.00'],
            $tarif->composantes()->pluck('prix', 'type_unite_id')->all(),
        );
    }

    public function testStoreAndSectionChangePlaceTarifAtTheEndOfSection(): void
    {
        $grille = TarifGrille::factory()->create();
        Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'tri' => 4]);
        $materiel = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => TarifBusiness::SECTION_MATERIEL, 'tri' => 1]);

        $this->json('POST', "/api/v2/tarif-grilles/$grille->id/tarifs", $this->tarif(), ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.tri', 5);
        $this->json('PUT', "/api/v2/tarif-grilles/$grille->id/tarifs/$materiel->id", $this->tarif(), ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertJsonPath('data.tri', 6);
        $this->json('PUT', "/api/v2/tarif-grilles/$grille->id/tarifs/$materiel->id", $this->tarif(), ['Sis-Key' => 1])
            ->assertJsonPath('data.tri', 6);
    }

    /**
     * @param array<int, string> $attendu
     */
    #[DataProvider('deplacements')]
    public function testUpdateTriShiftsTarifsInBetween(string $tarif, int $tri, array $attendu): void
    {
        $grille = TarifGrille::factory()->create();
        $autreSection = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => TarifBusiness::SECTION_MATERIEL, 'tri' => 2]);
        $autreGrille = Tarif::factory()->create(['tri' => 2]);
        foreach (['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4] as $designation => $position) {
            $tarifs[$designation] = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'designation' => $designation, 'tri' => $position]);
        }

        $response = $this->json('PUT', "/api/v2/tarif-grilles/$grille->id/tarifs/{$tarifs[$tarif]->id}/tri", ['tri' => $tri], ['Sis-Key' => 1]);

        $response->assertStatus(200)->assertJsonStructure(['data' => [['id', 'tri', 'composantes']]]);
        $vehicules = collect($response->json('data'))->where('section', TarifBusiness::SECTION_VEHICULE);
        $this->assertSame($attendu, $vehicules->pluck('designation')->all());
        $this->assertSame([1, 2, 3, 4], $vehicules->pluck('tri')->all());
        $this->assertSame(2, $autreSection->fresh()->tri);
        $this->assertSame(2, $autreGrille->fresh()->tri);
    }

    /**
     * @return array<string, array{string, int, array<int, string>}>
     */
    public static function deplacements(): array
    {
        return [
            'vers le haut' => ['D', 2, ['A', 'D', 'B', 'C']],
            'vers le bas' => ['A', 3, ['B', 'C', 'A', 'D']],
        ];
    }

    public function testTarifOfAnotherGrilleIsNotFound(): void
    {
        $tarif = Tarif::factory()->create();
        $autreGrille = TarifGrille::factory()->create();

        $this->json('PUT', "/api/v2/tarif-grilles/$autreGrille->id/tarifs/$tarif->id", $this->tarif(), ['Sis-Key' => 1])->assertStatus(404);
        $this->json('PUT', "/api/v2/tarif-grilles/$autreGrille->id/tarifs/$tarif->id/tri", ['tri' => 1], ['Sis-Key' => 1])->assertStatus(404);
        $this->json('DELETE', "/api/v2/tarif-grilles/$autreGrille->id/tarifs/$tarif->id", [], ['Sis-Key' => 1])->assertStatus(404);

        $this->assertModelExists($tarif);
    }

    public function testDestroyRemovesUnusedTarif(): void
    {
        $tarif = TarifComposante::factory()->create()->tarif;

        $this->json('DELETE', "/api/v2/tarif-grilles/$tarif->tarif_grille_id/tarifs/$tarif->id", [], ['Sis-Key' => 1])->assertStatus(204);

        $this->assertModelMissing($tarif);
    }

    #[DataProvider('utilisations')]
    public function testUsedTarifKeepsItsSectionAndCannotBeDeleted(string $utilisation): void
    {
        $tarif = Tarif::factory()->create();
        $intervention = Intervention::factory()->create();
        match ($utilisation) {
            'personnel' => InterventionFacturation::factory()->create(['intervention_id' => $intervention->id, 'tarif_personnel_id' => $tarif->id]),
            'vehicule' => InterventionVehicule::forceCreate(['intervention_id' => $intervention->id, 'vehicule_id' => Article::factory()->create()->id, 'tarif_id' => $tarif->id]),
            'materiel' => InterventionMateriel::factory()->create(['intervention_id' => $intervention->id, 'tarif_id' => $tarif->id]),
            'travail' => Travail::forceCreate([
                'designation' => 'Nettoyage',
                'date' => '2026-01-01',
                'date_demande' => '2026-01-01',
                'quantite' => 2,
                'justification' => '',
                'statut' => TravauxBusiness::TRAVAIL_STATUT_SAISI,
                'sapeur_id' => $intervention->sapeur_id,
                'auteur_id' => $intervention->sapeur_id,
                'travail_type_id' => TravailType::value('id'),
                'exercice_comptable_id' => $intervention->exercice_comptable_id,
                'tarif_id' => $tarif->id,
            ]),
        };
        $url = "/api/v2/tarif-grilles/$tarif->tarif_grille_id/tarifs/$tarif->id";

        $this->json('DELETE', $url, [], ['Sis-Key' => 1])->assertStatus(422);
        $this->json('PUT', $url, $this->tarif(['section' => TarifBusiness::SECTION_DIVERS]), ['Sis-Key' => 1])->assertStatus(422);
        $this->json('PUT', $url, $this->tarif(['designation' => 'Renommé']), ['Sis-Key' => 1])->assertStatus(200);

        $this->assertSame('Renommé', $tarif->fresh()->designation);
        $this->assertSame(TarifBusiness::SECTION_VEHICULE, $tarif->fresh()->section);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function utilisations(): array
    {
        return ['personnel' => ['personnel'], 'véhicule' => ['vehicule'], 'matériel' => ['materiel'], 'travail' => ['travail']];
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function tarif(array $attributes = []): array
    {
        return $attributes + [
            'section' => TarifBusiness::SECTION_VEHICULE,
            'designation' => 'Véhicule lourd',
            'actif' => true,
            'composantes' => [
                $this->composante(ImputationBusiness::UNITE_FORFAIT, 150, 0),
                $this->composante(ImputationBusiness::UNITE_HEURE, 90, 1),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function composante(int $unite, float $prix = 10, int $tri = 0): array
    {
        return ['designation' => 'Prix', 'prix' => $prix, 'type_unite_id' => $unite, 'tri' => $tri];
    }
}
