<?php

namespace App\Application\Http\Controllers;

use App\Models\Facture;
use Illuminate\Http\JsonResponse;

class InterventionFacturesController extends Controller
{
    /**
     * Factures d'une intervention avec leurs lignes et leurs rappels : vide tant que rien n'est émis.
     */
    public function index(int $interventionId): JsonResponse
    {
        $factures = Facture::with(['lignes', 'rappels'])->where('intervention_id', $interventionId)->get();

        return response()->json(['data' => $factures]);
    }
}
