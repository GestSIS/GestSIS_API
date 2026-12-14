<?php

namespace App\Domaine\Business\Materiel;

use App\Domaine\Exceptions\ArrayException;
use App\Models\MaterielCategorie;
use App\Models\MaterielType;
use DB;

class CategorieBusiness
{

  /**
   * Create a new categorie, à la fin de son groupe
   * @param array $categorie Properties of the new categorie
   * @return \App\Models\MaterielCategorie
   */
  public static function createCategorie($categorie)
  {
    return DB::transaction(function () use ($categorie) {
      $nouvelle = MaterielCategorie::create([
        'designation' => $categorie['designation'] ?? '',
        'parent_id' => $categorie['parent_id'] ?? null,
        'couleur_id' => $categorie['couleur_id'],
        'tri' => MaterielCategorie::max('tri') + 1,
      ]);
      self::renumberCategories();
      return $nouvelle->refresh();
    });
  }

  /**
   * Edit basic informations of an existing categorie. Un changement de parent place la
   * catégorie à la fin de son nouveau groupe.
   * @param integer $id ID of the categorie to edit
   * @param array $data Properties of the categorie to modify
   */
  public static function editCategorie($id, $data)
  {
    self::assertNoCycle((int) $id, isset($data['parent_id']) ? (int) $data['parent_id'] : null);

    return DB::transaction(function () use ($id, $data) {
      $categorie = MaterielCategorie::findOrFail($id);
      $categorie->update([
        'designation' => $data['designation'],
        'parent_id' => $data['parent_id'],
        'couleur_id' => $data['couleur_id']
      ]);
      if ($categorie->wasChanged('parent_id')) {
        $categorie->update(['tri' => MaterielCategorie::max('tri') + 1]);
        self::renumberCategories();
      }
      return $categorie->fresh();
    });
  }

  /**
   * Vérifie qu'attribuer $newParentId comme parent de la catégorie $id ne créerait
   * pas de cycle dans la hiérarchie (une catégorie ne peut pas être son propre
   * ancêtre, directement ou via une chaîne de parent_id).
   */
  public static function assertNoCycle(int $id, ?int $newParentId): void
  {
    $currentId = $newParentId;
    while ($currentId !== null) {
      if ($currentId === $id) {
        throw new ArrayException([], "Récursivité illégale détectée");
      }
      $currentId = MaterielCategorie::find($currentId)?->parent_id;
    }
  }

  /**
   * Delete an existing categorie
   * @param integer $id ID of the categorie to delete
   * @return boolean true if deleted successfully
   */
  public static function deleteCategorie($id)
  {
    if (
      MaterielCategorie::where('parent_id', $id)->exists() ||
      MaterielType::where('materiel_categorie_id', $id)->exists()
    ) {
      throw new ArrayException([], "Veuillez d'abord supprimer les catégories ou matériels types enfant");
    }
    return DB::transaction(function () use ($id) {
      $deleted = MaterielCategorie::findOrFail($id)->delete();
      self::renumberCategories();
      return $deleted;
    });
  }

  /**
   * Place la catégorie, avec ses sous-catégories, à la position $tri : celles situées entre
   * son ancienne et sa nouvelle position sont décalées d'un cran.
   */
  public static function moveCategorie(int $id, int $tri): void
  {
    DB::transaction(function () use ($id, $tri) {
      $categorie = MaterielCategorie::lockForUpdate()->findOrFail($id);
      if ($tri < $categorie->tri) {
        MaterielCategorie::whereBetween('tri', [$tri, $categorie->tri - 1])->increment('tri');
      } else {
        MaterielCategorie::whereBetween('tri', [$categorie->tri + 1, $tri])->decrement('tri');
      }
      $categorie->update(['tri' => $tri]);
      self::renumberCategories();
    });
  }

  /**
   * Renumérote les catégories de 1 à n dans l'ordre de l'arbre : chacune est suivie de ses
   * sous-catégories. Trier par `tri` suffit ainsi à les afficher dans le bon ordre.
   */
  private static function renumberCategories(): void
  {
    $byParent = MaterielCategorie::orderBy('tri')->get()->groupBy('parent_id');
    $tri = 0;
    $walk = function (?int $parentId) use (&$walk, &$tri, $byParent): void {
      foreach ($byParent->get($parentId ?? '', []) as $categorie) {
        $categorie->update(['tri' => ++$tri]);
        $walk($categorie->id);
      }
    };
    $walk(null);
  }
}
