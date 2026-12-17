<?php

namespace Database\Factories;

use App\Models\Facture;
use App\Models\FactureLigne;
use Illuminate\Database\Eloquent\Factories\Factory;

class FactureLigneFactory extends Factory
{
    protected $model = FactureLigne::class;

    public function definition(): array
    {
        return [
            'facture_id' => Facture::factory(),
            'tri' => 0,
            'section' => -1,
            'designation' => 'Forfait intervention',
            'quantite' => 1,
            'type_unite_id' => 6,
            'prix' => 400,
            'total' => 400,
            'facturation' => 1,
        ];
    }
}
