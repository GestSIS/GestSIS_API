<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\TarifBusiness;
use App\Models\TarifGrille;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tarifs d'une grille, enregistrés avec leurs composantes.
 */
class TarifController extends Controller
{
    public function store(Request $request, int $grilleId): JsonResponse
    {
        $tarif = TarifBusiness::ajouterTarif($grilleId, $this->validateTarif($request));

        return response()->json(['data' => $tarif->load('composantes')], 201);
    }

    public function update(Request $request, int $grilleId, int $id): JsonResponse
    {
        $tarif = TarifBusiness::modifierTarif($grilleId, $id, $this->validateTarif($request));

        return response()->json(['data' => $tarif->load('composantes')]);
    }

    /**
     * Déplace le tarif dans sa section et renvoie tous les tarifs de la grille, car d'autres sont décalés.
     */
    public function updateTri(Request $request, int $grilleId, int $id): JsonResponse
    {
        $data = $request->validate(['tri' => 'required|integer|min:0']);

        TarifBusiness::deplacerTarif($grilleId, $id, $data['tri']);

        return response()->json(['data' => TarifGrille::findOrFail($grilleId)->tarifs()->with('composantes')->get()]);
    }

    public function destroy(int $grilleId, int $id): JsonResponse
    {
        TarifBusiness::supprimerTarif($grilleId, $id);

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTarif(Request $request): array
    {
        return $request->validate([
            // 0 = divers, 1 = personnel, 2 = véhicule, 3 = matériel, 4 = travail
            'section' => 'required|integer|between:0,4',
            'designation' => 'required|string|max:255',
            'actif' => 'required|boolean',
            'composantes' => 'required|array|min:1',
            'composantes.*.designation' => 'required|string|max:255',
            'composantes.*.prix' => 'required|numeric|min:0|max:999999.99',
            'composantes.*.type_unite_id' => 'required|integer|distinct|exists:type_unites,id',
            'composantes.*.tri' => 'required|integer|min:0',
        ]);
    }
}
