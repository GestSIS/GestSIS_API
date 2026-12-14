<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\InterventionBusiness;
use App\Models\InterventionMateriel;
use Illuminate\Http\Request;

class InterventionMaterielsController extends Controller
{

    public function index($intervention_id)
    {
        return response()->json(['data' => InterventionMateriel::avecDesignation()->where('intervention_id', $intervention_id)->get()]);
    }

    public function store(Request $request, int $intervention_id)
    {
        $data = $request->validate([
            // Soit un ancien matériel, soit un type de matériel
            'materiels.*.materiel_id' => 'nullable|required_without:materiels.*.materiel_type_id|prohibits:materiels.*.materiel_type_id|integer|exists:materiels,id',
            'materiels.*.materiel_type_id' => 'nullable|integer|exists:materiel_types,id',
            'materiels.*.quantite' => 'required|numeric|min:1',
            'materiels.*.heures_utilisation' => 'nullable|numeric|min:0|max:9999.99',
        ]);

        InterventionBusiness::addMateriels($intervention_id, $data['materiels']);
        return response()->json(['data' => InterventionMateriel::avecDesignation()->where('intervention_id', $intervention_id)->get()], 201);
    }

    public function update(Request $request, int $intervention_id)
    {
        $data = $request->validate([
            'materiels.*.id' => 'required|exists:intervention_materiel,id',
            'materiels.*.quantite' => 'required|numeric|min:1',
            'materiels.*.heures_utilisation' => 'nullable|numeric|min:0|max:9999.99',
        ]);

        InterventionBusiness::updateMateriels($intervention_id, $data['materiels']);
        return response()->json(['data' => InterventionMateriel::avecDesignation()->where('intervention_id', $intervention_id)->get()]);
    }

    public function destroy(Request $request, int $intervention_id)
    {
        $data = $request->validate(['materiels.*' => 'required|exists:intervention_materiel,id']);
        InterventionBusiness::removeMateriels($intervention_id, $data['materiels']);
        return response()->json(null, 204);
    }
}
