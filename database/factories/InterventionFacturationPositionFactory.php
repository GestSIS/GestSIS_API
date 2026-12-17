<?php

namespace Database\Factories;

use App\Models\InterventionFacturation;
use App\Models\InterventionFacturationPosition;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterventionFacturationPositionFactory extends Factory
{
    protected $model = InterventionFacturationPosition::class;

    public function definition(): array
    {
        return [
            'intervention_facturation_id' => InterventionFacturation::factory(),
            'designation' => $this->faker->word(),
            'information' => false,
            'quantite' => 1,
            'type_unite_id' => 1,
            'prix' => 20,
        ];
    }

    public function information(): static
    {
        return $this->state(['information' => true, 'quantite' => null, 'type_unite_id' => null, 'prix' => null]);
    }
}
