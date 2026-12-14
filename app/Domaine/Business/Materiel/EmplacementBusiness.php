<?php

namespace App\Domaine\Business\Materiel;

use App\Domaine\Exceptions\ArrayException;
use App\Models\Article;
use App\Models\Hangar;
use DB;
use App\Models\Emplacement;

class EmplacementBusiness
{

  /**
   * Get a single emplacement
   * @param integer $id ID of the emplacement to get
   * @return \App\Models\Emplacement|null
   */
  public static function getEmplacement($id)
  {
    return Emplacement::with(['article', 'hangar'])->find($id);
  }

  /**
   * Create a new emplacement, à la fin de son parent
   * @param array $emplacement Properties of the new emplacement, avec
   * éventuellement un sous-objet hangar (rue, no_rue, localite_id) si cet emplacement
   * représente un hangar (bâtiment)
   * @return \App\Models\Emplacement
   */
  public static function createEmplacement($emplacement)
  {
    return DB::transaction(function () use ($emplacement) {
      $created = self::insertEmplacement($emplacement);
      TreeOrder::renumber(Emplacement::class);
      return self::getEmplacement($created->id);
    });
  }

  /**
   * Insère l'emplacement sans renuméroter l'arbre : à l'appelant de le faire ensuite.
   */
  private static function insertEmplacement(array $emplacement): Emplacement
  {
    $emplacement['remarque'] ??= '';
    $emplacement['tri'] = Emplacement::max('tri') + 1;

    self::assertParentActif(
      isset($emplacement['parent_id']) ? (int) $emplacement['parent_id'] : null,
      (bool) ($emplacement['statut'] ?? true),
    );

    $hangar = $emplacement['hangar'] ?? null;
    unset($emplacement['hangar']);

    $created = Emplacement::create($emplacement);

    if ($hangar !== null) {
      // Le middleware ConvertEmptyStringsToNull transforme les champs texte vides
      // en null ; rue/no_rue sont NOT NULL (avec défaut '') en base.
      $hangar['rue'] ??= '';
      $hangar['no_rue'] ??= '';
      Hangar::create(['id' => $created->id, ...$hangar]);
    }

    return $created;
  }

  /**
   * Create the emplacement representing an article (ex: the inside of a vehicule)
   * @param Article $article Article represented by the new emplacement
   * @param array $emplacementData couleur_id, parent_id, est_etiquete, est_compartimentable
   * @return Emplacement
   */
  public static function createEmplacementPourArticle(Article $article, array $emplacementData): Emplacement
  {
    $emplacement = Emplacement::create([
      'designation' => $article->designation,
      'remarque' => $article->remarque,
      'tri' => Emplacement::max('tri') + 1,
      'couleur_id' => $emplacementData['couleur_id'],
      'parent_id' => $emplacementData['parent_id'] ?? null,
      'est_etiquete' => $emplacementData['est_etiquete'] ?? false,
      'est_compartimentable' => $emplacementData['est_compartimentable'] ?? false,
      'article_id' => $article->id,
    ]);
    TreeOrder::renumber(Emplacement::class);
    return $emplacement->refresh();
  }

  /**
   * Ids de l'emplacement $id et de tous ses descendants (récursif via parent_id).
   * @return int[]
   */
  public static function descendantIds(int $id): array
  {
    $childrenByParent = Emplacement::all(['id', 'parent_id'])->groupBy('parent_id');

    $ids = [$id];
    $queue = [$id];
    while (!empty($queue)) {
      $currentId = array_shift($queue);
      foreach ($childrenByParent->get($currentId, collect()) as $child) {
        $ids[] = $child->id;
        $queue[] = $child->id;
      }
    }

    return $ids;
  }

  /**
   * Ids des ancêtres de l'emplacement $id (parent, grand-parent…), sans $id lui-même.
   * Protégé contre un cycle éventuel dans les parent_id.
   * @return int[]
   */
  public static function ancestorIds(int $id): array
  {
    $parentById = Emplacement::all(['id', 'parent_id'])->pluck('parent_id', 'id');

    $ids = [];
    $currentId = $parentById->get($id);
    while ($currentId !== null && !in_array($currentId, $ids, true) && $currentId !== $id) {
      $ids[] = $currentId;
      $currentId = $parentById->get($currentId);
    }

    return $ids;
  }

