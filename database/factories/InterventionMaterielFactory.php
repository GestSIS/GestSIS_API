<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\InterventionMateriel;
use App\Models\MaterielType;

class InterventionMaterielFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = InterventionMateriel::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'intervention_id' => 1,
            'quantite' => $this->faker->numberBetween(1, 12),
            'materiel_type_id' => MaterielType::factory(),
        ];
    }

    /**
     * Ligne rattachée à un type de matériel existant.
     */
    public function pourType(MaterielType $type): static
    {
        return $this->state(['materiel_type_id' => $type->id]);
    }
}
