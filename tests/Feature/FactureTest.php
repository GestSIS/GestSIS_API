<?php

namespace Tests\Feature;

use App\Domaine\Business\Facturation\FactureBusiness;
use App\Domaine\Business\Facturation\InterventionFacturationBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\InterventionBusiness;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\EcritureCategorie;
use App\Models\ExerciceComptable;
use App\Models\FacturationParam;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\FactureRappel;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionFacturationPosition;
use App\Models\SisParam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FactureTest extends TestCase
{
    use DatabaseTransactions;

    public function testIndexReturnsFacturesOfExerciceAndThoseStillToProcess(): void
    {
        $exercice = $this->creerExerciceComptable(2090);
        $terminee = ['statut' => FactureBusiness::STATUT_PAIEMENT_COMPTABILISE];
        // L'année de l'intervention ne compte pas : seule la date d'émission décide
        $intervention = Intervention::factory()->create(['date_debut' => '2089-12-30']);
        $premiere = Facture::factory()->create(['intervention_id' => $intervention->id, 'date_emission' => '2090-01-01'] + $terminee);
        $derniere = Facture::factory()->create(['date_emission' => '2090-12-31', 'statut' => FactureBusiness::STATUT_ANNULEE]);
        $emise = Facture::factory()->create(['date_emission' => '2089-01-01', 'statut' => FactureBusiness::STATUT_EMISE]);
        $comptabilisee = Facture::factory()->create(['date_emission' => '2089-01-02', 'statut' => FactureBusiness::STATUT_COMPTABILISEE]);
        $payee = Facture::factory()->create(['date_emission' => '2089-01-03', 'statut' => FactureBusiness::STATUT_PAYEE]);
        $autres = [
            Facture::factory()->create(['date_emission' => '2089-01-04'] + $terminee)->id,
            Facture::factory()->create(['date_emission' => '2091-01-01', 'statut' => FactureBusiness::STATUT_ANNULEE])->id,
        ];
        FactureRappel::factory()->create(['facture_id' => $premiere->id, 'date' => '2090-02-15']);

        $response = $this->json('GET', '/api/v2/factures', ['exercice_comptable_id' => $exercice->id], ['Sis-Key' => 1]);

        $response->assertStatus(200);
        $factures = collect($response->json('data'));
        $attendues = [$derniere->id, $premiere->id, $payee->id, $comptabilisee->id, $emise->id];
        $this->assertSame($attendues, $factures->pluck('id')->intersect([...$attendues, ...$autres])->values()->all());
        $facture = $factures->firstWhere('id', $premiere->id);
        $this->assertSame('2090-01-01', $facture['date_emission']);
        $this->assertSame('2090-02-15', $facture['rappels'][0]['date']);
        $this->assertSame($intervention->objet, $facture['intervention']['objet']);
    }

    public function testShowReturnsLignesInPrintOrder(): void
    {
        $facture = Facture::factory()->create();
        $seconde = FactureLigne::factory()->create(['facture_id' => $facture->id, 'tri' => 2]);
        $premiere = FactureLigne::factory()->create(['facture_id' => $facture->id, 'tri' => 1]);

        $response = $this->json('GET', "/api/v2/factures/$facture->id", [], ['Sis-Key' => 1]);

        $response->assertStatus(200)
            ->assertJsonPath('data.rappels', [])
            ->assertJsonPath('data.intervention.id', $facture->intervention_id);
        $this->assertSame([$premiere->id, $seconde->id], array_column($response->json('data.lignes'), 'id'));
    }

    public function testInterventionFacturesReturnsOnlyFacturesOfIntervention(): void
    {
        $facture = Facture::factory()->create();
        $ligne = FactureLigne::factory()->create(['facture_id' => $facture->id]);
        Facture::factory()->create();

        $response = $this->json('GET', "/api/v2/interventions/$facture->intervention_id/factures", [], ['Sis-Key' => 1]);

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $facture->id)
            ->assertJsonPath('data.0.lignes.0.id', $ligne->id);
    }

    public function testInterventionFacturesIsEmptyWithoutFacture(): void
    {
        $intervention = Intervention::factory()->create();

        $this->json('GET', "/api/v2/interventions/$intervention->id/factures", [], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertExactJson(['data' => []]);
    }

    public function testEmissionCopiesPreparation(): void
    {
        Facture::factory()->create(['numero' => '2090-0041']);
        $facturation = $this->preparation([
            'debiteur' => "Régie Immo-Lac SA\n2000 Neuchâtel",
            'reference_debiteur' => 'Sinistre 4471',
            'remarque' => 'Selon entretien',
            'delai_paiement' => 20,
        ]);
        InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $facturation->id, 'quantite' => 3, 'prix' => 50.5]);
        InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $facturation->id, 'prix' => -10]);
        InterventionFacturationPosition::factory()->information()->create(['intervention_facturation_id' => $facturation->id]);

        $this->emettre($facturation, '2090-12-20')
            ->assertStatus(201)
            ->assertJsonPath('data.numero', '2090-0042')
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_EMISE)
            ->assertJsonPath('data.total', '141.50')
            ->assertJsonPath('data.debiteur', "Régie Immo-Lac SA\n2000 Neuchâtel")
            ->assertJsonPath('data.reference_debiteur', 'Sinistre 4471')
            ->assertJsonPath('data.remarque', 'Selon entretien')
            ->assertJsonPath('data.compte_id', $facturation->compte_id)
            ->assertJsonPath('data.date_emission', '2090-12-20')
            ->assertJsonPath('data.date_echeance', '2091-01-09')
            ->assertJsonCount(3, 'data.lignes')
            ->assertJsonPath('data.lignes.0.total', '151.50')
            ->assertJsonPath('data.lignes.1.tri', 2);

        $this->assertSame(InterventionFacturationBusiness::STATUT_FACTUREE, $facturation->intervention->fresh()->statut_facturation);
    }

    public function testNumeroRestartsEachYear(): void
    {
        Facture::factory()->create(['numero' => '2090-0041']);
        $forfait = ['forfait' => true, 'montant_forfait' => 400, 'designation_forfait' => 'Forfait'];

        $this->emettre($this->preparation($forfait), '2091-01-01')->assertStatus(201)->assertJsonPath('data.numero', '2091-0001');
        $this->emettre($this->preparation($forfait), '2091-01-01')->assertStatus(201)->assertJsonPath('data.numero', '2091-0002');
    }

    public function testLigneOfferteIsNotInTotal(): void
    {
        $facturation = $this->preparation(
            ['facturation_personnel' => InterventionFacturationBusiness::FACTURATION_OFFERT],
            ['statut' => InterventionBusiness::INTERVENTION_STATUT_IMPUTE],
        );
        InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $facturation->id, 'prix' => 20]);
        Ecriture::create([
            'designation' => 'Solde',
            'tarif' => 100,
            'quantite' => 1,
            'total' => 100,
            'date' => '2026-01-01',
            'compte_id' => Compte::value('id'),
            'exercice_comptable_id' => $facturation->intervention->exercice_comptable_id,
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
            'intervention_id' => $facturation->intervention_id,
            'module' => ImputationBusiness::ECRITURE_MODULE_INTERVENTION,
        ]);

        $this->emettre($facturation)
            ->assertStatus(201)
            ->assertJsonPath('data.lignes.0.total', '100.00')
            ->assertJsonPath('data.total', '20.00');
    }

    /**
     * @param array<string, mixed> $facturation
     * @param array<string, mixed> $intervention
     */
    #[DataProvider('emissionsRefusees')]
    public function testEmissionIsRefused(array $facturation, array $intervention, string $message): void
    {
        $preparation = $this->preparation($facturation, $intervention);

        $this->emettre($preparation)->assertStatus(422)->assertJsonPath('message', $message);

        $this->assertSame(0, Facture::where('intervention_id', $preparation->intervention_id)->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, string}>
     */
    public static function emissionsRefusees(): array
    {
        $forfait = ['forfait' => true, 'montant_forfait' => 400, 'designation_forfait' => 'Forfait'];

        return [
            'à décider' => [$forfait, ['statut_facturation' => 0], "Cette intervention n'est pas à facturer."],
            'ne pas facturer' => [$forfait, ['statut_facturation' => 2], "Cette intervention n'est pas à facturer."],
            'pas validée' => [$forfait, ['statut' => 1], "L'intervention doit être validée avant d'émettre sa facture."],
            'sans débiteur' => [['debiteur' => ''] + $forfait, [], 'Le débiteur de la facture doit être renseigné.'],
            'sans montant' => [[], [], 'Le total de la facture doit être supérieur à 0.'],
            'coût effectif pas imputé' => [['facturation_personnel' => 1], [], "L'intervention doit être imputée pour facturer au coût effectif."],
        ];
    }

    public function testEmissionAuForfaitDoesNotNeedImputation(): void
    {
        // Le personnel au coût effectif est gardé dans la préparation, mais ignoré au forfait
        $facturation = $this->preparation([
            'forfait' => true,
            'montant_forfait' => 400,
            'designation_forfait' => 'Forfait',
            'facturation_personnel' => InterventionFacturationBusiness::FACTURATION_FACTURE,
        ]);

        $this->emettre($facturation)->assertStatus(201)->assertJsonPath('data.total', '400.00');
        $this->emettre($facturation)->assertStatus(422)->assertJsonPath('message', 'Cette intervention a déjà une facture.');
    }

    public function testDestroyLetsInterventionBeFactureeAgain(): void
    {
        $facturation = $this->preparation(['forfait' => true, 'montant_forfait' => 400, 'designation_forfait' => 'Forfait']);
        $id = $this->emettre($facturation)->json('data.id');
        FactureRappel::factory()->create(['facture_id' => $id]);

        $this->appel('DELETE', "factures/$id")->assertStatus(204);

        $this->assertDatabaseMissing('factures', ['id' => $id]);
        $this->assertSame(InterventionFacturationBusiness::STATUT_A_FACTURER, $facturation->intervention->fresh()->statut_facturation);
        $this->emettre($facturation)->assertStatus(201);
    }

    public function testAnnulationIsReversible(): void
    {
        $facture = Facture::factory()->create();

        $this->appel('POST', "factures/$facture->id/annulation", ['date' => '2026-02-01'])
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_ANNULEE)
            ->assertJsonPath('data.date_annulation', '2026-02-01');
        $this->appel('POST', "factures/$facture->id/comptabilisation", ['date' => '2026-02-01'])->assertStatus(422);

        $this->appel('DELETE', "factures/$facture->id/annulation")
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_EMISE)
            ->assertJsonPath('data.date_annulation', null);
    }

    public function testAnnulationOfFactureComptabiliseeKeepsComptabilisation(): void
    {
        $this->params();
        $this->creerExerciceComptable(2090);
        $facture = Facture::factory()->create();
        $this->appel('POST', "factures/$facture->id/comptabilisation", ['date' => '2090-01-31'])->assertStatus(200);

        $this->appel('POST', "factures/$facture->id/annulation", ['date' => '2090-02-01'])
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_ANNULEE)
            ->assertJsonPath('data.date_comptabilisation', '2090-01-31');

        $this->appel('DELETE', "factures/$facture->id")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Une facture comptabilisée ne peut pas être supprimée.');

        $this->appel('DELETE', "factures/$facture->id/annulation")
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_COMPTABILISEE)
            ->assertJsonPath('data.date_annulation', null);
    }

    public function testComptabilisationIsReversible(): void
    {
        $this->params();
        $this->creerExerciceComptable(2090);
        $facture = Facture::factory()->create(['numero' => '2090-0042', 'total' => 141.5, 'debiteur' => "Régie Immo-Lac SA\n2000 Neuchâtel"]);

        $this->appel('POST', "factures/$facture->id/comptabilisation", ['date' => '2090-12-31'])
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_COMPTABILISEE)
            ->assertJsonPath('data.date_comptabilisation', '2090-12-31');

        // TODO: à remettre avec la génération de l'écriture (FactureBusiness::comptabiliser)
        // $ecriture = $facture->ecriture()->sole();
        // $this->assertSame('Facture 2090-0042 - Régie Immo-Lac SA', $ecriture->designation);
        // $this->assertSame('141.50', $ecriture->total);
        // $this->assertSame($exercice->id, $ecriture->exercice_comptable_id);
        // $this->assertSame($facture->compte_id, $ecriture->compte_id);
        // $this->assertSame(ImputationBusiness::ECRITURE_MODULE_FACTURATION, $ecriture->module);
        // $this->assertNull($ecriture->intervention_id);
        $this->assertSame(0, $facture->ecriture()->count());

        $this->appel('DELETE', "factures/$facture->id/comptabilisation")
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_EMISE)
            ->assertJsonPath('data.date_comptabilisation', null);
        // $this->assertModelMissing($ecriture);
    }

    public function testComptabilisationNeedsOpenExerciceComptable(): void
    {
        $this->params();
        $exercice = $this->creerExerciceComptable(2090);
        $facture = Facture::factory()->create();
        $url = "factures/$facture->id/comptabilisation";

        $this->appel('POST', $url, ['date' => '2091-01-01'])->assertStatus(422);
        $this->appel('POST', $url, ['date' => '2090-01-01'])->assertStatus(200);

        $exercice->update(['boucle' => true]);
        // TODO: à remettre avec la génération de l'écriture (FactureBusiness::comptabiliser)
        // $this->appel('DELETE', $url)->assertStatus(422);
        // $this->assertSame(1, $facture->ecriture()->count());

        $autre = Facture::factory()->create();
        $this->appel('POST', "factures/$autre->id/comptabilisation", ['date' => '2090-01-01'])->assertStatus(422);
        $this->assertSame(FactureBusiness::STATUT_EMISE, $autre->fresh()->statut);
    }

    public function testPaiementAndItsComptabilisationAreReversible(): void
    {
        $facture = Facture::factory()->create(['statut' => FactureBusiness::STATUT_COMPTABILISEE]);
        $paiement = ['date_paiement' => '2026-01-20', 'montant_paiement' => 400, 'reference_paiement' => 'E-banking'];

        $this->appel('POST', "factures/$facture->id/paiement", $paiement)
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_PAYEE)
            ->assertJsonPath('data.date_paiement', '2026-01-20')
            ->assertJsonPath('data.montant_paiement', '400.00')
            ->assertJsonPath('data.reference_paiement', 'E-banking');
        $this->appel('POST', "factures/$facture->id/comptabilisation-paiement", ['date' => '2026-01-31'])
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_PAIEMENT_COMPTABILISE)
            ->assertJsonPath('data.date_comptabilisation_paiement', '2026-01-31');
        $this->assertSame(0, $facture->ecriture()->count());

        $this->appel('DELETE', "factures/$facture->id/comptabilisation-paiement")
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_PAYEE)
            ->assertJsonPath('data.date_comptabilisation_paiement', null);
        $this->appel('DELETE', "factures/$facture->id/paiement")
            ->assertStatus(200)
            ->assertJsonPath('data.statut', FactureBusiness::STATUT_COMPTABILISEE)
            ->assertJsonPath('data.date_paiement', null)
            ->assertJsonPath('data.montant_paiement', null)
            ->assertJsonPath('data.reference_paiement', null);
    }

    /**
     * @param array<int, string> $autorisees
     */
    #[DataProvider('actionsParStatut')]
    public function testOnlyNextAndPreviousStepsAreAllowed(int $statut, array $autorisees): void
    {
        $this->params();
        $this->creerExerciceComptable(2090);
        $data = ['date' => '2090-01-01', 'date_paiement' => '2090-01-01', 'montant_paiement' => 400, 'delai' => 10, 'frais' => 0];
        $actions = [
            'DELETE ', 'POST /annulation', 'DELETE /annulation', 'POST /comptabilisation', 'DELETE /comptabilisation',
            'POST /paiement', 'DELETE /paiement', 'POST /comptabilisation-paiement', 'DELETE /comptabilisation-paiement', 'POST /rappels',
        ];

        foreach (array_diff($actions, $autorisees) as $action) {
            $facture = Facture::factory()->create(['statut' => $statut]);
            [$method, $chemin] = explode(' ', $action);

            $this->assertSame(422, $this->appel($method, "factures/$facture->id$chemin", $data)->status(), $action);
            $this->assertSame($statut, $facture->fresh()->statut, $action);
        }
    }

    /**
     * @return array<string, array{int, array<int, string>}>
     */
    public static function actionsParStatut(): array
    {
        return [
            'annulée' => [FactureBusiness::STATUT_ANNULEE, ['DELETE ', 'DELETE /annulation']],
            'émise' => [FactureBusiness::STATUT_EMISE, ['DELETE ', 'POST /annulation', 'POST /comptabilisation', 'POST /rappels']],
            'comptabilisée' => [FactureBusiness::STATUT_COMPTABILISEE, ['POST /annulation', 'DELETE /comptabilisation', 'POST /paiement', 'POST /rappels']],
            'payée' => [FactureBusiness::STATUT_PAYEE, ['DELETE /paiement', 'POST /comptabilisation-paiement']],
            'paiement comptabilisé' => [FactureBusiness::STATUT_PAIEMENT_COMPTABILISE, ['DELETE /comptabilisation-paiement']],
        ];
    }

    public function testOnlyLastRappelCanBeDeleted(): void
    {
        $facture = Facture::factory()->create();
        $premier = $this->appel('POST', "factures/$facture->id/rappels", ['date' => '2026-02-15', 'delai' => 10, 'frais' => 0])->assertStatus(201)->json('data.id');
        $second = $this->appel('POST', "factures/$facture->id/rappels", ['date' => '2026-03-15', 'delai' => 10, 'frais' => 20])
            ->assertStatus(201)
            ->assertJsonPath('data.frais', '20.00')
            ->json('data.id');

        $this->appel('DELETE', "factures/$facture->id/rappels/$premier")->assertStatus(422);
        $this->appel('DELETE', "factures/$facture->id/rappels/$second")->assertStatus(204);

        // Plus modifiable une fois la facture payée
        $facture->update(['statut' => FactureBusiness::STATUT_PAYEE]);
        $this->appel('DELETE', "factures/$facture->id/rappels/$premier")->assertStatus(422);
        $this->assertSame([$premier], $facture->rappels()->pluck('id')->all());
    }

    public function testPrintIsPdfWithAndWithoutBulletin(): void
    {
        $this->sisParam('CH93 0076 2011 6238 5295 7');

        foreach ([FactureBusiness::STATUT_EMISE, FactureBusiness::STATUT_ANNULEE] as $statut) {
            $facture = Facture::factory()->create(['numero' => "2090-00$statut", 'statut' => $statut]);
            FactureLigne::factory()->create(['facture_id' => $facture->id]);

            $response = $this->appel('GET', "factures/$facture->id/print")
                ->assertStatus(200)
                ->assertDownload("facture-$facture->numero.pdf");
            $this->assertStringStartsWith('%PDF', $response->streamedContent());
        }
    }

    public function testPrintReplacesSlashesOfNumeroInFileName(): void
    {
        $this->sisParam('CH93 0076 2011 6238 5295 7');
        $facture = Facture::factory()->create(['numero' => '2090/00\\42']);
        $rappel = FactureRappel::factory()->create(['facture_id' => $facture->id]);

        $this->appel('GET', "factures/$facture->id/print")
            ->assertStatus(200)
            ->assertDownload('facture-2090-00-42.pdf');
        $this->appel('GET', "factures/$facture->id/rappels/$rappel->id/print")
            ->assertStatus(200)
            ->assertDownload('facture-2090-00-42-rappel-1.pdf');
    }

    public function testPrintWithInvalidIbanIsRefusedOnlyWithBulletin(): void
    {
        $this->sisParam('CH56 8080 8012 1231 12');
        $emise = Facture::factory()->create();
        $annulee = Facture::factory()->create(['statut' => FactureBusiness::STATUT_ANNULEE]);

        $this->appel('GET', "factures/$emise->id/print")
            ->assertStatus(422)
            ->assertJsonPath('message', "L'IBAN du SIS configuré n'est pas valide, le bulletin de versement ne peut pas être imprimé.");
        $this->appel('GET', "factures/$annulee->id/print")->assertStatus(200);
    }

    public function testApercuShowsFactureToBeEmiseWithoutSavingIt(): void
    {
        $this->travelTo('2030-03-01');
        $this->sisParam('CH93 0076 2011 6238 5295 7');
        $facturation = $this->preparation(['delai_paiement' => 20, 'remarque' => 'Selon entretien']);
        InterventionFacturationPosition::factory()->create(['intervention_facturation_id' => $facturation->id, 'quantite' => 3, 'prix' => 50.5]);
        $url = "interventions/$facturation->intervention_id/facturation/apercu";

        $this->appel('GET', $url)->assertStatus(200)->assertDownload('facture-apercu.pdf');

        $data = null;
        $this->capturerDonneesTypst($data);
        $this->appel('GET', $url)->assertStatus(200);

        $this->assertNull($data['facture']['numero']);
        $this->assertSame('151.50', $data['facture']['total']);
        $this->assertSame('2030-03-01', $data['facture']['date_emission']);
        $this->assertSame('2030-03-21', $data['facture']['date_echeance']);
        $this->assertSame('Selon entretien', $data['facture']['remarque']);
        $this->assertCount(1, $data['facture']['lignes']);
        $this->assertSame(0, Facture::where('intervention_id', $facturation->intervention_id)->count());
    }

    public function testPrintRappelCountsFraisUpToThatRappel(): void
    {
        $this->sisParam('CH93 0076 2011 6238 5295 7');
        $facture = Facture::factory()->create(['numero' => '2090-0042', 'total' => 400]);
        FactureLigne::factory()->create(['facture_id' => $facture->id]);
        FactureRappel::factory()->create(['facture_id' => $facture->id, 'date' => '2090-02-15', 'frais' => 0]);
        $second = FactureRappel::factory()->create(['facture_id' => $facture->id, 'date' => '2090-03-15', 'delai' => 20, 'frais' => 20]);
        $troisieme = FactureRappel::factory()->create(['facture_id' => $facture->id, 'date' => '2090-04-15', 'frais' => 30.5]);

        $response = $this->appel('GET', "factures/$facture->id/rappels/$troisieme->id/print")
            ->assertStatus(200)
            ->assertDownload('facture-2090-0042-rappel-3.pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());

        $data = null;
        $this->capturerDonneesTypst($data);
        $this->appel('GET', "factures/$facture->id/rappels/$second->id/print")->assertStatus(200);

        $this->assertSame(2, $data['rappel']['numero']);
        $this->assertSame('2090-03-15', $data['rappel']['date']);
        $this->assertSame('2090-04-04', $data['rappel']['date_echeance']);
        $this->assertSame([$second->id], array_column($data['rappel']['frais'], 'id'));
        $this->assertSame('420.00', $data['rappel']['total']);
        $this->assertSame('400.00', $data['facture']['total']);
    }

    public function testPrintRappelOfOtherFactureIsNotFound(): void
    {
        $facture = Facture::factory()->create();
        $rappel = FactureRappel::factory()->create();

        $this->appel('GET', "factures/$facture->id/rappels/$rappel->id/print")->assertStatus(404);
    }

    /**
     * Met dans $data les données transmises à Typst, sans compiler.
     *
     * @param array<string, mixed>|null $data
     */
    private function capturerDonneesTypst(?array &$data): void
    {
        Process::fake(function (PendingProcess $process) use (&$data) {
            preg_match('/compile (\S+)\.typ/', $process->command, $matches);
            $data = json_decode(file_get_contents("{$matches[1]}.json"), true);
            file_put_contents("{$matches[1]}.pdf", '%PDF');

            return Process::result();
        });
    }

    private function sisParam(string $iban): void
    {
        SisParam::updateOrCreate([], [
            'nom' => 'SIS Exemple',
            'rue' => 'Rue des Pompiers',
            'numero' => '1',
            'district' => 'Delémont',
            'no_arrondissement' => '1',
            'telephone' => '032 000 00 00',
            'email' => 'info@sis.example',
            'localite_id' => 1,
            'sapeur_id' => 1,
            'bic' => 'POFICHBEXXX',
            'iban' => $iban,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function appel(string $method, string $chemin, array $data = []): TestResponse
    {
        return $this->json($method, "/api/v2/$chemin", $data, ['Sis-Key' => 1]);
    }

    private function emettre(InterventionFacturation $facturation, string $date = '2090-01-01'): TestResponse
    {
        return $this->appel('POST', "interventions/$facturation->intervention_id/facturation/emission", ['date_emission' => $date]);
    }

    /**
     * Préparation d'une intervention validée et à facturer.
     *
     * @param array<string, mixed> $facturation
     * @param array<string, mixed> $intervention
     */
    private function preparation(array $facturation = [], array $intervention = []): InterventionFacturation
    {
        return InterventionFacturation::factory()->create($facturation + [
            'intervention_id' => Intervention::factory()->create($intervention + [
                'statut' => InterventionBusiness::INTERVENTION_STATUT_VALIDE,
                'statut_facturation' => InterventionFacturationBusiness::STATUT_A_FACTURER,
            ])->id,
        ]);
    }

    private function params(): void
    {
        FacturationParam::updateOrCreate([], [
            'compte_id' => Compte::where('produit', true)->value('id'),
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
        ]);
    }

    private function creerExerciceComptable(int $annee): ExerciceComptable
    {
        return ExerciceComptable::create([
            'annee' => $annee,
            'designation' => "Année comptable $annee",
            'debut' => "$annee-01-01",
            'fin' => "$annee-12-31",
            'boucle' => false,
        ]);
    }
}
