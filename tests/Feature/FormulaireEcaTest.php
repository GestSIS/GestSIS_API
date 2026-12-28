<?php

namespace Tests\Feature;

use App\Domaine\Business\StatistiqueBusiness;
use App\Models\ExerciceComptable;
use App\Models\Grade;
use App\Models\GradeSapeur;
use App\Models\Intervention;
use App\Models\Mutation;
use App\Models\Sapeur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FormulaireEcaTest extends TestCase
{
    use DatabaseTransactions;

    private ExerciceComptable $exercice;

    protected function setUp(): void
    {
        parent::setUp();
        // Année sans données seedées
        $this->exercice = ExerciceComptable::create([
            'annee' => 1950,
            'designation' => '1950',
            'debut' => '1950-01-01',
            'fin' => '1950-12-31',
            'boucle' => false,
        ]);
    }

    private function creerSapeur(int $civiliteId, ?string $sortie = null, int $nature = 0, string $incorporation = '1949-01-01'): Sapeur
    {
        // recrue : la factory n'ajoute alors aucune mutation
        $sapeur = Sapeur::factory()->recrue()->create(['civilite_id' => $civiliteId]);
        Mutation::create(['sapeur_id' => $sapeur->id, 'nature' => $nature, 'motif' => '', 'localite_id' => 1, 'incorporation' => $incorporation, 'sortie' => $sortie]);
        return $sapeur;
    }

    private function promouvoir(Sapeur $sapeur, int $groupe, int $tri, string $date): void
    {
        $grade = Grade::factory()->create(['groupe' => $groupe, 'tri' => $tri]);
        GradeSapeur::factory()->create(['sapeur_id' => $sapeur->id, 'grade_id' => $grade->id, 'date' => $date]);
    }

    public function testEffectifAu31DecembreDeLAnnee(): void
    {
        $officier = $this->creerSapeur(1);
        $this->promouvoir($officier, Grade::GROUPE_SOUS_OFFICIER, 50, '1948-01-01');
        $this->promouvoir($officier, Grade::GROUPE_OFFICIER, 90, '1950-06-01');

        $sousOfficier = $this->creerSapeur(2, '1950-12-31');
        $this->promouvoir($sousOfficier, Grade::GROUPE_SOUS_OFFICIER, 50, '1948-01-01');
        // Promotion après l'exercice : ne compte pas
        $this->promouvoir($sousOfficier, Grade::GROUPE_OFFICIER, 90, '1951-01-01');

        $this->promouvoir($this->creerSapeur(3), Grade::GROUPE_INSTRUCTEUR, 95, '1948-01-01');
        $this->creerSapeur(1);

        // Hors effectif : sortie en cours d'année, incorporation ultérieure, civil
        $this->creerSapeur(1, '1950-12-30');
        $this->creerSapeur(1, null, 0, '1951-01-01');
        $this->creerSapeur(1, null, 1);

        $this->assertSame([
            'total' => 4,
            'hommes' => 2,
            'femmes' => 1,
            'queer' => 1,
            'officiers' => 1,
            'sous_officiers' => 1,
            'instructeurs' => 1,
        ], StatistiqueBusiness::donneesFormulaireEca($this->exercice->id)['effectif']);
    }

    public function testEffectifAu31DecembreMemeSiLExerciceFinitAvant(): void
    {
        $this->exercice->update(['debut' => '1949-12-01', 'fin' => '1950-11-30']);
        $this->creerSapeur(1, '1950-12-15');
        $this->promouvoir($this->creerSapeur(2, null, 0, '1950-12-10'), Grade::GROUPE_OFFICIER, 90, '1950-12-20');

        $effectif = StatistiqueBusiness::donneesFormulaireEca($this->exercice->id)['effectif'];

        $this->assertSame([1, 1, 1], [$effectif['total'], $effectif['femmes'], $effectif['officiers']]);
    }

    public function testExclutLesJeunesSapeursPompiers(): void
    {
        $jsp = Grade::factory()->create(['designation' => 'Jeunes sapeurs-pompiers', 'abreviation' => 'JSP', 'groupe' => Grade::GROUPE_SAPEUR, 'tri' => 50]);
        $jspRouge = Grade::factory()->create(['designation' => 'JSP Rouge', 'abreviation' => 'JSP-R', 'groupe' => Grade::GROUPE_SAPEUR, 'tri' => 40]);
        $ancienJsp = $this->creerSapeur(1);
        foreach ([[$this->creerSapeur(1), $jsp], [$this->creerSapeur(2), $jspRouge], [$ancienJsp, $jsp]] as [$sapeur, $grade]) {
            GradeSapeur::factory()->create(['sapeur_id' => $sapeur->id, 'grade_id' => $grade->id, 'date' => '1948-01-01']);
        }
        // Passé sapeur entre-temps : compte dans l'effectif
        $this->promouvoir($ancienJsp, Grade::GROUPE_SAPEUR, 65, '1949-06-01');

        $effectif = StatistiqueBusiness::donneesFormulaireEca($this->exercice->id)['effectif'];

        $this->assertSame([1, 1, 0], [$effectif['total'], $effectif['hommes'], $effectif['femmes']]);
    }

    public function testInterventionsEtSauvetages(): void
    {
        $sapeurs = [$this->creerSapeur(1), $this->creerSapeur(2)];
        foreach ([[1, 1, 2, 0], [1, 3, 1, 1], [11, 1, 0, 0]] as [$statFederalId, $nb, $personnes, $animaux]) {
            $intervention = Intervention::factory()->create([
                'exercice_comptable_id' => $this->exercice->id,
                'stat_federal_id' => $statFederalId,
                'stat_nb' => $nb,
                'sauve_personne' => $personnes,
                'sauve_animaux' => $animaux,
            ]);
            if ($statFederalId === 1) {
                foreach ($sapeurs as $sapeur) {
                    DB::table('intervention_sapeur')->insert([
                        'intervention_id' => $intervention->id,
                        'sapeur_id' => $sapeur->id,
                        'debut' => '1950-05-01 10:00:00',
                        'fin' => '1950-05-01 11:15:00',
                        'piquet' => false,
                    ]);
                }
            }
        }

        $donnees = StatistiqueBusiness::donneesFormulaireEca($this->exercice->id);

        $this->assertCount(11, $donnees['interventions']);
        $this->assertSame(['description' => 'Lutte contre le feu', 'nb' => 4, 'heures' => 5.0], $donnees['interventions'][0]);
        $this->assertSame(['description' => 'Evènements dus à la nature', 'nb' => 0, 'heures' => 0.0], $donnees['interventions'][1]);
        $this->assertSame(['description' => 'Prestations de service', 'nb' => 1, 'heures' => 0.0], $donnees['interventions'][10]);
        $this->assertSame(['personnes' => 3, 'animaux' => 1], $donnees['sauvetages']);
    }

    public function testGenereLePdfMemeSansDonnees(): void
    {
        $response = $this->get("/api/v2/statistiques/{$this->exercice->id}/formulaire-eca", ['Sis-Key' => 'test']);

        $response->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function testExerciceInconnu(): void
    {
        $this->json('GET', '/api/v2/statistiques/999999/formulaire-eca', [], ['Sis-Key' => 'test'])->assertStatus(404);
    }
}
