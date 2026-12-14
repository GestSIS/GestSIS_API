<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\MaterielType;
use Illuminate\Http\JsonResponse;

class MaterielTypeInterventionController extends Controller
{
    /**
     * Types de matériel actifs et disponibles en intervention, avec leur unité.
     * Les véhicules et hangars passent par leurs articles (voir VehiculeController).
     */
    public function index(): JsonResponse
    {
        $types = MaterielType::join('type_unites', 'type_unites.id', '=', 'materiel_types.type_unite_id')
            ->where('materiel_types.statut', true)
            ->where('materiel_types.disponible_intervention', true)
            ->whereNotIn('materiel_types.type', [MaterielTypeBusiness::TYPE_VEHICULE, MaterielTypeBusiness::TYPE_HANGAR])
            ->orderBy('materiel_types.designation')
            ->get([
                'materiel_types.id',
                'materiel_types.designation',
                'materiel_types.materiel_categorie_id',
                'materiel_types.type_unite_id',
                'type_unites.abreviation as unite_abreviation',
            ]);

        return response()->json(['data' => $types]);
    }
}
