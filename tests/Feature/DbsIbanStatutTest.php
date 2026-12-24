<?php

namespace Tests\Feature;

use App\Domaine\Business\SapeurBusiness;
use App\Models\Sapeur;
use App\Support\Sis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La commande bascule la connexion par défaut sur `db_<sis>` : les données du
 * test sont créées sur `db_test`, aussi annulée en fin de test (cf. CloneSapeurTest).
 */
class DbsIbanStatutTest extends TestCase
{
    use DatabaseTransactions;

    private const SIS = 'test';

    protected $connectionsToTransact = ['testing', 'db_' . self::SIS];

    protected function setUp(): void
    {
        parent::setUp();
        // La commande parcourt tous les SIS : on la limite à la base annulée en fin de test
        Config::set('database.dbs', [self::SIS]);
        Sis::use(self::SIS);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', 'testing');
        parent::tearDown();
    }

    #[DataProvider('ibans')]
    public function testMetAJourLeStatut(string $iban, int $before, int $expected): void
    {
        $sapeur = Sapeur::factory()->create(['iban' => $iban, 'iban_statut' => $before, 'updated_at' => '2020-01-01 00:00:00']);

        $this->artisan('dbs:iban-statut')->assertSuccessful();

        $sapeur->refresh();
        $this->assertSame($expected, $sapeur->iban_statut);
        $this->assertSame('2020-01-01 00:00:00', $sapeur->updated_at->toDateTimeString());
    }

    #[DataProvider('statuts')]
    public function testIgnoreLesInactifs(int $statutSapeur, int $statutCivil, int $expected): void
    {
        $sapeur = Sapeur::factory()->create(['iban' => '', 'iban_statut' => 1, 'statut_sapeur' => $statutSapeur, 'statut_civil' => $statutCivil]);

        $this->artisan('dbs:iban-statut')->assertSuccessful();

        $this->assertSame($expected, $sapeur->refresh()->iban_statut);
    }

    public static function statuts(): array
    {
        return [
            'sapeur actif' => [SapeurBusiness::STATUT_ACTIF, SapeurBusiness::STATUT_JAMAIS, 0],
            'ancien sapeur, civil actif' => [SapeurBusiness::STATUT_INACTIF, SapeurBusiness::STATUT_ACTIF, 0],
            'recrue' => [SapeurBusiness::STATUT_JAMAIS, SapeurBusiness::STATUT_JAMAIS, 0],
            'ancien sapeur' => [SapeurBusiness::STATUT_INACTIF, SapeurBusiness::STATUT_JAMAIS, 1],
            'ancien civil' => [SapeurBusiness::STATUT_JAMAIS, SapeurBusiness::STATUT_INACTIF, 1],
        ];
    }

    public static function ibans(): array
    {
        return [
            'valide' => ['CH9300762011623852957', 0, 1],
            'valide avec espaces' => ['CH93 0076 2011 6238 5295 7', 0, 1],
            'clé de contrôle erronée' => ['CH9300762011623852958', 1, 0],
            'texte quelconque' => ['à demander', 1, 0],
            'vide' => ['', 1, 0],
            'espaces seulement' => ['  ', 1, 0],
        ];
    }
}
