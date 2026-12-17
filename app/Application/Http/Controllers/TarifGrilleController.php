<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\TarifBusiness;
use App\Models\TarifGrille;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TarifGrilleController extends Controller
{
    /**
     * Toutes les grilles, avec leurs tarifs et composantes.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => TarifGrille::with('tarifs.composantes')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $grille = TarifBusiness::ajouterGrille($this->validateGrille($request));

        return response()->json(['data' => $grille->load('tarifs.composantes')], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $grille = TarifBusiness::modifierGrille($id, $this->validateGrille($request));

        return response()->json(['data' => $grille->load('tarifs.composantes')]);
    }

    /**
     * Supprime une grille et ses tarifs, si aucune intervention ne l'utilise.
     */
    public function destroy(int $id): JsonResponse
    {
        TarifBusiness::supprimerGrille($id);

        return response()->json(null, 204);
    }

    /**
     * Copie une grille et ses tarifs, pour préparer une nouvelle édition d'un barème.
     */
    public function dupliquer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['designation' => 'required|string|max:255']);

        $grille = TarifBusiness::dupliquerGrille($id, $data['designation']);

        return response()->json(['data' => $grille->load('tarifs.composantes')], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateGrille(Request $request): array
    {
        return $request->validate([
            'designation' => 'required|string|max:255',
            'actif' => 'required|boolean',
        ]);
    }
}
