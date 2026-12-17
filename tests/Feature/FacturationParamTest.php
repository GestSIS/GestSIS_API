<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Models\EcritureCategorie;
use App\Models\FacturationParam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class FacturationParamTest extends TestCase
{
    use DatabaseTransactions;

    public function testStoreKeepsASingleRow(): void
    {
        $params = [
            'montant_forfait' => 400,
            'delai_paiement' => 30,
            'tarif_grille_id' => null,
            'compte_id' => Compte::where('produit', true)->value('id'),
            'ecriture_categorie_id' => EcritureCategorie::value('id'),
        ];

        $this->json('POST', '/api/v2/facturation-param', $params, ['Sis-Key' => 1])->assertStatus(201);
        $this->json('POST', '/api/v2/facturation-param', ['delai_paiement' => 20] + $params, ['Sis-Key' => 1])->assertStatus(201);

        $this->assertSame(1, FacturationParam::count());
        $this->json('GET', '/api/v2/facturation-param', [], ['Sis-Key' => 1])
            ->assertStatus(200)
            ->assertJsonPath('data.delai_paiement', 20);
    }
}
