<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\FacturationParamBusiness;
use App\Models\FacturationParam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacturationParamController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => FacturationParam::first()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'montant_forfait' => 'required|numeric|min:0|max:999999.99',
            'delai_paiement' => 'required|integer|min:0|max:365',
            'tarif_grille_id' => 'present|nullable|integer|exists:tarif_grilles,id',
            'compte_id' => 'required|integer|exists:comptes,id,produit,1',
            'ecriture_categorie_id' => 'required|integer|exists:ecriture_categories,id',
        ]);

        $params = FacturationParamBusiness::updateParams($data);

        return response()->json(['data' => $params], 201);
    }
}
