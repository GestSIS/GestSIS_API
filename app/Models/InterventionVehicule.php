<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterventionVehicule extends Model
{
    protected $table = 'intervention_vehicule';
    protected $fillable = ['intervention_id', 'vehicule_id', 'heures_engagement', 'km'];
    protected function casts(): array
    {
        return [
            'intervention_id' => 'integer',
            'vehicule_id' => 'integer',
            'heures_engagement' => 'decimal:2',
            'km' => 'decimal:1',
            'tarif_id' => 'integer',
            'facturation_base' => 'integer',
            'facturation_heures' => 'integer',
            'facturation_km' => 'integer',
        ];
    }

    public function vehicule()
    {
        return $this->belongsTo(Article::class, 'vehicule_id');
    }

    public function tarif()
    {
        return $this->belongsTo(Tarif::class);
    }
}
