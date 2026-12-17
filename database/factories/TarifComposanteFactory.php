<?php

namespace Database\Factories;

use App\Models\Tarif;
use App\Models\TarifComposante;
use Illuminate\Database\Eloquent\Factories\Factory;

class TarifComposanteFactory extends Factory
{
    protected $model = TarifComposante::class;

    public function definition(): array
    {
        return [
            'tarif_id' => Tarif::factory(),
            'designation' => 'Par heure',
            'prix' => 50,
            'type_unite_id' => 2,
            'tri' => 0,
        ];
    }
}
