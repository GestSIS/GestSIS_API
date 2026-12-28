<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\StatistiqueBusiness;
use Illuminate\Http\Request;

class FormulaireEcaController extends Controller
{
    public function show(Request $request, int $exerciceComptableId)
    {
        return StatistiqueBusiness::formulaireEca($exerciceComptableId, $request->header('Sis-Key'));
    }
}
