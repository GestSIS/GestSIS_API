<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Facturation\FactureBusiness;
use App\Domaine\Business\Facturation\InterventionFacturationBusiness;
use App\Models\Facture;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Travail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Préparation de la facture d'une intervention. Chaque modification renvoie ce qu'elle a
 * modifié ; les montants qui en résultent se relisent par `lignes`.
 */
class InterventionFacturationController extends Controller
{
    /**
     * Interventions à facturer d'un exercice comptable.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['exercice_comptable_id' => 'required|integer|exists:exercice_comptables,id']);

        $interventions = Intervention::where('exercice_comptable_id', $data['exercice_comptable_id'])
            ->where('statut_facturation', InterventionFacturationBusiness::STATUT_A_FACTURER)
            ->orderByDesc('date_debut')
            ->get(['id', 'date_debut', 'objet', 'lieu', 'statut']);

        return response()->json(['data' => $interventions]);
    }

    /**
     * Préparation et ses positions, null si l'intervention n'en a pas.
     */
    public function show(int $interventionId): JsonResponse
    {
        $facturation = InterventionFacturation::with('positions')->where('intervention_id', $interventionId)->first();

        return response()->json(['data' => $facturation]);
    }

    /**
     * Lignes que donnerait la facture si elle était émise maintenant, au format des lignes d'une facture.
     */
    public function lignes(int $interventionId): JsonResponse
    {
        return response()->json(['data' => InterventionFacturationBusiness::lignes($interventionId)]);
    }

    /**
     * Décision de facturer : 0 = à décider, 1 = à facturer, 2 = ne pas facturer. Le statut 3
     * (facturée) est géré par l'émission de la facture.
     */
    public function statut(Request $request, int $interventionId): JsonResponse
    {
        $data = $request->validate(['statut_facturation' => 'required|integer|in:0,1,2']);

        InterventionFacturationBusiness::modifierStatut($interventionId, $data['statut_facturation']);

        return response()->json(['data' => Intervention::findOrFail($interventionId)]);
    }

    /**
     * Commence la préparation d'une intervention à facturer.
     */
    public function store(int $interventionId): JsonResponse
    {
        InterventionFacturationBusiness::preparer($interventionId);

        return $this->show($interventionId)->setStatusCode(201);
    }

    /**
     * En-tête, forfait, grille et personnel. Changer de grille remet à null les tarifs et les
     * statuts des lignes.
     */
    public function update(Request $request, int $interventionId): JsonResponse
    {
        $data = $request->validate([
            'forfait' => 'required|boolean',
            'montant_forfait' => 'nullable|required_if_accepted:forfait|numeric|min:0|max:999999.99',
            'designation_forfait' => 'nullable|required_if_accepted:forfait|string|max:255',

            'tarif_grille_id' => 'nullable|required_if_declined:forfait|integer|exists:tarif_grilles,id',
            'tarif_personnel_id' => 'present|nullable|integer|exists:tarifs,id',
            'facturation_personnel' => 'present|nullable|integer|in:1,2',

            'debiteur' => 'present|nullable|string|max:1000',
            'reference_debiteur' => 'present|nullable|string|max:255',
            'remarque' => 'present|nullable|string|max:255',
            'compte_id' => 'required|integer|exists:comptes,id,produit,1',
            'delai_paiement' => 'required|integer|min:0|max:365',
        ]);

        InterventionFacturationBusiness::modifier($interventionId, $data);

        return $this->show($interventionId);
    }

    /**
     * Tarif et statuts d'un véhicule engagé. `$id` est celui de la ligne de l'intervention, pas du véhicule.
     */
    public function vehicule(Request $request, int $interventionId, int $id): JsonResponse
    {
        $data = $request->validate([
            'tarif_id' => 'present|nullable|integer|exists:tarifs,id',
            'facturation_base' => 'present|nullable|integer|in:1,2',
            'facturation_heures' => 'present|nullable|integer|in:1,2',
            'facturation_km' => 'present|nullable|integer|in:1,2',
        ]);

        InterventionFacturationBusiness::modifierVehicule($interventionId, $id, $data);

        return response()->json(['data' => InterventionVehicule::findOrFail($id)]);
    }

    /**
     * Tarif et statuts d'une ligne de matériel. `$id` est celui de la ligne de l'intervention, pas du type de matériel.
     */
    public function materiel(Request $request, int $interventionId, int $id): JsonResponse
    {
        $data = $request->validate([
            'tarif_id' => 'present|nullable|integer|exists:tarifs,id',
            'facturation_quantite' => 'present|nullable|integer|in:1,2',
            'facturation_heures' => 'present|nullable|integer|in:1,2',
        ]);

        InterventionFacturationBusiness::modifierMateriel($interventionId, $id, $data);

        return response()->json(['data' => InterventionMateriel::avecDesignation()->findOrFail($id)]);
    }

    /**
     * Tarif et statut d'une fiche de travail. Sans tarif, une fiche facturée ou offerte est au
     * coût effectif.
     */
    public function travail(Request $request, int $interventionId, int $id): JsonResponse
    {
        $data = $request->validate([
            'tarif_id' => 'present|nullable|integer|exists:tarifs,id',
            'facturation' => 'present|nullable|integer|in:1,2',
        ]);

        InterventionFacturationBusiness::modifierTravail($interventionId, $id, $data);

        return response()->json(['data' => Travail::with('travailType')->findOrFail($id)]);
    }

    /**
     * Aperçu PDF de la facture, sans numéro et sans l'émettre.
     */
    public function apercu(Request $request, int $interventionId): Response
    {
        return InterventionFacturationBusiness::apercu($interventionId, $request->header('Sis-Key'));
    }

    /**
     * Émet la facture à partir de la préparation, et renvoie la facture complète.
     */
    public function emettre(Request $request, int $interventionId): JsonResponse
    {
        $data = $request->validate(['date_emission' => 'required|date']);

        $facture = FactureBusiness::emettre($interventionId, $data['date_emission']);

        return response()->json(['data' => Facture::avecDetail()->findOrFail($facture->id)], 201);
    }
}
