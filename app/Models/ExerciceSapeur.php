<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExerciceSapeur extends Model
{
    // Motif personnel de l'excuse : réservé à la saisie des présences et à la validation
    public const PRIVATE_FIELDS = ['remarque', 'justification', 'justificatif_filename'];

    protected $table = 'exercice_sapeur';
    protected $fillable = [
        'sapeur_id',
        'exercice_id',
        'convoque',
        'present',
        'absent',
        'remplace',
        'excuse_type_id',
        'excuse_statut',
        'date_excuse',
        'date_validation',
        'justificatif_path',
        'justificatif_filename',
        'remarque',
        'justification'
    ];
    protected function casts(): array
    {
        return [
            'sapeur_id' => 'integer',
            'exercice_id' => 'integer',
            'present' => 'integer',
            'absent' => 'integer',
            'convoque' => 'integer',
            'remplace' => 'integer',
            'excuse_type_id' => 'integer',
            'excuse_statut' => 'integer',
            'date_excuse' => 'datetime'
        ];
    }

    use HasFactory;

    public function exercice()
    {
        return $this->belongsTo(Exercice::class);
    }
}
