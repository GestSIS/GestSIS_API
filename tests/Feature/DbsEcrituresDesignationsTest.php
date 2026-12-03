<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Domaine\Business\TravauxParamBusiness;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\ExerciceComptable;
use App\Models\Sapeur;
use App\Models\Travail;
use App\Support\Sis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * La commande bascule la connexion par défaut sur `db_<sis>` : les données du
 * test sont créées sur `db_test`, aussi annulée en fin de test (cf. CloneSapeurTest).
 */
class DbsEcrituresDesignationsTest extends TestCase
{
    use DatabaseTransactions;

    private const SIS = 'test';

    protected $connectionsToTransact = ['testing', 'db_' . self::SIS];

    protected int $sapeurId;
    protected int $exerciceComptableId;
    protected Exercice $exercice;

    protected function setUp(): void
    {
        parent::setUp();
        Sis::use(self::SIS);

        $this->sapeurId = Sapeur::factory()->create()->id;
        $this->exerciceComptableId = ExerciceComptable::create([
            'annee' => 2096,
            'designation' => 'exercice comptable ouvert',
            'debut' => '2096-01-01',
            'fin' => '2096-12-31',
            'boucle' => false,
        ])->id;
        $this->exercice = Exercice::factory()->create(['exercice_comptable_id' => $this->exerciceComptableId]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', 'testing');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $attributs
     */
    private function ecriture(array $attributs): Ecriture
    {
        return Ecriture::create([
            'total' => 0,
            'tarif' => 0,
            'quantite' => 1,
            'type_unite_id' => 2,
            'sapeur_id' => $this->sapeurId,
            'compte_id' => 1,
            'exercice_comptable_id' => $this->exerciceComptableId,
            'ecriture_categorie_id' => 1,
            'date' => '2096-01-01',
            'heure' => '00:00:00',
            'module' => ImputationBusiness::ECRITURE_MODULE_EXERCICE,
            ...$attributs,
        ]);
    }

    private function lancer(): void
    {
        $this->artisan('dbs:ecritures-designations', ['--sis' => [self::SIS]])->assertSuccessful();
    }

    public function testReprendLesDesignationsDesEvenements(): void
    {
        $designations = [
            'Courchapoix () Séance Etat-major' => 'Courchapoix, Séance Etat-major',
            'Courchapoix (Hangar) Séance Etat-major' => 'Courchapoix (Hangar), Séance Etat-major',
            '- () Slow - UP' => 'Slow - UP',
            '- (Hangar respectif) Formation générale gg' => 'Hangar respectif, Formation générale gg',
            '- (Feu de cheminée) Rue du Jura 3' => 'Feu de cheminée, Rue du Jura 3',
            '(Hangar respectif), Formation générale gg' => 'Hangar respectif, Formation générale gg',
            '(Feu de cheminée)' => 'Feu de cheminée',
            "- () Exercice d'ensemble + rapport + repas" => "Exercice d'ensemble + rapport + repas",
            'La Chaux-des-Breuleux (Feu de cheminée) Rue du Jura 3' => 'La Chaux-des-Breuleux (Feu de cheminée), Rue du Jura 3',
            'Courroux (Feu de cheminée) ' => 'Courroux (Feu de cheminée)',
            'Désignation saisie à la main' => 'Désignation saisie à la main',
        ];
        $ids = [];
        foreach (array_keys($designations) as $designation) {
            $ids[$designation] = $this->ecriture(['designation' => $designation, 'exercice_id' => $this->exercice->id])->id;
        }

        $this->lancer();

        foreach ($designations as $avant => $apres) {
            $this->assertSame($apres, Ecriture::find($ids[$avant])->designation, $avant);
        }
    }

    public function testDryRunAfficheLesDifferencesSansLesEnregistrer(): void
    {
        $ecriture = $this->ecriture(['designation' => 'Courchapoix () Séance Etat-major', 'exercice_id' => $this->exercice->id]);

        $this->artisan('dbs:ecritures-designations', ['--sis' => [self::SIS], '--dry-run' => true])
            ->expectsTable(['ID', 'Champ', 'Avant', 'Après'], [
                [$ecriture->id, 'designation', 'Courchapoix () Séance Etat-major', 'Courchapoix, Séance Etat-major'],
            ])
            ->assertSuccessful();

        $this->assertSame('Courchapoix () Séance Etat-major', $ecriture->fresh()->designation);
    }

    public function testNeModifiePasUneDesignationDejaReprise(): void
    {
        $designations = [
            'Courchapoix (Hangar), Séance Etat-major',
            'Courchapoix, Séance (EM) bis',
            'Courroux (Feu de cheminée), Rue (bis) 3',
        ];
        $ids = array_map(
            fn(string $designation) => $this->ecriture(['designation' => $designation, 'exercice_id' => $this->exercice->id])->id,
            $designations
        );

        $this->lancer();

        $this->assertSame($designations, array_map(fn(int $id) => Ecriture::find($id)->designation, $ids));
    }

    public function testRemplaceLeTiretParUneVirguleDansLesEcrituresDeTravaux(): void
    {
        $typeId = TravauxParamBusiness::ajouterType([
            'designation' => 'Séance en lien avec un exercice 40.-',
            'actif' => true,
            'ecriture_categorie_id' => 1,
            'type_unite_id' => 2,
            'lien_exercice' => true,
            'lien_intervention' => true,
            'fonctions' => [['type' => 1, 'tarif' => 40.00, 'compte_id' => 1, 'fonction_id' => null]],
        ])->id;
        $travailId = Travail::create([
            'designation' => 'Pour EX CI',
            'date' => '2096-03-01',
            'date_demande' => '2096-03-01',
            'quantite' => 1,
            'justification' => '',
            'statut' => TravauxBusiness::TRAVAIL_STATUT_IMPUTE,
            'sapeur_id' => $this->sapeurId,
            'auteur_id' => $this->sapeurId,
            'travail_type_id' => $typeId,
            'exercice_comptable_id' => $this->exerciceComptableId,
        ])->id;
        $ancien = 'Séance en lien avec un exercice 40.- - Pour EX CI';
        $libre = $this->ecriture(['designation' => $ancien, 'travail_id' => $travailId]);
        $liee = $this->ecriture(['designation' => 'Courroux, Séance', 'complement' => $ancien, 'travail_id' => $travailId]);
        $manuelle = $this->ecriture(['designation' => 'Séance - modifiée à la main', 'travail_id' => $travailId]);

        $this->lancer();

        $this->assertSame('Séance en lien avec un exercice 40.-, Pour EX CI', $libre->fresh()->designation);
        $this->assertSame('Séance en lien avec un exercice 40.-, Pour EX CI', $liee->fresh()->complement);
        $this->assertSame('Séance - modifiée à la main', $manuelle->fresh()->designation);
    }

    public function testRetireUneDescriptionTiretDesEcrituresDeTravaux(): void
    {
        $typeId = TravauxParamBusiness::ajouterType([
            'designation' => 'Roulage véhicule',
            'actif' => true,
            'ecriture_categorie_id' => 1,
            'type_unite_id' => 2,
            'lien_exercice' => false,
            'lien_intervention' => false,
            'fonctions' => [['type' => 1, 'tarif' => 1.00, 'compte_id' => 1, 'fonction_id' => null]],
        ])->id;
        $travailId = Travail::create([
            'designation' => '-',
            'date' => '2096-03-01',
            'date_demande' => '2096-03-01',
            'quantite' => 1,
            'justification' => '',
            'statut' => TravauxBusiness::TRAVAIL_STATUT_IMPUTE,
            'sapeur_id' => $this->sapeurId,
            'auteur_id' => $this->sapeurId,
            'travail_type_id' => $typeId,
            'exercice_comptable_id' => $this->exerciceComptableId,
        ])->id;
        $ecriture = $this->ecriture(['designation' => 'Roulage véhicule - -', 'travail_id' => $travailId]);

        $this->lancer();

        $this->assertSame('Roulage véhicule', $ecriture->fresh()->designation);
    }
}
