<?php

namespace App\Domaine\Business\Materiel;

use DB;
use Illuminate\Database\Eloquent\Model;

/**
 * Ordre manuel d'un arbre (`parent_id`, `tri`) : catégories et emplacements. Les éléments sont
 * numérotés de 1 à n dans l'ordre de l'arbre, chacun suivi de ses enfants. Trier par `tri`
 * suffit ainsi à les afficher dans le bon ordre.
 */
class TreeOrder
{
  /**
   * Place l'élément, avec ses enfants, à la position $tri : ceux situés entre son ancienne et
   * sa nouvelle position sont décalés d'un cran.
   * @param class-string<Model> $model
   */
  public static function move(string $model, int $id, int $tri): void
  {
    DB::transaction(function () use ($model, $id, $tri) {
      $item = $model::lockForUpdate()->findOrFail($id);
      if ($tri < $item->tri) {
        $model::whereBetween('tri', [$tri, $item->tri - 1])->increment('tri');
      } else {
        $model::whereBetween('tri', [$item->tri + 1, $tri])->decrement('tri');
      }
      $item->update(['tri' => $tri]);
      self::renumber($model);
    });
  }

  /**
   * Place l'élément à la fin des enfants de son parent.
   */
  public static function moveToEnd(Model $item): void
  {
    $item->update(['tri' => $item::max('tri') + 1]);
    self::renumber($item::class);
  }

  /**
   * @param class-string<Model> $model
   */
  public static function renumber(string $model): void
  {
    $byParent = $model::orderBy('tri')->orderBy('id')->get(['id', 'parent_id', 'tri'])->groupBy('parent_id');
    $tri = 0;
    $walk = function (?int $parentId) use (&$walk, &$tri, $byParent): void {
      foreach ($byParent->get($parentId ?? '', []) as $item) {
        $item->update(['tri' => ++$tri]);
        $walk($item->id);
      }
    };
    $walk(null);
  }
}
