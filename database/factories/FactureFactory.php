<?php

namespace Database\Factories;

use App\Models\Compte;
use App\Models\Facture;
use App\Models\Intervention;
use Illuminate\Database\Eloquent\Factories\Factory;

class FactureFactory extends Factory
{
    protected $model = Facture::class;

    public function definition(): array
    {
        return [
            'numero' => $this->faker->unique()->numerify('TEST-####'),
            'intervention_id' => Intervention::factory(),
            'total' => 400,
            'statut' => 0,
            'debiteur' => $this->faker->name() . "\n" . $this->faker->address(),
            'compte_id' => Compte::where('produit', true)->value('id'),
            'date_emission' => '2026-01-01',
            'date_echeance' => '2026-01-31',
        ];
    }
}