  /**
   * Vérifie qu'attribuer $newParentId comme parent de l'emplacement $id ne créerait
   * pas de cycle dans la hiérarchie (un emplacement ne peut pas être son propre
   * ancêtre, directement ou via une chaîne de parent_id).
   */
  public static function assertNoCycle(int $id, ?int $newParentId): void
  {
    $currentId = $newParentId;
    while ($currentId !== null) {
      if ($currentId === $id) {
        throw new ArrayException([], "Un emplacement ne peut pas être son propre ancêtre");
      }
      $currentId = Emplacement::find($currentId)?->parent_id;
    }
  }

  /**
   * Vérifie qu'un emplacement peut passer à `statut = false` : il ne doit contenir
   * ni matériel non supprimé rangé directement (Article.emplacement_id), ni
   * sous-emplacement actif (Emplacement.parent_id, statut = true). Utilisé pour la désactivation d'un emplacement
   * classique (editEmplacement) comme de celui représenté par un véhicule
   * (ArticleBusiness::editArticles).
   */
  public static function assertCanBeDeactivated(int $id): void
  {
    if (Article::nonSupprimes()->where('emplacement_id', $id)->exists()) {
      throw new ArrayException([], "Impossible de désactiver cet emplacement tant que du matériel y est rangé");
    }
    if (Emplacement::where('parent_id', $id)->where('statut', true)->exists()) {
      throw new ArrayException([], "Impossible de désactiver cet emplacement tant qu'il contient des sous-emplacements");
    }
  }

  /**
   * Un article ne peut être rangé (création, déplacement, retour) que dans un
   * emplacement actif : un emplacement inactif ne peut de toute façon pas être
   * désactivé tant qu'il contient du matériel (assertCanBeDeactivated).
   */
  public static function assertEmplacementActif(int $id): void
  {
    $emplacement = Emplacement::find($id);
    if ($emplacement !== null && !$emplacement->statut) {
      throw new ArrayException([], "L'emplacement « {$emplacement->designation} » est inactif, aucun matériel ne peut y être rangé");
    }
  }

  /**
   * Un emplacement actif ne peut pas être placé sous un parent inactif. Seul un
   * changement est contrôlé (création, nouveau parent, réactivation) : une
   * situation historique déjà en place peut être ré-enregistrée telle quelle.
   */
  public static function assertParentActif(?int $parentId, bool $statut, ?Emplacement $existant = null): void
  {
    if ($parentId === null || !$statut) {
      return;
    }
    if ($existant !== null && $existant->parent_id === $parentId && $existant->statut === true) {
      return;
    }

    $parent = Emplacement::find($parentId);
    if ($parent !== null && !$parent->statut) {
      throw new ArrayException([], "L'emplacement parent « {$parent->designation} » est inactif");
    }
  }

  /**
   * Edit an existing emplacement. Un changement de parent le place à la fin de son nouveau parent.
   * @param integer $id ID of the emplacement to edit
   * @param array $data Properties of the emplacement to modify
   */
  public static function editEmplacement($id, $data)
  {
    $emplacement = Emplacement::findOrFail($id);
    if ($emplacement->article_id !== null) {
      throw new ArrayException([], "Cet emplacement est géré depuis la fiche du véhicule lié");
    }
    $parentId = array_key_exists('parent_id', $data)
      ? ($data['parent_id'] !== null ? (int) $data['parent_id'] : null)
      : $emplacement->parent_id;
    if (array_key_exists('parent_id', $data)) {
      self::assertNoCycle((int) $id, $parentId);
    }
    $statutVoulu = array_key_exists('statut', $data) ? (bool) $data['statut'] : true;
    if (!$statutVoulu && $emplacement->statut === true) {
      self::assertCanBeDeactivated((int) $id);
    }
    self::assertParentActif($parentId, $statutVoulu, $emplacement);
    $data['remarque'] ??= '';

    // Un sous-objet hangar n'est présent que lorsque l'édition vient de la gestion des
    // hangars (ModalHangar) : son absence (édition via la gestion générique des
    // emplacements) ne doit pas effacer un hangar existant.
    $hangar = $data['hangar'] ?? null;
    unset($data['hangar']);

    DB::transaction(function () use ($emplacement, $data, $hangar) {
      $emplacement->update($data);
      if ($emplacement->wasChanged('parent_id')) {
        TreeOrder::moveToEnd($emplacement);
      }

      if ($hangar !== null) {
        // Le middleware ConvertEmptyStringsToNull transforme les champs texte vides
        // en null ; rue/no_rue sont NOT NULL (avec défaut '') en base.
        $hangar['rue'] ??= '';
        $hangar['no_rue'] ??= '';
        Hangar::updateOrCreate(['id' => $emplacement->id], $hangar);
      }
    });

    return Emplacement::with(['article', 'hangar'])->find($id);
  }

