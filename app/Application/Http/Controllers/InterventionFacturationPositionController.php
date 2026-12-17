<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\InterventionFacturationBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Positions ajoutées à la main dans la préparation : tarif divers, position libre, rabais
 * (prix négatif) ou information sans montant.
 */
class InterventionFacturationPositionController extends Controller
{
    /**
     * Ajoute une ou plusieurs positions (un tarif à plusieurs prix en donne une par prix).
     */
    public function store(Request $request, int $interventionId): JsonResponse
    {
        $data = $request->validate([
            'positions' => 'required|array',
            'positions.*.titre' => 'nullable|string|max:255',
            'positions.*.designation' => 'required|string|max:255',
            'positions.*.complement' => 'nullable|string|max:1000',
            'positions.*.information' => 'required|boolean',
            'positions.*.quantite' => 'exclude_if:positions.*.information,true|required|numeric|gt:0|max:999999.99',
            'positions.*.type_unite_id' => 'exclude_if:positions.*.information,true|required|integer|exists:type_unites,id',
            'positions.*.prix' => 'exclude_if:positions.*.information,true|required|numeric|between:-999999.99,999999.99',
        ]);

        $positions = InterventionFacturationBusiness::ajouterPositions($interventionId, $data['positions']);

        return response()->json(['data' => $positions], 201);
    }

    /**
     * Une information n'a ni quantité, ni unité, ni prix : ils sont remis à null.
     */
    public function update(Request $request, int $interventionId, int $id): JsonResponse
    {
        $data = $request->validate([
            'titre' => 'nullable|string|max:255',
            'designation' => 'required|string|max:255',
            'complement' => 'nullable|string|max:1000',
            'information' => 'required|boolean',
            'quantite' => 'exclude_if:information,true|required|numeric|gt:0|max:999999.99',
            'type_unite_id' => 'exclude_if:information,true|required|integer|exists:type_unites,id',
            'prix' => 'exclude_if:information,true|required|numeric|between:-999999.99,999999.99',
        ]);
        $data += ['titre' => null, 'complement' => null, 'quantite' => null, 'type_unite_id' => null, 'prix' => null];

        $position = InterventionFacturationBusiness::modifierPosition($interventionId, $id, $data);

        return response()->json(['data' => $position]);
    }

    public function destroy(int $interventionId, int $id): JsonResponse
    {
        InterventionFacturationBusiness::supprimerPosition($interventionId, $id);

        return response()->json(null, 204);
    }

    public function telechargerJustificatif(int $interventionId, int $id): Response
    {
        return InterventionFacturationBusiness::telechargerJustificatif($interventionId, $id);
    }

    /**
     * Ajoute ou remplace le justificatif de la position.
     */
    public function ajouterJustificatif(Request $request, int $interventionId, int $id): JsonResponse
    {
        $request->validate(['justificatif_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240']);

        $position = InterventionFacturationBusiness::ajouterJustificatif(
            $interventionId,
            $id,
            $request->file('justificatif_file'),
            $request->header('Sis-Key'),
        );

        return response()->json(['data' => $position], 201);
    }

    public function supprimerJustificatif(int $interventionId, int $id): JsonResponse
    {
        InterventionFacturationBusiness::supprimerJustificatif($interventionId, $id);

        return response()->json(null, 204);
    }
}
