<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\FactureBusiness;
use App\Models\ExerciceComptable;
use App\Models\Facture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FactureController extends Controller
{
    /**
     * Factures émises pendant un exercice comptable, et celles des autres exercices encore à
     * traiter (à comptabiliser ou à payer), avec leurs rappels.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'exercice_comptable_id' => 'required|integer|exists:exercice_comptables,id',
        ]);

        $exercice = ExerciceComptable::findOrFail($data['exercice_comptable_id']);

        $factures = Facture::with(['rappels', 'intervention:id,date_debut,objet,lieu'])
            ->whereBetween('date_emission', [$exercice->debut, $exercice->fin])
            ->orWhereIn('statut', [
                FactureBusiness::STATUT_EMISE,
                FactureBusiness::STATUT_COMPTABILISEE,
                FactureBusiness::STATUT_PAYEE,
            ])
            ->orderByDesc('date_emission')
            ->orderByDesc('numero')
            ->get();

        return response()->json(['data' => $factures]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => Facture::avecDetail()->findOrFail($id)]);
    }

    /**
     * Supprime une facture pas encore comptabilisée, pour corriger la préparation et
     * l'émettre de nouveau.
     */
    public function destroy(int $id): JsonResponse
    {
        FactureBusiness::supprimer($id);

        return response()->json(null, 204);
    }

    public function print(Request $request, int $id): Response
    {
        return FactureBusiness::impression($id, $request->header('Sis-Key'));
    }
}
