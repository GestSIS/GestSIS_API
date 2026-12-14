<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Materiel\EmplacementBusiness;
use App\Domaine\Business\Materiel\TreeOrder;
use App\Models\Emplacement;
use Illuminate\Http\Request;

class EmplacementController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $emplacements = Emplacement::with(['article', 'hangar'])->orderBy('tri')->get();
        return response()->json(['data' => $emplacements]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'designation' => 'string|min:1|required',
            'remarque' => 'string|nullable',
            // 'tri' => 'integer|required',
            'est_etiquete' => 'boolean|required',
            'est_compartimentable' => 'boolean|required',
            // 'impression_inventaire' => 'boolean|required',
            'couleur_id' => 'integer|min:1|required',
            'parent_id' => 'integer|nullable',
            'statut' => 'boolean|required',
            'hangar.rue' => 'string|nullable',
            'hangar.no_rue' => 'string|nullable',
            'hangar.localite_id' => 'integer|required_with:hangar',
        ]);

        $emplacement = EmplacementBusiness::createEmplacement($data);
        return response()->json(['data' => $emplacement], 201);
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'designation' => 'string|min:1|required',
            'remarque' => 'string|nullable',
            // 'tri' => 'integer|required',
            'est_etiquete' => 'boolean|required',
            'est_compartimentable' => 'boolean|required',
            // 'impression_inventaire' => 'boolean|required',
            'couleur_id' => 'integer|min:1|required',
            'parent_id' => 'integer|nullable',
            'statut' => 'boolean|required',
            'hangar.rue' => 'string|nullable',
            'hangar.no_rue' => 'string|nullable',
            'hangar.localite_id' => 'integer|required_with:hangar',
        ]);

        $emplacement = EmplacementBusiness::editEmplacement($id, $data);
        return response()->json(['data' => $emplacement]);
    }

    /**
     * Déplace l'emplacement et renvoie tous les emplacements, car d'autres sont décalés
     */
    public function updateTri(Request $request, int $id)
    {
        $data = $request->validate([
            'tri' => 'required|integer|exists:emplacements,tri',
        ]);

        TreeOrder::move(Emplacement::class, $id, $data['tri']);
        return $this->index();
    }

    /**
     * Duplique les sous-emplacements de l'emplacement $id sous l'emplacement cible.
     */
    public function dupliquerEnfants(Request $request, int $id)
    {
        $data = $request->validate([
            'cible_id' => 'integer|required|exists:emplacements,id',
        ]);

        Emplacement::findOrFail($id);
        $emplacements = EmplacementBusiness::dupliquerEnfants($id, $data['cible_id']);
        return response()->json(['data' => $emplacements], 201);
    }

    public function destroy($id)
    {
        $emplacement = EmplacementBusiness::deleteEmplacement($id);
        return response()->json(null, 204);
    }
}
