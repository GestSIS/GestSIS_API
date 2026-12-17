<?php

namespace Database\Factories;

use App\Models\Facture;
use App\Models\FactureRappel;
use Illuminate\Database\Eloquent\Factories\Factory;

class FactureRappelFactory extends Factory
{
    protected $model = FactureRappel::class;

    public function definition(): array
    {
        return [
            'facture_id' => Facture::factory(),
            'date' => '2026-02-15',
            'delai' => 10,
            'frais' => 0,
        ];
    }
}
