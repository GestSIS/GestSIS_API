<?php

namespace Tests\Feature;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\PaiementBusiness;
use App\Domaine\Exceptions\ArrayException;
use App\Models\AvsParam;
use App\Models\Decompte;
use App\Models\Ecriture;
use App\Models\Sapeur;
use App\Models\SisParam;
use Carbon\Carbon;
use DB;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DecompteTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Test simple de création de décompte sans déductions
     */
    public function testDecompteSimple()
    {
        $ecritures = [
            [
                "designation" => "test",
                "total" => 1,
                "tarif" => 1,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 2,
                "tarif" => 2,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 4,
                "tarif" => 4,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_FORFAITAIRE,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 1,
                "tarif" => 1,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 2,
                "tarif" => 2,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 4,
                "tarif" => 4,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_FORFAITAIRE,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 4,
                "tarif" => 4,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_EFFECTIF,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ]
        ];
        Ecriture::insert($ecritures);
        $ecritures = Ecriture::where('exercice_comptable_id', 2)->get();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "1.0",
            'taux_ac' => "1.0",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $params = [
            'designation' => 'test',
            'deduction' => 0,
            'exercice_comptable_id' => 2,
            'date' => Carbon::today()
        ];


        $response = PaiementBusiness::creerDecompte($ecritures, $params['designation'], $params['exercice_comptable_id'], $params['date'], $params['deduction']);

        $response = $this->json('GET', "api/v2/decomptes/" . $response['id']);

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'designation',
                    'paiements' => [
                        '*' =>
                            [
                                'id',
                                'decompte_id',
                                'solde',
                                'indemnite',
                                'frais_forfaitaire',
                                'frais_effectif',
                                'autre',
                                'avs_ac',
                                'total',
                                'sapeur_id',
                            ]
                    ]
                ]
            ])->assertJson(
                [
                    "data" => [
                        'paiements' => [
                            [
                                "sapeur_id" => 1,
                                "solde" => "1.00",
                                "indemnite" => "2.00",
                                "frais_forfaitaire" => "4.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "0.00",
                                "total" => "7.00"
                            ],
                            [
                                "sapeur_id" => 2,
                                "solde" => "1.00",
                                "indemnite" => "2.00",
                                "frais_forfaitaire" => "4.00",
                                "frais_effectif" => "4.00",
                                "autre" => "0.00",
                                "avs_ac" => "0.00",
                                "total" => "11.00"
                            ]
                        ]
                    ]
                ]
            );

        //vérification qu'on ne paye pas deux fois
        $response = PaiementBusiness::creerDecompte($ecritures, $params['designation'], $params['exercice_comptable_id'], $params['date'], $params['deduction']);

        $response = $this->json('GET', "api/v2/decomptes/" . $response['id']);

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'paiements' => [
                        '*' => [
                            'id',
                            'decompte_id',
                            'solde',
                            'indemnite',
                            'frais_forfaitaire',
                            'frais_effectif',
                            'autre',
                            'avs_ac',
                            'total',
                            'sapeur_id',
                        ]
                    ]
                ]
            ])->assertJson(
                [
                    "data" => []
                ]
            );
    }

    public function testDecompteDeduction()
    {
        $ecritures = [
            [
                "designation" => "test",
                "total" => 7400,
                "tarif" => 7400,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 2400,
                "tarif" => 2400,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 6000,
                "tarif" => 6000,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 3,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 1400,
                "tarif" => 1400,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 3,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ]
        ];
        Ecriture::insert($ecritures);
        $ecritures = Ecriture::where('exercice_comptable_id', 2)->get();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "0.1055",
            'taux_ac' => "0.24",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $params = [
            'designation' => 'test',
            'deduction' => 1,
            'exercice_comptable_id' => 2,
            'date' => Carbon::today(),
        ];

        $response = PaiementBusiness::creerDecompte($ecritures, $params['designation'], $params['exercice_comptable_id'], $params['date'], $params['deduction']);
        $response = $this->json('GET', "api/v2/decomptes/" . $response['id']);

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'paiements' => [
                        '*' => [
                            'id',
                            'decompte_id',
                            'solde',
                            'indemnite',
                            'frais_forfaitaire',
                            'frais_effectif',
                            'autre',
                            'avs_ac',
                            'total',
                            'sapeur_id',
                        ]
                    ]
                ]
            ])->assertJson(
                [
                    "data" => [
                        'paiements' => [
                            [
                                "sapeur_id" => 1,
                                "solde" => "7400.00",
                                "indemnite" => "0.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "414.60",
                                "total" => "6985.40"
                            ],
                            [
                                "sapeur_id" => 2,
                                "solde" => "0.00",
                                "indemnite" => "2400.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "414.60",
                                "total" => "1985.40"
                            ],
                            [
                                "sapeur_id" => 3,
                                "solde" => "6000.00",
                                "indemnite" => "1400.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "414.60",
                                "total" => "6985.40"
                            ]
                        ]
                    ]
                ]
            );
    }


    public function testDeuxDecompteDeduction()
    {
        $ecritures = [
            [
                "designation" => "test",
                "total" => 6000,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "tarif" => 6000,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 3,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 900,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "tarif" => 900,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 3,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "total" => 1900,
                "quantite" => 1,
                "tarif" => 1900,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "exercice_comptable_id" => 3,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 6000,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "tarif" => 6000,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
                "sapeur_id" => 3,
                "compte_id" => 1,
                "exercice_comptable_id" => 3,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 900,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "tarif" => 900,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "sapeur_id" => 3,
                "compte_id" => 1,
                "exercice_comptable_id" => 3,
                "ecriture_categorie_id" => 1,
            ],
        ];
        Ecriture::insert($ecritures);
        $ecritures = Ecriture::where('exercice_comptable_id', 3)->get();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "0.1055",
            'taux_ac' => "0.24",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $params = [
            'designation' => 'test',
            'deduction' => 1,
            'exercice_comptable_id' => 3,
            'date' => Carbon::today(),
        ];

        $response = PaiementBusiness::creerDecompte($ecritures, $params['designation'], $params['exercice_comptable_id'], $params['date'], $params['deduction']);
        $response = $this->json('GET', "api/v2/decomptes/" . $response['id']);

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'paiements' => [
                        '*' => [
                            'id',
                            'decompte_id',
                            'solde',
                            'indemnite',
                            'frais_forfaitaire',
                            'frais_effectif',
                            'autre',
                            'avs_ac',
                            'total',
                            'sapeur_id',
                        ]
                    ]
                ]
            ])->assertJson(
                [
                    "data" => [
                        'paiements' => [
                            [
                                "sapeur_id" => 1,
                                "solde" => "6000.00",
                                "indemnite" => "900.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "0",
                                "total" => "6900"
                            ],
                            [
                                "sapeur_id" => 2,
                                "solde" => "0.00",
                                "indemnite" => "1900.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "0",
                                "total" => "1900"
                            ],
                            [
                                "sapeur_id" => 3,
                                "solde" => "6000.00",
                                "indemnite" => "900.00",
                                "frais_forfaitaire" => "0.00",
                                "frais_effectif" => "0.00",
                                "autre" => "0.00",
                                "avs_ac" => "0",
                                "total" => "6900"
                            ],
                        ]
                    ]
                ]
            );
    }

    /**
     * get all décomptes.
     *
     * @return void
     */
    public function testDecompteAnneeComptable()
    {
        $response = $this->json('GET', "api/v2/decomptes/exercice-comptable/3");

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'designation',
                        'exercice_comptable_id',
                        'deduction'
                    ]
                ]
            ]);
    }

    /**
     * get un décompte.
     *
     * @return void
     */
    public function testDecompte()
    {
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'test decompte',
            'date' => '2018-01-31',
            'exercice_comptable_id' => 2,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 0,
        ]);

        $response = $this->json('GET', "api/v2/decomptes/{$decompteId}");

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'designation',
                    'exercice_comptable_id',
                    'deduction'
                ]
            ]);
    }

    /**
     * Un sapeur avec uniquement des frais effectifs doit recevoir un paiement
     */
    public function testDecompteFraisEffectifSeul()
    {
        Ecriture::insert([
            [
                "designation" => "test frais effectif",
                "total" => 12.50,
                "tarif" => 12.50,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_FRAIS_EFFECTIF,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
        ]);
        $ecritures = Ecriture::where('exercice_comptable_id', 2)->get();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "1.0",
            'taux_ac' => "1.0",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $decompte = PaiementBusiness::creerDecompte($ecritures, 'test frais effectif', 2, Carbon::today(), 0);

        $response = $this->json('GET', "api/v2/decomptes/" . $decompte['id']);

        $response
            ->assertStatus(200)
            ->assertJson([
                "data" => [
                    'a_payer_total' => "12.50",
                    'paiements' => [
                        [
                            "sapeur_id" => 1,
                            "solde" => "0.00",
                            "indemnite" => "0.00",
                            "frais_forfaitaire" => "0.00",
                            "frais_effectif" => "12.50",
                            "autre" => "0.00",
                            "avs_ac" => "0.00",
                            "total" => "12.50",
                        ],
                    ],
                ],
            ]);
    }

    /**
     * Un sapeur ayant demandé de cotiser à l'AVS/AC doit cotiser même si son montant
     * imposable est sous la franchise AVS, contrairement à un sapeur ne l'ayant pas demandé
     */
    public function testDecompteDeductionCotisationAvsSurDemande()
    {
        Sapeur::whereKey(1)->update(['cotisation_avs' => true]);

        Ecriture::insert([
            [
                "designation" => "test",
                "total" => 1000,
                "tarif" => 1000,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 1,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
            [
                "designation" => "test",
                "total" => 1000,
                "tarif" => 1000,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => 2,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ],
        ]);
        $ecritures = Ecriture::where('exercice_comptable_id', 2)->get();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "0.1055",
            'taux_ac' => "0.24",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $decompte = PaiementBusiness::creerDecompte($ecritures, 'test cotisation avs sur demande', 2, Carbon::today(), 1);
        $response = $this->json('GET', "api/v2/decomptes/" . $decompte['id']);

        $response
            ->assertStatus(200)
            ->assertJson([
                "data" => [
                    'paiements' => [
                        [
                            "sapeur_id" => 1,
                            "indemnite" => "1000.00",
                            "avs_ac" => "172.75",
                            "total" => "827.25",
                        ],
                        [
                            "sapeur_id" => 2,
                            "indemnite" => "1000.00",
                            "avs_ac" => "0.00",
                            "total" => "1000.00",
                        ],
                    ],
                ],
            ]);
    }

    /**
     * Les montants iso20022 sont arrondis aux 5 centimes (pas de troncature du centime)
     */
    public function testIso20022ArrondiCinqCentimes()
    {
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'iso20022 arrondi',
            'date' => '2025-01-31',
            'exercice_comptable_id' => 2,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 19.97,
        ]);
        DB::table('paiements')->insert([
            'decompte_id' => $decompteId,
            'sapeur_id' => 1,
            'solde' => 19.97,
            'indemnite' => 0,
            'frais_forfaitaire' => 0,
            'frais_effectif' => 0,
            'autre' => 0,
            'avs_ac' => 0,
            'total' => 19.97,
        ]);

        $xml = PaiementBusiness::iso20022PourDecompte($decompteId, 'SIS Test', 'CH51 0022 5225 9529 1301 C');

        $this->assertStringContainsString('19.95', $xml);
        $this->assertStringNotContainsString('19.96', $xml);
        $this->assertStringNotContainsString('19.97', $xml);
    }

    /**
     * Le fichier iso20022 annonce la version SPS en vigueur (2.3) et non celle de la librairie (2.0)
     */
    public function testIso20022VersionSps()
    {
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'iso20022 version sps',
            'date' => '2025-01-31',
            'exercice_comptable_id' => 2,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 20,
        ]);
        DB::table('paiements')->insert([
            'decompte_id' => $decompteId,
            'sapeur_id' => 1,
            'solde' => 20,
            'indemnite' => 0,
            'frais_forfaitaire' => 0,
            'frais_effectif' => 0,
            'autre' => 0,
            'avs_ac' => 0,
            'total' => 20,
        ]);

        $xml = PaiementBusiness::iso20022PourDecompte($decompteId, 'SIS Test', 'CH51 0022 5225 9529 1301 C');

        $this->assertStringContainsString('<ChanlTp>SPSV</ChanlTp><Id>0203</Id>', $xml);
        $this->assertStringNotContainsString('<Id>0200</Id>', $xml);
        // Banque du SIS déduite de son IBAN
        $this->assertMatchesRegularExpression('#<DbtrAgt><FinInstnId><ClrSysMmbId>.*<MmbId>225</MmbId></ClrSysMmbId></FinInstnId></DbtrAgt>#', $xml);
    }

    /**
     * Un IBAN de sapeur invalide doit lever une ArrayException explicite
     */
    public function testIso20022IbanSapeurInvalide()
    {
        DB::table('sapeurs')->where('id', 1)->update(['iban' => 'CH00INVALIDE']);

        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'iso20022 iban invalide',
            'date' => '2025-01-31',
            'exercice_comptable_id' => 2,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 10,
        ]);
        DB::table('paiements')->insert([
            'decompte_id' => $decompteId,
            'sapeur_id' => 1,
            'solde' => 10,
            'indemnite' => 0,
            'frais_forfaitaire' => 0,
            'frais_effectif' => 0,
            'autre' => 0,
            'avs_ac' => 0,
            'total' => 10,
        ]);

        $this->expectException(ArrayException::class);
        $this->expectExceptionMessage('invalides');

        PaiementBusiness::iso20022PourDecompte($decompteId, 'SIS Test', 'CH51 0022 5225 9529 1301 C');
    }

    /**
     * Les totaux d'un sapeur sont trouvés même avec des ids reçus en string (paramètres de route)
     */
    public function testTotauxPaiementsSapeurAvecIdsString()
    {
        $exerciceComptableId = DB::table('exercice_comptables')->insertGetId([
            'annee' => 2099,
            'designation' => 'test certificat',
            'debut' => '2099-01-01',
            'fin' => '2099-12-31',
            'boucle' => 0,
        ]);
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'test certificat',
            'date' => '2099-01-31',
            'exercice_comptable_id' => $exerciceComptableId,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 145,
        ]);
        DB::table('paiements')->insert([
            'decompte_id' => $decompteId,
            'sapeur_id' => 1,
            'solde' => 100,
            'indemnite' => 30,
            'frais_forfaitaire' => 0,
            'frais_effectif' => 20,
            'autre' => 0,
            'avs_ac' => 5,
            'total' => 145,
        ]);

        $total = PaiementBusiness::totauxPaiementsSapeur("$exerciceComptableId", "1");

        $this->assertEquals(100.0, $total['solde']);
        $this->assertEquals(30.0, $total['indemnite']);
        $this->assertEquals(5.0, $total['avs_ac']);
        $this->assertEquals(20.0, $total['frais_effectif']);
        $this->assertEquals(0.0, $total['frais_forfaitaire']);
    }

    /**
     * Décompte supprimé pendant l'impression (écritures lues juste avant la suppression) :
     * erreur métier plutôt qu'une exception sur un décompte null.
     */
    public function testImpressionDecompteSupprimeRetourneErreur()
    {
        // Etat vu entre la lecture des écritures et celle du décompte, impossible à créer sans
        // désactiver les clés étrangères
        Schema::disableForeignKeyConstraints();
        Ecriture::insert([
            "designation" => "test",
            "total" => 1,
            "tarif" => 1,
            "type_unite_id" => ImputationBusiness::UNITE_PIECE,
            "quantite" => 1,
            "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
            "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_SOLDE,
            "sapeur_id" => 1,
            "compte_id" => 1,
            "exercice_comptable_id" => 2,
            "ecriture_categorie_id" => 1,
            "decompte_id" => 999999,
        ]);
        Schema::enableForeignKeyConstraints();

        $response = $this->withHeaders(['Sis-Key' => 'test'])->json('GET', "api/v2/decomptes/999999/print-par-sapeur/1");

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Décompte introuvable');
    }

    public function testImpressionDecompteInexistantRetourneErreur()
    {
        $response = $this->withHeaders(['Sis-Key' => 'test'])->json('GET', "api/v2/decomptes/999999/print");

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Décompte introuvable');
    }

    public function testIso20022DecompteInexistantRetourneErreur()
    {
        $response = $this->withHeaders(['Sis-Key' => 'test'])->json('GET', "api/v2/decomptes/999999/iso20022");

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Décompte introuvable');
    }

    /**
     * Une erreur durant la génération des certificats doit être signalée, pas avalée
     */
    public function testCertificatSalaireSansDecompteRetourneErreur()
    {
        AvsParam::updateOrCreate([], [
            'taux_avs' => "1.0",
            'taux_ac' => "1.0",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);

        $response = $this->json('GET', "api/v2/exercices-comptable/99999/certificat-salaire");

        $response
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    /**
     * La génération groupée ne doit pas passer par un dossier partagé `tmp/{exerciceComptableId}` :
     * les ids sont identiques d'un SIS à l'autre, deux générations simultanées se mélangeraient.
     */
    public function testCertificatsSalaireNUtilisePasDeDossierPartageEntreSis()
    {
        if (trim((string) shell_exec('command -v pdftk')) === '') {
            $this->markTestSkipped('pdftk indisponible dans cet environnement');
        }
        // Binaire du PATH plutôt que PDFTK_BIN_PATH, propre à chaque environnement
        config(['pdftk.config' => []]);

        Storage::fake();

        AvsParam::updateOrCreate([], [
            'taux_avs' => "1.0",
            'taux_ac' => "1.0",
            'franchise_avs' => 2300,
            'franchise_imposition' => 5000,
            'franchise_imposition_cantonale' => 8000,
        ]);
        SisParam::updateOrCreate([], ['nom' => 'SIS Test', 'sapeur_id' => 1, 'localite_id' => 1]);

        $exerciceComptableId = DB::table('exercice_comptables')->insertGetId([
            'annee' => 2099,
            'designation' => 'test certificat',
            'debut' => '2099-01-01',
            'fin' => '2099-12-31',
            'boucle' => 0,
        ]);
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'test certificat',
            'date' => '2099-01-31',
            'exercice_comptable_id' => $exerciceComptableId,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 145,
        ]);
        DB::table('paiements')->insert([
            'decompte_id' => $decompteId,
            'sapeur_id' => 1,
            'solde' => 100,
            'indemnite' => 30,
            'frais_forfaitaire' => 0,
            'frais_effectif' => 20,
            'autre' => 0,
            'avs_ac' => 5,
            'total' => 145,
        ]);

        // Certificat en cours de génération par un autre SIS, pour le même id d'exercice et de sapeur
        $fichierAutreSis = "tmp/{$exerciceComptableId}/1.pdf";
        Storage::put($fichierAutreSis, 'certificat autre SIS');

        $response = $this->get("api/v2/exercices-comptable/{$exerciceComptableId}/certificat-salaire");

        $response->assertStatus(200)->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame('certificat autre SIS', Storage::get($fichierAutreSis));
    }

    /**
     * get iso20022
     *
     * @return void
     */
    public function testIso20022()
    {
        $decompteId = DB::table('decomptes')->insertGetId([
            'designation' => 'iso20022 test',
            'date' => '2025-01-31',
            'exercice_comptable_id' => 2,
            'deduction' => 0,
            'avs_total' => 0,
            'ac_total' => 0,
            'total' => 0,
        ]);

        SisParam::updateOrCreate([], [
            'nom' => "SIS Delémont",
            'iban' => 'CH51 0022 5225 9529 1301 C',
        ]);

        $response = $this->json('GET', "api/v2/decomptes/{$decompteId}/iso20022");
        // Décompte sans aucun montant positif à verser : rejeté (déjà le cas avant,
        // simplement masqué par la convention "tout en 200" désormais abandonnée).
        $response->assertStatus(422);
        $response->assertJsonStructure(['message']);
    }

    /**
     * Cotisations patronales (AF, formation professionnelle, frais d'administration AVS) d'un décompte
     */
    public function testDecompteCotisationsPatronales()
    {
        $this->parametresCotisationsPatronales();
        $this->insererIndemnites([1 => 10000, 2 => 1000]);

        $decompte = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test', 2, Carbon::today(), 1);

        $this->assertCotisationsPatronales(['275.00', '10.00', '26.50'], $decompte);
        // 9360 + 1000 versés + 1280 cotisations AVS/AC complètes + 311.50 cotisations patronales
        $this->assertEquals('11951.50', $decompte->fresh()->total);
        $cotisations = Ecriture::where('decompte_id', $decompte->id)
            ->whereNull('sapeur_id')
            ->where('designation', '!=', 'test - Côtisations AVS/AI/APG - AC')
            ->pluck('total', 'designation');
        $this->assertEquals([
            'test - Allocations familiales' => '275.00',
            'test - Formation professionnelle' => '10.00',
            "test - Frais d'administration AVS" => '26.50',
        ], $cotisations->all());
        // Rien ne change pour les sapeurs
        $this->assertEquals('640.00', $decompte->paiements()->where('sapeur_id', 1)->value('avs_ac'));

        PaiementBusiness::supprimerDecompte($decompte->id);
        $this->assertSame(0, Ecriture::whereNull('sapeur_id')->where('designation', 'like', 'test - %')->count());
    }

    /**
     * Un deuxième décompte ne compte les cotisations patronales que sur la part nouvellement soumise
     */
    public function testDecompteCotisationsPatronalesSurPartNouvellementSoumise()
    {
        $this->parametresCotisationsPatronales();
        // Le sapeur 2 reste sous la franchise AVS dans le premier décompte
        $this->insererIndemnites([1 => 10000, 2 => 2000]);
        $decompte1 = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 1', 2, Carbon::today(), 1);

        $this->insererIndemnites([1 => 2000, 2 => 1000]);
        $decompte2 = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 2', 2, Carbon::today(), 1);

        $this->assertCotisationsPatronales(['275.00', '10.00', '26.50'], $decompte1);
        // Base : 2000 (sapeur 1) + 3000 (le sapeur 2 franchit la franchise, toute l'année devient soumise)
        $this->assertCotisationsPatronales(['137.50', '5.00', '13.25'], $decompte2);
    }

    /**
     * Des taux saisis après un premier décompte : le suivant rattrape toute l'année, une seule fois
     */
    public function testDecompteRattrapeLesCotisationsPatronalesManquantes()
    {
        $this->parametresCotisationsPatronales();
        AvsParam::first()->update(['taux_af' => 0, 'taux_formation_professionnelle' => 0, 'taux_frais_administration' => 0]);
        $this->insererIndemnites([1 => 10000]);
        $decompte1 = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 1', 2, Carbon::today(), 1);

        $this->parametresCotisationsPatronales();
        $this->insererIndemnites([1 => 2000]);
        $decompte2 = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 2', 2, Carbon::today(), 1);
        $this->insererIndemnites([1 => 1000]);
        $decompte3 = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 3', 2, Carbon::today(), 1);

        $this->assertCotisationsPatronales(['0.00', '0.00', '0.00'], $decompte1);
        // Base : 12000, dont 10000 du premier décompte
        $this->assertCotisationsPatronales(['330.00', '12.00', '31.80'], $decompte2);
        $this->assertCotisationsPatronales(['27.50', '1.00', '2.65'], $decompte3);
    }

    /**
     * Une correction négative rend les cotisations AVS/AC et patronales
     */
    public function testDecompteCorrectionRendLesCotisations()
    {
        $this->parametresCotisationsPatronales();
        $this->insererIndemnites([1 => 10000]);
        PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 1', 2, Carbon::today(), 1);

        $this->insererIndemnites([1 => -10000]);
        $correction = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test 2', 2, Carbon::today(), 1);

        $this->assertCotisationsPatronales(['-275.00', '-10.00', '-26.50'], $correction);
        // 10000 - 640 de retenue AVS/AC : seul le net versé est à réclamer
        $paiement = $correction->paiements()->where('sapeur_id', 1)->first();
        $this->assertEquals([-640, -9360], [$paiement->avs_ac, $paiement->total]);
        $this->assertEquals(0, Ecriture::where('exercice_comptable_id', 2)->where('module', ImputationBusiness::ECRITURE_MODULE_AVS)->sum('total'));
    }

    /**
     * Sans taux configurés ou sans déductions, aucune cotisation patronale
     */
    public function testDecompteSansCotisationsPatronales()
    {
        AvsParam::updateOrCreate([], [
            'taux_avs' => '0.106',
            'taux_ac' => '0.022',
            'franchise_avs' => 2500,
            'franchise_imposition' => 5400,
            'franchise_imposition_cantonale' => 8000,
            'taux_af' => 0,
            'taux_formation_professionnelle' => 0,
            'taux_frais_administration' => 0,
        ]);
        $this->insererIndemnites([1 => 10000, 2 => 1000]);
        $decompte = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test', 2, Carbon::today(), 1);

        $this->assertCotisationsPatronales(['0.00', '0.00', '0.00'], $decompte);
        // Seule l'écriture des cotisations AVS/AC complètes
        $this->assertSame(1, Ecriture::where('decompte_id', $decompte->id)->whereNull('sapeur_id')->count());

        $this->parametresCotisationsPatronales();
        $this->insererIndemnites([1 => 1000]);
        $decompteSansDeduction = PaiementBusiness::creerDecompte(Ecriture::where('exercice_comptable_id', 2)->get(), 'test', 2, Carbon::today(), 0);

        $this->assertCotisationsPatronales(['0.00', '0.00', '0.00'], $decompteSansDeduction);
        $this->assertSame(0, Ecriture::where('decompte_id', $decompteSansDeduction->id)->whereNull('sapeur_id')->count());
    }

    /**
     * @param array<int, string> $expected allocations familiales, formation professionnelle, frais d'administration AVS
     */
    private function assertCotisationsPatronales(array $expected, Decompte $decompte): void
    {
        $decompte = $decompte->fresh();
        $this->assertSame($expected, [$decompte->af_total, $decompte->formation_professionnelle_total, $decompte->frais_administration_avs_total]);
    }

    private function parametresCotisationsPatronales(): void
    {
        AvsParam::updateOrCreate([], [
            'taux_avs' => '0.106',
            'taux_ac' => '0.022',
            'franchise_avs' => 2500,
            'franchise_imposition' => 5400,
            'franchise_imposition_cantonale' => 8000,
            'taux_af' => '0.0275',
            'taux_formation_professionnelle' => '0.001',
            'taux_frais_administration' => '0.025',
        ]);
    }

    /**
     * @param array<int, int> $amounts montant de l'indemnité par id de sapeur
     */
    private function insererIndemnites(array $amounts): void
    {
        foreach ($amounts as $sapeurId => $amount) {
            Ecriture::insert([
                "designation" => "test",
                "total" => $amount,
                "tarif" => $amount,
                "type_unite_id" => ImputationBusiness::UNITE_PIECE,
                "quantite" => 1,
                "sapeur_id" => $sapeurId,
                "compte_id" => 1,
                "type" => ImputationBusiness::ECRITURE_CATEGORIE_IMPOSITION_INDEMNITE,
                "module" => ImputationBusiness::ECRITURE_MODULE_DIVERS,
                "exercice_comptable_id" => 2,
                "ecriture_categorie_id" => 1,
            ]);
        }
    }
}