  /**
   * Duplique le sous-arbre des sous-emplacements de $sourceId sous $cibleId.
   * Seuls les sous-emplacements actifs sont copiés ; ceux qui représentent un
   * véhicule (article_id) sont ignorés avec leurs propres sous-emplacements, un
   * véhicule ne pouvant être représenté que par un seul emplacement. Le matériel
   * rangé n'est pas copié. La cible doit être active et sans sous-emplacement.
   * @return Emplacement[] Les emplacements créés
   */
  public static function dupliquerEnfants(int $sourceId, int $cibleId): array
  {
    $cible = Emplacement::findOrFail($cibleId);
    if (!$cible->statut) {
      throw new ArrayException([], "L'emplacement cible doit être actif");
    }
    if (Emplacement::where('parent_id', $cibleId)->exists()) {
      throw new ArrayException([], "L'emplacement cible ne doit pas contenir de sous-emplacement");
    }
    if (in_array($cibleId, self::descendantIds($sourceId), true)) {
      throw new ArrayException([], "L'emplacement cible ne peut pas être un sous-emplacement de l'emplacement copié");
    }

    $childrenByParent = Emplacement::with('hangar')
      ->where('statut', true)
      ->whereNull('article_id')
      ->orderBy('tri')
      ->get()
      ->groupBy('parent_id');

    if ($childrenByParent->get($sourceId, collect())->isEmpty()) {
      throw new ArrayException([], "Cet emplacement n'a aucun sous-emplacement à dupliquer");
    }

    return DB::transaction(function () use ($childrenByParent, $sourceId, $cibleId) {
      $created = [];
      $copier = function (int $fromParentId, int $toParentId) use (&$copier, &$created, $childrenByParent) {
        foreach ($childrenByParent->get($fromParentId, collect()) as $enfant) {
          $copie = self::insertEmplacement([
            'designation' => $enfant->designation,
            'remarque' => $enfant->remarque,
            'est_etiquete' => $enfant->est_etiquete,
            'est_compartimentable' => $enfant->est_compartimentable,
            'couleur_id' => $enfant->couleur_id,
            'parent_id' => $toParentId,
            'statut' => true,
            ...($enfant->hangar !== null ? ['hangar' => $enfant->hangar->only(['rue', 'no_rue', 'localite_id'])] : []),
          ]);
          $created[] = $copie->id;
          $copier($enfant->id, $copie->id);
        }
      };
      $copier($sourceId, $cibleId);
      TreeOrder::renumber(Emplacement::class);

      return Emplacement::with(['article', 'hangar'])->whereIn('id', $created)->orderBy('tri')->get()->all();
    });
  }

  /**
   * Delete an existing emplacement
   * @param integer $id ID of the emplacement to delete
   * @return boolean true if deleted successfully
   */
  public static function deleteEmplacement($id)
  {
    $emplacement = Emplacement::findOrFail($id);
    // Les articles supprimés logiquement ne bloquent pas : leur emplacement passe à NULL (FK nullOnDelete).
    if (Article::nonSupprimes()->where('emplacement_id', $id)->exists()) {
      throw new ArrayException([], "Veuillez d'abord supprimer les article de cet emplacement");
    }
    if (Emplacement::where('parent_id', $id)->exists()) {
      throw new ArrayException([], "Veuillez d'abord supprimer ou déplacer les sous-emplacements de cet emplacement");
    }
    if ($emplacement->article_id !== null) {
      throw new ArrayException([], "Cet emplacement est lié à un véhicule, il ne peut être supprimé qu'en supprimant le véhicule");
    }
    return DB::transaction(function () use ($emplacement) {
      $deleted = $emplacement->delete();
      TreeOrder::renumber(Emplacement::class);
      return $deleted;
    });
  }
}
