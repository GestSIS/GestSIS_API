<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Compte;
use App\Models\EcritureCategorie;
use App\Models\FacturationParam;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionVehicule;
use App\Models\Tarif;
use App\Models\TarifComposante;
use App\Models\TarifGrille;
use Database\Seeders\TarifTableSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TarifGrilleTest extends TestCase
{
    use DatabaseTransactions;

    public function testStoreCreatesGrilleWithoutTarif(): void
    {
        $this->json('POST', '/api/v2/tarif-grilles', ['designation' => 'Barème 2027', 'actif' => true], ['Sis-Key' => 1])
            ->assertStatus(201)
            ->assertJsonPath('data.designation', 'Barème 2027')
            ->assertJsonPath('data.tarifs', []);

        $this->assertDatabaseHas('tarif_grilles', ['designation' => 'Barème 2027', 'actif' => true]);
    }

    public function testUpdateKeepsTarifs(): void
    {
        $composante = TarifComposante::factory()->create();
        $grilleId = $composante->tarif->tarif_grille_id;

        $this->json('PUT', "/api/v2/tarif-grilles/$grilleId", ['designation' => 'Ancien barème', 'actif' => false], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertJsonPath('data.actif', false)
            ->assertJsonPath('data.tarifs.0.composantes.0.id', $composante->id);

        $this->assertSame('Ancien barème', TarifGrille::find($grilleId)->designation);
    }

    public function testDupliquerCopiesTarifsAndComposantes(): void
    {
        $composante = TarifComposante::factory()->create(['prix' => 75.5]);
        $tarif = $composante->tarif;

        $response = $this->json('POST', "/api/v2/tarif-grilles/$tarif->tarif_grille_id/dupliquer", ['designation' => 'Barème 2028'], ['Sis-Key' => 1]);

        $response->assertStatus(201)
            ->assertJsonPath('data.designation', 'Barème 2028')
            ->assertJsonPath('data.tarifs.0.designation', $tarif->designation)
            ->assertJsonPath('data.tarifs.0.composantes.0.prix', '75.50');
        $this->assertNotSame($tarif->id, $response->json('data.tarifs.0.id'));
        $this->assertSame($tarif->id, $composante->fresh()->tarif_id);
    }

    public function testDestroyRemovesGrilleWithTarifs(): void
    {
        $composante = TarifComposante::factory()->create();

        $this->json('DELETE', "/api/v2/tarif-grilles/{$composante->tarif->tarif_grille_id}", [], ['Sis-Key' => 1])->assertStatus(204);

        $this->assertModelMissing($composante->tarif);
        $this->assertModelMissing($composante);
    }

    public function testDestroyRefusesGrilleUsedByIntervention(): void
    {
        $grille = InterventionFacturation::factory()->create()->tarifGrille;

        $this->json('DELETE', "/api/v2/tarif-grilles/$grille->id", [], ['Sis-Key' => 1])->assertStatus(422);

        $this->assertModelExists($grille);
    }

    public function testDestroyRefusesGrilleOfParams(): void
    {
        $grille = TarifGrille::factory()->create();
        FacturationParam::updateOrCreate([], [
            'tarif_grille_id' => $grille->id,
            'compte_id' => Compte::where('produit', true)->value('id'),
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
        ]);

        $this->json('DELETE', "/api/v2/tarif-grilles/$grille->id", [], ['Sis-Key' => 1])->assertStatus(422);

        $this->assertModelExists($grille);
    }

    public function testSeederCreatesOfficialGrillesOnlyOnce(): void
    {
        // Une grille déjà en base sous le même nom ne serait pas recréée
        TarifGrille::query()->update(['designation' => 'Autre']);

        $this->seed(TarifTableSeeder::class);
        $this->seed(TarifTableSeeder::class);

        $eca = TarifGrille::where('designation', 'Barème ECA Jura 2023')->with('tarifs.composantes')->sole();
        $hydrocarbures = TarifGrille::where('designation', 'Hydrocarbures (RSJU 176.21)')->with('tarifs.composantes')->sole();
        $this->assertCount(15, $eca->tarifs);
        $this->assertCount(5, $hydrocarbures->tarifs);
        $this->assertSame(
            ['132.00', '132.00', '2.60'],
            $eca->tarifs->firstWhere('designation', "Véhicule lourd d'intervention")->composantes->pluck('prix')->all(),
        );
        $this->assertSame(
            ['150.00', '165.00', '3.00'],
            $hydrocarbures->tarifs->firstWhere('designation', 'Camion équipé hydrocarbures, sans chauffeur')->composantes->pluck('prix')->all(),
        );
    }

    public function testSeederUpdatesExistingGrille(): void
    {
        TarifGrille::query()->update(['designation' => 'Autre']);
        $grille = TarifGrille::factory()->create(['designation' => 'Barème ECA Jura 2023']);
        $personnel = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 1, 'designation' => 'Rémunération des hommes engagés']);
        $vpi = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 2, 'designation' => 'VPI', 'actif' => false]);
        TarifComposante::factory()->create(['tarif_id' => $vpi->id, 'prix' => 1]);
        $nettoyage = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 3, 'designation' => 'Nettoyage des appareils respiratoires à air comprimé']);
        $echelle = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 3, 'designation' => 'Échelle remorquable']);
        $tarifDuSis = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 3, 'designation' => 'Tarif du SIS']);

        $this->seed(TarifTableSeeder::class);

        $this->assertSame('Rémunération des personnes engagées', $personnel->fresh()->designation);
        $this->assertSame(['76.00', '76.00', '1.10'], $vpi->composantes()->pluck('prix')->all());
        $this->assertFalse($vpi->fresh()->actif);
        $this->assertModelMissing($echelle);
        $this->assertModelExists($nettoyage);
        $this->assertSame([3, 4], $grille->tarifs()->where('designation', $nettoyage->designation)->pluck('section')->all());
        $this->assertModelExists($tarifDuSis);
        $this->assertSame(16, $grille->tarifs()->count());
    }

    public function testSeederDisablesRemovedTarifUsedByIntervention(): void
    {
        TarifGrille::query()->update(['designation' => 'Autre']);
        $grille = TarifGrille::factory()->create(['designation' => 'Barème ECA Jura 2023']);
        $motopompe = Tarif::factory()->create(['tarif_grille_id' => $grille->id, 'section' => 2, 'designation' => 'Motopompe type 2 ou plus']);
        $vehicule = InterventionVehicule::forceCreate([
            'intervention_id' => Intervention::factory()->create()->id,
            'vehicule_id' => Article::factory()->create()->id,
            'tarif_id' => $motopompe->id,
        ]);

        $this->seed(TarifTableSeeder::class);

        $this->assertFalse($motopompe->fresh()->actif);
        $this->assertSame($motopompe->id, $vehicule->fresh()->tarif_id);
    }
}
