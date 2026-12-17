<?php

namespace Database\Factories;

use App\Models\Compte;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\TarifGrille;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterventionFacturationFactory extends Factory
{
    protected $model = InterventionFacturation::class;

    public function definition(): array
    {
        return [
            'intervention_id' => Intervention::factory(),
            'forfait' => false,
            'tarif_grille_id' => TarifGrille::factory(),
            'debiteur' => $this->faker->name() . "\n" . $this->faker->address(),
            'compte_id' => Compte::where('produit', true)->value('id'),
            'delai_paiement' => 30,
        ];
    }

    public function forfait(): static
    {
        return $this->state([
            'forfait' => true,
            'montant_forfait' => 400,
            'designation_forfait' => 'Forfait intervention',
            'tarif_grille_id' => null,
        ]);
    }
}
