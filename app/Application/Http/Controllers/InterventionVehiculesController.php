<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\InterventionBusiness;
use App\Models\InterventionVehicule;
use Illuminate\Http\Request;

class InterventionVehiculesController extends Controller
{
    public function index($interventionId)
    {
        return response()->json(['data' => InterventionVehicule::where('intervention_id', $interventionId)->get()]);
    }

    public function store(Request $request, int $interventionId)
    {
        $data = $request->validate(['vehicules.*' => 'required|integer']);
        InterventionBusiness::addVehicules($interventionId, $data['vehicules']);
        return response()->json(['data' => InterventionVehicule::where('intervention_id', $interventionId)->get()], 201);
    }

    /**
     * Heures d'engagement et km, par ligne de véhicule engagé.
     */
    public function update(Request $request, int $interventionId)
    {
        $data = $request->validate([
            'vehicules.*.id' => 'required|integer|exists:intervention_vehicule,id',
            'vehicules.*.heures_engagement' => 'present|nullable|numeric|min:0|max:999.99',
            'vehicules.*.km' => 'present|nullable|numeric|min:0|max:99999.9',
        ]);

        InterventionBusiness::updateVehicules($interventionId, $data['vehicules']);
        return response()->json(['data' => InterventionVehicule::where('intervention_id', $interventionId)->get()]);
    }

    public function destroy(Request $request, int $interventionId)
    {
        $data = $request->validate(['vehicules.*' => 'required|integer']);
        InterventionBusiness::removeVehicules($interventionId, $data['vehicules']);
        return response()->json(null, 204);
    }
}
