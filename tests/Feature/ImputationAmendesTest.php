<?php

namespace Tests\Feature;

use App\Domaine\Business\ExerciceBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Models\Amende;
use App\Models\Decompte;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\ExerciceComptable;
use App\Models\ExerciceSapeur;
use App\Models\Sapeur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ImputationAmendesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Exercice comptable avec deux montants d'amende (20 puis 50 CHF) et trois exercices :
     * - Sapeur 1 amendé aux trois exercices
     * - Sapeur 2 amendé au deuxième exercice, excuse refusée (non amendée) au premier
     *
     * @return array{exerciceComptableId: int, sapeurOneId: int, sapeurTwoId: int, exerciceIds: array<int, int>}
     */
    private function creerExercicesAmendes(): array
    {
        $exerciceComptable = ExerciceComptable::create([
            'annee' => 2099,
            'designation' => 'Exercice comptable amendes',
            'debut' => '2099-01-01',
            'fin' => '2099-12-31',
            'boucle' => false,
        ]);

        Amende::query()->delete();
        Amende::create(['ordre' => 2, 'montant' => 50, 'compte_id' => 4, 'ecriture_categorie_id' => 4]);
        Amende::create(['ordre' => 1, 'montant' => 20, 'compte_id' => 4, 'ecriture_categorie_id' => 4]);

        $sapeurOne = Sapeur::factory()->create();
        $sapeurTwo = Sapeur::factory()->create();

        $exercices = collect(['2099-03-01', '2099-02-01', '2099-04-01'])
            ->map(fn(string $date) => Exercice::factory()->create([
                'exercice_comptable_id' => $exerciceComptable->id,
                'date' => $date,
                'heure' => '19:00',
            ]));
        [$mars, $fevrier, $avril] = $exercices->all();

        $absences = [
            [$fevrier, $sapeurOne, ExerciceBusiness::EXCUSE_STATUT_AMENDEE],
            [$mars, $sapeurOne, ExerciceBusiness::EXCUSE_STATUT_AMENDEE],
            [$avril, $sapeurOne, ExerciceBusiness::EXCUSE_STATUT_AMENDEE],
            [$fevrier, $sapeurTwo, ExerciceBusiness::EXCUSE_STATUT_REFUSEE],
            [$mars, $sapeurTwo, ExerciceBusiness::EXCUSE_STATUT_AMENDEE],
        ];
        foreach ($absences as [$exercice, $sapeur, $excuseStatut]) {
            ExerciceSapeur::factory()->absent()->create([
                'exercice_id' => $exercice->id,
                'sapeur_id' => $sapeur->id,
                'excuse_statut' => $excuseStatut,
                'remarque' => '',
                'justificatif_path' => '',
                'justificatif_filename' => '',
                'justification' => '',
            ]);
        }

        return [
            'exerciceComptableId' => $exerciceComptable->id,
            'sapeurOneId' => $sapeurOne->id,
            'sapeurTwoId' => $sapeurTwo->id,
            'exerciceIds' => [$fevrier->id, $mars->id, $avril->id],
        ];
    }

    /**
     * @return array<int, array{0: int, 1: int, 2: string}> [sapeur_id, exercice_id, total] des amendes de l'exercice comptable
     */
    private function amendesGenerees(int $exerciceComptableId): array
    {
        return Ecriture::where('exercice_comptable_id', $exerciceComptableId)
            ->where('module', ImputationBusiness::ECRITURE_MODULE_AMENDE)
            ->orderBy('sapeur_id')
            ->orderBy('date')
            ->get()
            ->map(fn(Ecriture $ecriture) => [$ecriture->sapeur_id, $ecriture->exercice_id, (string) $ecriture->total])
            ->all();
    }

    /**
     * Les montants suivent l'ordre chronologique des exercices de chaque sapeur, le dernier montant
     * s'applique au-delà ; la progression repart du premier montant pour chaque sapeur.
     */
    public function testGenererAmendesAnnuellesProgressionParSapeur()
    {
        ['exerciceComptableId' => $id, 'sapeurOneId' => $one, 'sapeurTwoId' => $two, 'exerciceIds' => [$fevrier, $mars, $avril]] =
            $this->creerExercicesAmendes();

        $response = $this->json('POST', "/api/v2/generer-amendes/$id", [], ['Sis-Key' => 1]);

        $response->assertStatus(200)->assertJsonCount(4, 'data');
        $this->assertSame([
            [$one, $fevrier, '20.00'],
            [$one, $mars, '50.00'],
            [$one, $avril, '50.00'],
            [$two, $mars, '20.00'],
        ], $this->amendesGenerees($id));
    }

    /**
     * La génération pour un sapeur remplace uniquement ses amendes.
     */
    public function testGenererAmendesSapeurRemplaceUniquementSesAmendes()
    {
        ['exerciceComptableId' => $id, 'sapeurOneId' => $one, 'sapeurTwoId' => $two, 'exerciceIds' => [$fevrier, $mars, $avril]] =
            $this->creerExercicesAmendes();
        $this->json('POST', "/api/v2/generer-amendes/$id", [], ['Sis-Key' => 1]);

        $response = $this->json('POST', "/api/v2/generer-amendes/$id/sapeur/$one", [], ['Sis-Key' => 1]);

        $response->assertStatus(200)->assertJsonCount(3, 'data');
        $this->assertSame([
            [$one, $fevrier, '20.00'],
            [$one, $mars, '50.00'],
            [$one, $avril, '50.00'],
            [$two, $mars, '20.00'],
        ], $this->amendesGenerees($id));
    }

    /**
     * Une amende déjà dans un décompte bloque la régénération annuelle et celle de son sapeur,
     * mais pas celle d'un autre sapeur.
     */
    public function testGenererAmendesRefuseeSiAmendeDejaDansUnDecompte()
    {
        ['exerciceComptableId' => $id, 'sapeurOneId' => $one, 'sapeurTwoId' => $two] = $this->creerExercicesAmendes();
        $this->json('POST', "/api/v2/generer-amendes/$id", [], ['Sis-Key' => 1]);
        $decompte = Decompte::create([
            'exercice_comptable_id' => $id,
            'designation' => 'Décompte amendes',
            'deduction' => false,
            'date' => '2099-12-31',
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 0,
            'a_payer_total' => 0,
            'a_facturer_total' => 0,
        ]);
        Ecriture::where('exercice_comptable_id', $id)->where('sapeur_id', $two)->update(['decompte_id' => $decompte->id]);

        $this->json('POST', "/api/v2/generer-amendes/$id", [], ['Sis-Key' => 1])->assertStatus(422);
        $this->json('POST', "/api/v2/generer-amendes/$id/sapeur/$two", [], ['Sis-Key' => 1])->assertStatus(422);
        $this->json('POST', "/api/v2/generer-amendes/$id/sapeur/$one", [], ['Sis-Key' => 1])->assertStatus(200);

        $this->assertCount(4, $this->amendesGenerees($id));
    }
}
