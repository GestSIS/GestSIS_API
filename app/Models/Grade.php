<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Grade extends Model
{
    use HasFactory;

    // Groupes de grades
    public const GROUPE_OFFICIER = 1;
    public const GROUPE_SOUS_OFFICIER = 2;
    public const GROUPE_SAPEUR = 3;
    public const GROUPE_INSTRUCTEUR = 4;

    protected $fillable = ['designation', 'abreviation', 'groupe', 'tri'];
    protected function casts(): array
    {
        return [
            'tri' => 'integer',
            'groupe' => 'integer',
        ];
    }
}
