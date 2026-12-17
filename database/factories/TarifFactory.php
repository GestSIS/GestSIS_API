<?php

namespace Database\Factories;

use App\Models\Tarif;
use App\Models\TarifGrille;
use Illuminate\Database\Eloquent\Factories\Factory;

class TarifFactory extends Factory
{
    protected $model = Tarif::class;

    public function definition(): array
    {
        return [
            'tarif_grille_id' => TarifGrille::factory(),
            'section' => 2,
            'designation' => $this->faker->word(),
            'tri' => 0,
            'actif' => true,
        ];
    }
}
