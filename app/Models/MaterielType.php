<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaterielType extends Model
{
    use HasFactory;

    protected $fillable = [
        'designation',
        'materiel_categorie_id',
        'type',
        'est_emplacement',
        'est_numerote',
        'est_attribuable',
        'est_taillee',
        'a_batterie',
        'prix',
        'fournisseur',
        'numero_fournisseur',
        'reparateur',
        'a_controller',
        'remarque',
        'tri',
        'prefix',
        'est_perimable',
        'statut',
        'disponible_intervention',
        'a_heures_utilisation',
    ];
    protected function casts(): array
    {
        return [
            'materiel_categorie_id' => 'integer',
            'fonction_id' => 'integer',
            'type' => 'integer',
            'est_emplacement' => 'boolean',
            'est_numerote' => 'boolean',
            'est_attribuable' => 'boolean',
            'est_taillee' => 'boolean',
            'a_batterie' => 'boolean',
            'a_controller' => 'boolean',
            'est_perimable' => 'boolean',
            'statut' => 'boolean',
            'disponible_intervention' => 'boolean',
            'a_heures_utilisation' => 'boolean',
        ];
    }

    public function batterie()
    {
        return $this->belongsTo(MaterielTypeBatterie::class, 'id');
    }

    public function tuyau()
    {
        return $this->belongsTo(MaterielTypeTuyau::class, 'id');
    }
}
