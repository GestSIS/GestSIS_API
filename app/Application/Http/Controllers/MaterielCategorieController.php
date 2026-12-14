<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\Materiel\CategorieBusiness;
use App\Domaine\Business\Materiel\TreeOrder;
use App\Models\MaterielCategorie;
use Illuminate\Http\Request;

class MaterielCategorieController extends Controller
{

    public function index()
    {
        $categories = MaterielCategorie::orderBy('tri')->get();

        return response()->json(['data' => $categories]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'designation' => 'string|min:1|required',
            'parent_id' => 'integer|nullable',
            'couleur_id' => 'integer',
        ]);

        $categorie = CategorieBusiness::createCategorie($data);
        return response()->json(['data' => $categorie], 201);
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'designation' => 'string|min:1',
            'parent_id' => 'integer|nullable',
            'couleur_id' => 'integer',
        ]);

        $categorie = CategorieBusiness::editCategorie($id, $data);
        return response()->json(['data' => $categorie]);
    }

    /**
     * Déplace la catégorie et renvoie toutes les catégories, car d'autres sont décalées
     */
    public function updateTri(Request $request, int $id)
    {
        $data = $request->validate([
            'tri' => 'required|integer|exists:materiel_categories,tri',
        ]);

        TreeOrder::move(MaterielCategorie::class, $id, $data['tri']);
        return $this->index();
    }

    public function destroy($id)
    {
        $categorie = CategorieBusiness::deleteCategorie($id);
        return response()->json(null, 204);
    }
}
