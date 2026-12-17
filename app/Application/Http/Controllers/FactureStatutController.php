<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\FactureBusiness;
use App\Models\Facture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Étapes d'une facture émise, chacune réversible tant que la suivante n'est pas faite :
 * comptabilisation, paiement, comptabilisation du paiement. Une facture émise peut aussi être
 * annulée. Chaque action renvoie la facture complète à jour.
 */
class FactureStatutController extends Controller
{
    public function annuler(Request $request, int $id): JsonResponse
    {
        FactureBusiness::annuler($id, $this->validateDate($request));

        return $this->facture($id);
    }

    public function retablir(int $id): JsonResponse
    {
        FactureBusiness::retablir($id);

        return $this->facture($id);
    }

    /**
     * Crée l'écriture de la facture.
     */
    public function comptabiliser(Request $request, int $id): JsonResponse
    {
        FactureBusiness::comptabiliser($id, $this->validateDate($request));

        return $this->facture($id);
    }

    /**
     * Supprime l'écriture de la facture.
     */
    public function annulerComptabilisation(int $id): JsonResponse
    {
        FactureBusiness::annulerComptabilisation($id);

        return $this->facture($id);
    }

    public function payer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'date_paiement' => 'required|date',
            'montant_paiement' => 'required|numeric|gt:0|max:999999.99',
            'reference_paiement' => 'nullable|string|max:255',
        ]);

        FactureBusiness::payer($id, $data);

        return $this->facture($id);
    }

    public function annulerPaiement(int $id): JsonResponse
    {
        FactureBusiness::annulerPaiement($id);

        return $this->facture($id);
    }

    /**
     * Ne crée pas d'écriture : la recette est déjà comptée par celle de la facture.
     */
    public function comptabiliserPaiement(Request $request, int $id): JsonResponse
    {
        FactureBusiness::comptabiliserPaiement($id, $this->validateDate($request));

        return $this->facture($id);
    }

    public function annulerComptabilisationPaiement(int $id): JsonResponse
    {
        FactureBusiness::annulerComptabilisationPaiement($id);

        return $this->facture($id);
    }

    private function facture(int $id): JsonResponse
    {
        return response()->json(['data' => Facture::avecDetail()->findOrFail($id)]);
    }

    private function validateDate(Request $request): string
    {
        return $request->validate(['date' => 'required|date'])['date'];
    }
}
