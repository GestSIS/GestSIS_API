<?php

namespace Database\Factories;

use App\Models\TarifGrille;
use Illuminate\Database\Eloquent\Factories\Factory;

class TarifGrilleFactory extends Factory
{
    protected $model = TarifGrille::class;

    public function definition(): array
    {
        return [
            'designation' => 'Grille ' . $this->faker->word(),
            'actif' => true,
        ];
    }
}
