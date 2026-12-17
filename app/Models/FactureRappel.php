<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rappel d'une facture. Le délai (en jours) part de la date du rappel, les frais s'ajoutent au montant dû.
 */
class FactureRappel extends Model
{
    use HasFactory;

    protected $fillable = [
        'facture_id',
        'date',
        'delai',
        'frais',
    ];

    protected function casts(): array
    {
        return [
            'facture_id' => 'integer',
            'date' => 'date:Y-m-d',
            'delai' => 'integer',
            'frais' => 'decimal:2',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }
}
