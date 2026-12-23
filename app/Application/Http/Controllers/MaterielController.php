<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\InterventionParamBusiness;
use App\Models\Materiel;

class MaterielController extends Controller
{
    public function index()
    {
        $materiels = Materiel::all();

        return response()->json(['data' => $materiels]);
    }

    public function destroy($id)
    {
        InterventionParamBusiness::supprimerMateriel($id);
        return response()->json(null, 204);
    }
}
