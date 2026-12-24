<?php

namespace Tests\Unit;

use App\Support\Telephone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelephoneFormatTest extends TestCase
{
    #[DataProvider('numeros')]
    public function testFormat(string $numero, string $expected): void
    {
        $this->assertSame($expected, Telephone::format($numero));
        // Le cron repasse chaque jour sur les mêmes valeurs
        $this->assertSame($expected, Telephone::format($expected));
    }

    public static function numeros(): array
    {
        return [
            'national' => ['0791234567', '+41 79 123 45 67'],
            'ponctué' => [' 079/123.45-67 ', '+41 79 123 45 67'],
            'indicatif 0041' => ['0041 79 123 45 67', '+41 79 123 45 67'],
            'zéro entre parenthèses' => ['+41 (0)79 123 45 67', '+41 79 123 45 67'],
            'déjà formaté' => ['+41 79 123 45 67', '+41 79 123 45 67'],
            'étranger' => ['0033 6 12 34 56 78', '+33612345678'],
            'numéro court' => ['118', '118'],
            'incomplet' => ['079 123 45', '079 123 45'],
            'avec du texte' => ['079 123 45 67 (bureau)', '079 123 45 67 (bureau)'],
            'deux numéros' => ['079 123 45 67 / 032 123 45 67', '079 123 45 67 / 032 123 45 67'],
            'vide' => ['', ''],
        ];
    }
}
