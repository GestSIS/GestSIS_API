<?php

namespace Tests\Feature;

use App\Domaine\Business\ExerciceBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use App\Models\Fonction;
use App\Models\IndemniteExerciceType;
use App\Models\Sapeur;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ImputationExerciceTest extends TestCase
{
    use DatabaseTransactions;

    protected $sapeurOneId;
    protected $sapeurTwoId;
    protected $sapeurThreeId;
    protected $exerciceId;

    protected function setUp(): void
    {
        parent::setUp();

        $data = Sapeur::factory()->make()->toArray();
        $data['incorporation'] = "2019-01-29";
        $data['nature'] = 0;
        $this->sapeurOneId = $this->json('POST', '/api/v2/sapeurs', $data)->json('data.id');

        $data = Sapeur::factory()->make()->toArray();
        $data['incorporation'] = "2019-01-29";
        $data['nature'] = 0;
        $this->sapeurTwoId = $this->json('POST', '/api/v2/sapeurs', $data)->json('data.id');

        $data = Sapeur::factory()->make()->toArray();
        $data['incorporation'] = "2019-01-29";
        $data['nature'] = 0;
        $this->sapeurThreeId = $this->json('POST', '/api/v2/sapeurs', $data)->json('data.id');

        $exerciceData = Exercice::factory()->make()->toArray();
        $this->exerciceId = $this->json('POST', '/api/v2/exercices', $exerciceData)->json('data.id');

        $this->json('POST', "/api/v2/exercices/{$this->exerciceId}/sapeurs", [
            'sapeurs' => [
                [
                    'sapeur_id' => $this->sapeurOneId,
                    'convoque' => 1,
                    'present' => 1,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => null,
                    'excuse_statut' => 1,
                ],
                [
                    'sapeur_id' => $this->sapeurTwoId,
                    'convoque' => 1,
                    'present' => 0,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => 4,
                    'excuse_statut' => -2,
                ],
                [
                    'sapeur_id' => $this->sapeurThreeId,
                    'convoque' => 1,
                    'present' => 1,
                    'absent' => 0,
                    'remplace' => 0,
                    'amende' => 0,
                    'excuse_type_id' => null,
                    'excuse_statut' => -1,
                ],
            ]
        ]);
        $this->json('POST', "/api/v2/exercices/{$this->exerciceId}/valider");
    }

    /**
     * Test add exercice
     *
     * @return void
     * @throws Exception
     */
    public function testImputationExerciceParPiece()
    {
        $param = [
            "indemnite_exercice_type_id" => 1
        ];

        $response = $this->json('POST', '/api/v2/imputation/exercice/' . $this->exerciceId, $param);
        $response->assertStatus(200);
        $this->assertTrue(count($response->json('data.ecritures') ?? []) === 4);
    }

    /**
     * Test add exercice
     *
     * @return void
     * @throws Exception
     */
    public function testImputationExerciceParHeureEtFonction()
    {
        $param = [
            "indemnite_exercice_type_id" => 10
        ];

        $response = $this->json('POST', '/api/v2/imputation/exercice/' . $this->exerciceId, $param);
        $response->assertStatus(200);
        $this->assertTrue(count($response->json('data.ecritures')) === 2);
    }

    /**
     * Test add exercice
     *
     * @return void
     * @throws Exception
     */
    public function testImputationExerciceParHeureEtSoldeMin()
    {
        $param = [
            "indemnite_exercice_type_id" => 2
        ];

        $response = $this->json('POST', '/api/v2/imputation/exercice/' . $this->exerciceId, $param);
        $response->assertStatus(200);
        $this->assertTrue(count($response->json('data.ecritures')) === 2);
    }

    /**
     * Exercice validé de 100 minutes : sapeur 1 (fonction avec tarif dédié) et sapeur 2
     * (fonction sans tarif dédié → tarifs par défaut) présents, sapeur 3 absent.
     *
     * @return array{exerciceId: int, sapeurOneId: int, sapeurTwoId: int, indemniteTypeId: int}
     */
    private function creerExerciceAvecTarifs(int $typeUniteId): array
    {
        [$fonctionTarifee, $fonctionDefaut] = Fonction::query()->orderBy('id')->limit(2)->pluck('id')->all();

        $indemniteType = IndemniteExerciceType::create([
            'designation' => 'Type test',
            'type_unite_id' => $typeUniteId,
            'par_fonction' => true,
            'ecriture_categorie_id' => 4,
        ]);
        $indemniteType->fonctions()->createMany([
            ['tarif' => 25.10, 'fonction_id' => null, 'compte_id' => 4, 'type' => 1],
            ['tarif' => 3.00, 'fonction_id' => null, 'compte_id' => 5, 'type' => 2],
            ['tarif' => 40.00, 'fonction_id' => $fonctionTarifee, 'compte_id' => 4, 'type' => 1],
        ]);

        $exercice = Exercice::factory()->create([
            'duree' => 100,
            'statut' => ExerciceBusiness::EXERCICE_STATUT_VALIDE,
        ]);

        $sapeurs = [];
        foreach ([[$fonctionTarifee, true], [$fonctionDefaut, true], [$fonctionTarifee, false]] as [$fonctionId, $present]) {
            $sapeur = Sapeur::factory()->create();
            $sapeur->update(['fonction_id' => $fonctionId]);
            ExerciceSapeur::factory()->create([
                'exercice_id' => $exercice->id,
                'sapeur_id' => $sapeur->id,
                'present' => $present,
                'absent' => !$present,
                'excuse_statut' => ExerciceBusiness::EXCUSE_STATUT_A_TRAITER,
                'remarque' => '',
                'justificatif_path' => '',
                'justificatif_filename' => '',
                'justification' => '',
            ]);
            $sapeurs[] = $sapeur->id;
        }

        return [
            'exerciceId' => $exercice->id,
            'sapeurOneId' => $sapeurs[0],
            'sapeurTwoId' => $sapeurs[1],
            'indemniteTypeId' => $indemniteType->id,
        ];
    }

    /**
     * @return array<int, array{0: int, 1: int, 2: string, 3: string}> [sapeur_id, compte_id, quantite, total] des écritures de l'exercice
     */
    private function ecrituresExercice(int $exerciceId): array
    {
        return Ecriture::where('exercice_id', $exerciceId)
            ->orderBy('id')
            ->get()
            ->map(fn(Ecriture $ecriture) => [$ecriture->sapeur_id, $ecriture->compte_id, (string) $ecriture->quantite, (string) $ecriture->total])
            ->all();
    }

    /**
     * Par pièce : une écriture par tarif de la fonction du sapeur (ou par tarif par défaut),
     * quantité 1 et total égal au tarif ; les absents ne sont pas imputés.
     */
    public function testImputationExerciceParPieceTarifsParFonction()
    {
        ['exerciceId' => $id, 'sapeurOneId' => $one, 'sapeurTwoId' => $two, 'indemniteTypeId' => $typeId] =
            $this->creerExerciceAvecTarifs(ImputationBusiness::UNITE_PIECE);

        $response = $this->json('POST', "/api/v2/imputation/exercice/$id", ['indemnite_exercice_type_id' => $typeId]);

        $response->assertStatus(200);
        $this->assertSame([
            [$one, 4, '1.00', '40.00'],
            [$two, 4, '1.00', '25.10'],
            [$two, 5, '1.00', '3.00'],
        ], $this->ecrituresExercice($id));
    }

    /**
     * Par heure : quantité = durée de l'exercice en heures, total arrondi aux 5 centimes.
     */
    public function testImputationExerciceParHeureArrondiCinqCentimes()
    {
        ['exerciceId' => $id, 'sapeurOneId' => $one, 'sapeurTwoId' => $two, 'indemniteTypeId' => $typeId] =
            $this->creerExerciceAvecTarifs(ImputationBusiness::UNITE_HEURE);

        $response = $this->json('POST', "/api/v2/imputation/exercice/$id", ['indemnite_exercice_type_id' => $typeId]);

        $response->assertStatus(200);
        // 100 min = 1.67 h : 40 × 1.667 = 66.67 → 66.65 ; 25.10 × 1.667 = 41.83 → 41.85 ; 3 × 1.667 = 5.00
        $this->assertSame([
            [$one, 4, '1.67', '66.65'],
            [$two, 4, '1.67', '41.85'],
            [$two, 5, '1.67', '5.00'],
        ], $this->ecrituresExercice($id));
    }

    /**
     * Une unité autre que pièce, forfait ou heure est refusée, sans écriture ni changement de statut.
     */
    public function testImputationExerciceRefuseeSiUniteNonSupportee()
    {
        ['exerciceId' => $id, 'indemniteTypeId' => $typeId] = $this->creerExerciceAvecTarifs(ImputationBusiness::UNITE_KM);

        $response = $this->json('POST', "/api/v2/imputation/exercice/$id", ['indemnite_exercice_type_id' => $typeId]);

        $response->assertStatus(422);
        $this->assertSame([], $this->ecrituresExercice($id));
        $this->assertSame(ExerciceBusiness::EXERCICE_STATUT_VALIDE, Exercice::find($id)->statut);
    }
}
