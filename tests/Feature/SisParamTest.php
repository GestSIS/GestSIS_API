<?php

namespace Tests\Feature;

use App\Models\SisParam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SisParamTest extends TestCase
{
    use DatabaseTransactions;

    #[DataProvider('ibans')]
    public function testStoreValidatesIban(string $iban, int $status): void
    {
        $response = $this->json('POST', '/api/v2/sis-param', [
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
        ], ['Sis-Key' => 1]);

        $response->assertStatus($status);
        if ($status === 201) {
            $this->assertSame($iban, SisParam::first()->iban);
        } else {
            $response->assertJsonValidationErrorFor('iban');
        }
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function ibans(): array
    {
        return [
            'avec espaces' => ['CH93 0076 2011 6238 5295 7', 201],
            'sans espaces' => ['CH9300762011623852957', 201],
            'avec des lettres' => ['LI21 0881 0000 2324 013A A', 201],
            'clé fausse' => ['CH93 0076 2011 6238 5295 8', 422],
            'trop court' => ['CH56 8080 8012 1231 12', 422],
            'étranger' => ['FR14 2004 1010 0505 0001 3M02 606', 422],
            'QR-IBAN' => ['CH44 3199 9123 0008 8901 2', 422],
        ];
    }
}
