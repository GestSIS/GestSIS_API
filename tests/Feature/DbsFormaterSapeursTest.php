<?php

namespace Tests\Feature;

use App\Models\Sapeur;
use App\Models\SapeurTelephone;
use App\Support\Sis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La commande bascule la connexion par défaut sur `db_<sis>` : les données du
 * test sont créées sur `db_test`, aussi annulée en fin de test (cf. CloneSapeurTest).
 */
class DbsFormaterSapeursTest extends TestCase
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

    #[DataProvider('valeurs')]
    public function testMetEnForme(array $before, array $expected): void
    {
        $sapeur = Sapeur::factory()->create(['iban' => $before[0], 'no_avs' => $before[1], 'updated_at' => '2020-01-01 00:00:00']);
        $telephone = SapeurTelephone::factory()->create(['sapeur_id' => $sapeur->id, 'numero' => $before[2]]);

        $this->artisan('dbs:formater-sapeurs')->assertSuccessful();

        $sapeur->refresh();
        $this->assertSame($expected, [$sapeur->iban, $sapeur->no_avs, $telephone->fresh()->numero]);
        $this->assertSame('2020-01-01 00:00:00', $sapeur->updated_at->toDateTimeString());
    }

    public static function valeurs(): array
    {
        $invalid = ['CH9300762011623852958', '7561234567898', '079 123 45'];

        return [
            'valides' => [
                ['ch9300762011623852957', '7561234567897', '0791234567'],
                ['CH93 0076 2011 6238 5295 7', '756.1234.5678.97', '+41 79 123 45 67'],
            ],
            'invalides, inchangées' => [$invalid, $invalid],
            'AVS avec texte, IBAN vide' => [
                ['', '756.1234.5678.97 (à vérifier)', '079 123 45 67 (bureau)'],
                ['', '756.1234.5678.97 (à vérifier)', '079 123 45 67 (bureau)'],
            ],
        ];
    }
}
