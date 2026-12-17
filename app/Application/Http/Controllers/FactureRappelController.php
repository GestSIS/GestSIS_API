<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\FactureBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FactureRappelController extends Controller
{
    public function store(Request $request, int $factureId): JsonResponse
    {
        $data = $request->validate([
            'date' => 'required|date',
            'delai' => 'required|integer|min:1|max:365',
            'frais' => 'required|numeric|min:0|max:999999.99',
        ]);

        return response()->json(['data' => FactureBusiness::ajouterRappel($factureId, $data)], 201);
    }

    /**
     * Seul le dernier rappel peut être supprimé.
     */
    public function destroy(int $factureId, int $id): JsonResponse
    {
        FactureBusiness::supprimerRappel($factureId, $id);

        return response()->json(null, 204);
    }

    public function print(Request $request, int $factureId, int $id): Response
    {
        return FactureBusiness::impressionRappel($factureId, $id, $request->header('Sis-Key'));
    }
}
