<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsNumero extends Model
{

    protected $fillable = [
        'numero',
        'transaction_reference',
        'date_annulation',
        'sapeur_id',
        'sms_id'
    ];
    protected function casts(): array
    {
        return [
            'date_annulation' => 'datetime',
            'sapeur_id' => 'integer',
            'sms_id' => 'integer'
        ];
    }

    public function sms()
    {
        return $this->belongsTo(Sms::class);
    }

    public function sapeur()
    {
        return $this->belongsTo(Sapeur::class);
    }
}
