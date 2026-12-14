<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\MaterielType;
use Illuminate\Http\JsonResponse;

class MaterielTypeInterventionController extends Controller
{
    /**
     * Types de matériel actifs et disponibles en intervention, avec la saisie ou non de leurs heures.
     * Les véhicules et hangars passent par leurs articles (voir VehiculeController).
     */
    public function index(): JsonResponse
    {
        $types = MaterielType::where('statut', true)
            ->where('disponible_intervention', true)
            ->whereNotIn('type', [MaterielTypeBusiness::TYPE_VEHICULE, MaterielTypeBusiness::TYPE_HANGAR])
            ->orderBy('designation')
            ->get(['id', 'designation', 'materiel_categorie_id', 'a_heures_utilisation']);

        return response()->json(['data' => $types]);
    }
}
