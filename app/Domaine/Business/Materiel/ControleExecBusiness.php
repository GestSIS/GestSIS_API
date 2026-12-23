<?php

namespace App\Domaine\Business\Materiel;

use App\Domaine\Exceptions\ArrayException;
use App\Models\Article;
use App\Models\Controle;
use App\Models\ControleTache;
use App\Models\ControleExec;
use App\Models\ControleExecTache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ControleExecBusiness
{
    /**
     * Soumet une exécution complète (toutes les tâches du contrôle doivent être
     * renseignées — un contrôle sans tâche s'enregistre avec une liste vide).
     *
     * @param array{
     *   executed_at: string,
     *   trigger_type: string,
     *   remarque_globale: ?string,
     *   date_echeance: ?string,
     *   taches: ?array<int, array{tache_id: int, statut: ?string, value_measured: ?float, remarque: ?string}>
     * } $data
     */
    public static function createExec(int $controleId, int $articleId, array $data, int $sapeurId): ControleExec
    {
        $article = Article::findOrFail($articleId);
        if ($article->supprime_le !== null) {
            throw new ArrayException([], "L'article est supprimé et ne peut pas être contrôlé");
        }
        $controle = Controle::with(['taches.materielTypes', 'materielTypes'])->findOrFail($controleId);

        self::validateArticleRattacheAuControle($controle, $article);
        self::validateTriggerType($data['trigger_type'], $controle->recurrence_type);

        $tachesById = $controle->taches->keyBy('id');
        $tachesData = $data['taches'] ?? [];

        self::validateIdsPresents(
            $tachesById->keys(),
            collect($tachesData)->pluck('tache_id'),
            "Toutes les tâches du contrôle doivent être renseignées avant soumission",
        );
        self::validateComposants($tachesById, $tachesData, $articleId);

        $dateEcheance = self::resolveDateEcheance($controle, $data['date_echeance'] ?? null);

        return DB::transaction(function () use ($controleId, $articleId, $data, $sapeurId, $dateEcheance, $tachesById, $tachesData): ControleExec {
            $exec = ControleExec::create([
                'controle_id'      => $controleId,
                'article_id'       => $articleId,
                'executed_at'      => $data['executed_at'],
                'date_echeance'    => $dateEcheance,
                'executed_by'      => $sapeurId,
                'trigger_type'     => $data['trigger_type'],
                'remarque_globale' => $data['remarque_globale'] ?? null,
            ]);

            self::enregistrerResultats($exec, $tachesById, $tachesData);

            return $exec->load(['controle', 'execTaches.article', 'executeur:id,nom,prenom']);
        });
    }

    /**
     * Soumet une exécution pour plusieurs articles à la fois (même date
     * d'exécution partagée par toutes, remarque propre à chaque article) — tout ou rien : si un seul article
     * échoue la validation, aucune exécution n'est enregistrée.
     *
     * @param array<int, array{article_id: int, remarque_globale?: ?string, date_echeance: ?string, taches: ?array<int, array{tache_id: int, statut: ?string, value_measured: ?float, article_id?: ?int, remarque: ?string}>}> $executions
     * @return ControleExec[]
     */
    public static function createExecsMultiple(int $controleId, string $executedAt, string $triggerType, array $executions, int $sapeurId): array
    {
        // Un article scanné comme composant ne peut pas l'être sur une autre ligne du lot.
        self::validateArticlesUniques(collect($executions)->flatMap(fn (array $execution) => $execution['taches'] ?? [])->all());

        return DB::transaction(function () use ($controleId, $executedAt, $triggerType, $executions, $sapeurId): array {
            return array_map(
                fn (array $execution) => self::createExec($controleId, $execution['article_id'], [
                    'executed_at'      => $executedAt,
                    'trigger_type'     => $triggerType,
                    'remarque_globale' => $execution['remarque_globale'] ?? null,
                    'date_echeance'    => $execution['date_echeance'] ?? null,
                    'taches'           => $execution['taches'] ?? [],
                ], $sapeurId),
                $executions,
            );
        });
    }

    /**
     * Modifie une exécution existante : date, remarque globale et résultats.
     * Le contrôle et l'article restent fixes.
     *
     * Les résultats sont modifiés en place, ligne par ligne (identifiée par son
     * id), et validés selon le type et les bornes figés au moment de
     * l'exécution : la configuration actuelle des tâches du contrôle (tâche
     * renommée, retypée, supprimée ou ajoutée depuis) n'intervient pas. On ne
     * peut ni ajouter ni retirer de ligne.
     *
     * @param array{
     *   executed_at: string,
     *   remarque_globale: ?string,
     *   date_echeance: ?string,
     *   taches: ?array<int, array{id: int, statut: ?string, value_measured: ?float, article_id?: ?int, remarque: ?string}>
     * } $data
     */
    public static function updateExec(int $id, array $data): ControleExec
    {
        $exec = ControleExec::with(['controle', 'execTaches.tache.materielTypes'])->findOrFail($id);

        $lignesById = $exec->execTaches->keyBy('id');
        $tachesData = $data['taches'] ?? [];

        self::validateIdsPresents(
            $lignesById->keys(),
            collect($tachesData)->pluck('id'),
            "Tous les résultats de ce contrôle doivent être renseignés avant soumission",
        );
        self::validateArticlesUniques($tachesData);

        $articlesParLigne = [];
        foreach ($tachesData as $tacheData) {
            /** @var ControleExecTache $ligne */
            $ligne = $lignesById[$tacheData['id']];
            if ($ligne->type_snapshot === 'COMPOSANT') {
                $articlesParLigne[$ligne->id] = self::resoudreArticleLigne($ligne, $tacheData, $exec->article_id);
            }
        }

        $dateEcheance = self::resolveDateEcheance($exec->controle, $data['date_echeance'] ?? null);

        return DB::transaction(function () use ($exec, $data, $dateEcheance, $lignesById, $tachesData, $articlesParLigne): ControleExec {
            $exec->update([
                'executed_at'      => $data['executed_at'],
                'date_echeance'    => $dateEcheance,
                'remarque_globale' => $data['remarque_globale'] ?? null,
            ]);

            // Les lignes s'écrivent une à une : vider d'abord les composants permet
            // d'échanger deux articles sans heurter l'unicité (exécution, article).
            ControleExecTache::whereIn('id', array_keys($articlesParLigne))->update(['article_id' => null]);

            foreach ($tachesData as $tacheData) {
                /** @var ControleExecTache $ligne */
                $ligne = $lignesById[$tacheData['id']];

                if ($ligne->type_snapshot === 'COMPOSANT') {
                    ControleExecTache::whereKey($ligne->id)->update(['article_id' => $articlesParLigne[$ligne->id]]);
                    continue;
                }

                [$statut, $valueMeasured, $valueInRange] = self::processResultat(
                    $ligne->nom_snapshot,
                    $ligne->type_snapshot,
                    $ligne->value_min_snapshot !== null ? (float) $ligne->value_min_snapshot : null,
                    $ligne->value_max_snapshot !== null ? (float) $ligne->value_max_snapshot : null,
                    $ligne->obligatoire_snapshot,
                    $tacheData,
                );

                $ligne->update([
                    'statut'         => $statut,
                    'value_measured' => $valueMeasured,
                    'value_in_range' => $valueInRange,
                    'remarque'       => $tacheData['remarque'] ?? null,
                ]);
            }

            return $exec->load(['controle', 'execTaches.article', 'executeur:id,nom,prenom']);
        });
    }

    /**
     * Article à enregistrer sur une ligne COMPOSANT. Un article inchangé n'est pas
     * revérifié : on doit pouvoir corriger une exécution ancienne dont l'article est
     * depuis inactif ou dont le type n'est plus accepté. Un nouvel article suit les
     * règles de la création, ce qui suppose que la tâche existe encore comme composant.
     *
     * @param array{article_id?: int|string|null} $tacheData
     */
    private static function resoudreArticleLigne(ControleExecTache $ligne, array $tacheData, int $articleControleId): ?int
    {
        $articleId = isset($tacheData['article_id']) ? (int) $tacheData['article_id'] : null;

        if ($articleId === null) {
            if ($ligne->obligatoire_snapshot) {
                throw new ArrayException([], "Le composant « {$ligne->nom_snapshot} » est obligatoire");
            }

            return null;
        }

        if ($articleId === $ligne->article_id) {
            return $articleId;
        }

        if ($ligne->tache?->type !== 'COMPOSANT') {
            throw new ArrayException([], "Le composant « {$ligne->nom_snapshot} » a été retiré de la configuration : son article ne peut plus être remplacé");
        }

        self::validateArticleComposant(
            $ligne->tache->materielTypes->pluck('materiel_type_id')->all(),
            $articleId,
            $articleControleId,
            $ligne->nom_snapshot,
        );

        return $articleId;
    }

    /**
     * Échéance du prochain contrôle pour cette exécution : obligatoire pour un
     * contrôle PERIODIQUE (le front la pré-remplit à partir de la récurrence
     * du contrôle — cf. addMonthsIso côté APP — mais laisse l'utilisateur la
     * modifier, ex : un premier service véhicule à 5 ans puis tous les 2 ans),
     * sans objet pour un contrôle NON_PERIODIQUE (suivi par nombre
     * d'exécutions, pas par date), auquel cas toute valeur soumise est
     * ignorée.
     */
    private static function resolveDateEcheance(Controle $controle, ?string $submitted): ?string
    {
        if ($controle->recurrence_type !== 'PERIODIQUE') {
            return null;
        }

        if ($submitted === null) {
            throw new ArrayException([], "La date d'échéance du prochain contrôle est obligatoire pour un contrôle PERIODIQUE");
        }

        return $submitted;
    }

    /**
     * @param Collection<int, ControleTache> $tachesById
     * @param array<int, array{tache_id: int, statut: ?string, value_measured: ?float, remarque: ?string}> $tachesData
     */
    private static function enregistrerResultats(ControleExec $exec, Collection $tachesById, array $tachesData): void
    {
        foreach ($tachesData as $tacheData) {
            /** @var ControleTache $tache */
            $tache = $tachesById[$tacheData['tache_id']];
            $estComposant = $tache->type === 'COMPOSANT';

            [$statut, $valueMeasured, $valueInRange] = $estComposant
                ? [null, null, null]
                : self::processResultat(
                    $tache->nom,
                    $tache->type,
                    $tache->value_min !== null ? (float) $tache->value_min : null,
                    $tache->value_max !== null ? (float) $tache->value_max : null,
                    $tache->obligatoire,
                    $tacheData,
                );

            ControleExecTache::create([
                'controle_exec_id'     => $exec->id,
                'tache_id'             => $tache->id,
                'article_id'           => $estComposant ? ($tacheData['article_id'] ?? null) : null,
                'task_order_snapshot'  => $tache->order,
                'nom_snapshot'         => $tache->nom,
                'type_snapshot'        => $tache->type,
                'obligatoire_snapshot' => $tache->obligatoire,
                'unit_snapshot'        => $tache->type === 'NUMERIC' ? $tache->unit : null,
                'statut'               => $statut,
                'value_measured'       => $valueMeasured,
                'value_min_snapshot'   => $tache->type === 'NUMERIC' ? $tache->value_min : null,
                'value_max_snapshot'   => $tache->type === 'NUMERIC' ? $tache->value_max : null,
                'value_in_range'       => $valueInRange,
                'remarque'             => $estComposant ? null : ($tacheData['remarque'] ?? null),
            ]);
        }
    }

    /**
     * Vérifie les articles soumis pour les tâches COMPOSANT : obligatoire
     * renseigné, article valide, et aucun article utilisé deux fois.
     *
     * @param Collection<int, ControleTache> $tachesById
     * @param array<int, array{tache_id: int, article_id?: ?int}> $tachesData
     */
    private static function validateComposants(Collection $tachesById, array $tachesData, int $articleControleId): void
    {
        self::validateArticlesUniques($tachesData);

        foreach ($tachesData as $tacheData) {
            /** @var ControleTache $tache */
            $tache = $tachesById[$tacheData['tache_id']];
            if ($tache->type !== 'COMPOSANT') {
                continue;
            }

            $articleId = $tacheData['article_id'] ?? null;
            if ($articleId === null) {
                if ($tache->obligatoire) {
                    throw new ArrayException([], "Le composant « {$tache->nom} » est obligatoire");
                }
                continue;
            }

            self::validateArticleComposant(
                $tache->materielTypes->pluck('materiel_type_id')->all(),
                (int) $articleId,
                $articleControleId,
                $tache->nom,
            );
        }
    }

    /**
     * @param int[] $typesAcceptes
     */
    private static function validateArticleComposant(array $typesAcceptes, int $articleId, int $articleControleId, string $nomTache): void
    {
        $article = Article::find($articleId);

        if ($article === null) {
            throw new ArrayException([], "L'article choisi pour le composant « {$nomTache} » n'existe pas");
        }
        if ($articleId === $articleControleId) {
            throw new ArrayException([], "L'article contrôlé ne peut pas être utilisé comme composant « {$nomTache} »");
        }
        if ($article->supprime_le !== null) {
            throw new ArrayException([], "L'article choisi pour le composant « {$nomTache} » est supprimé");
        }
        if (!in_array($article->materiel_type_id, $typesAcceptes, true)) {
            throw new ArrayException([], "Le type de l'article choisi n'est pas accepté par le composant « {$nomTache} »");
        }
    }

    /**
     * Un article ne sert qu'une fois dans un même enregistrement.
     *
     * @param array<int, array{article_id?: ?int}> $tachesData
     */
    private static function validateArticlesUniques(array $tachesData): void
    {
        $articleIds = collect($tachesData)
            ->pluck('article_id')
            ->filter(fn ($articleId) => $articleId !== null)
            ->map(fn ($articleId) => (int) $articleId);

        if ($articleIds->count() !== $articleIds->unique()->count()) {
            throw new ArrayException([], "Un même article ne peut pas être utilisé plusieurs fois comme composant");
        }
    }

    /**
     * Traite un résultat soumis selon le type et les bornes de la tâche :
     * ceux de la tâche actuelle à la création, ceux figés sur la ligne en
     * modification.
     *
     * @param array{statut?: ?string, value_measured?: ?float} $tacheData
     * @return array{0: ?string, 1: ?float, 2: ?bool}
     */
    private static function processResultat(string $nomTache, string $type, ?float $min, ?float $max, bool $obligatoire, array $tacheData): array
    {
        if ($type === 'BOOLEAN') {
            if (!isset($tacheData['statut']) || !in_array($tacheData['statut'], ['OK', 'KO', 'NA'], true)) {
                throw new ArrayException([], "Statut invalide pour la tâche BOOLEAN « {$nomTache} » (attendu : OK, KO ou NA)");
            }

            return [$tacheData['statut'], null, null];
        }

        // NUMERIC
        if (!isset($tacheData['value_measured'])) {
            if (!$obligatoire) {
                return [null, null, null];
            }
            throw new ArrayException([], "Valeur mesurée obligatoire pour la tâche NUMERIC « {$nomTache} »");
        }

        $valueInRange = self::computeInRange((float) $tacheData['value_measured'], $min, $max);

        return [null, (float) $tacheData['value_measured'], $valueInRange];
    }

    private static function computeInRange(float $value, ?float $min, ?float $max): bool
    {
        if ($min === null && $max === null) {
            return true;
        }
        if ($min !== null && $max !== null) {
            return $value >= $min && $value <= $max;
        }
        if ($min !== null) {
            return $value >= $min;
        }
        return $value <= $max;
    }

    /**
     * Les ids soumis doivent correspondre exactement aux ids attendus (ni
     * manquant, ni en trop, ni en double).
     *
     * @param Collection<int, int> $attendus
     * @param Collection<int, mixed> $soumis
     */
    private static function validateIdsPresents(Collection $attendus, Collection $soumis, string $message): void
    {
        if ($attendus->sort()->values()->toArray() !== $soumis->sort()->values()->toArray()) {
            throw new ArrayException([], $message);
        }
    }

    public static function deleteExec(int $id): bool
    {
        return (bool) ControleExec::whereId($id)->delete();
    }

    /**
     * Pour chaque article ayant déjà été contrôlé pour ce contrôle : date et
     * nombre d'exécutions, échéance enregistrée sur la dernière exécution
     * (contrôle PERIODIQUE uniquement) et statut qui en découle — même calcul
     * que ControleBusiness::statutArticlePourControle, réutilisé ici pour ne
     * pas le réimplémenter — plus si l'article doit être considéré en échec :
     * dernière exécution non conforme (tâche KO ou valeur hors plage) OU
     * nombre d'exécutions maximum atteint — ce dernier cas s'applique même à
     * un contrôle sans tâche.
     *
     * Un article jamais contrôlé n'apparaît pas dans le résultat : à la charge
     * de l'appelant, qui connaît l'ensemble des articles éligibles au
     * contrôle, de lui attribuer le statut par défaut ("warning" pour un
     * contrôle PERIODIQUE, sinon aucun).
     *
     * @return Collection<int, object{article_id: int, derniere_execution: string, date_echeance: ?string, nb_executions: int, statut: ?string, dernier_controle_echec: bool}>
     */
    public static function getDernieresExecutionsParArticle(int $controleId): Collection
    {
        $controle = Controle::findOrFail($controleId);

        $agregats = ControleExec::where('controle_id', $controleId)
            ->get(['article_id', 'executed_at', 'date_echeance'])
            ->groupBy('article_id')
            ->map(function (Collection $execs) {
                $derniere = $execs->sortByDesc('executed_at')->first();

                return (object) [
                    'article_id'         => $derniere->article_id,
                    'derniere_execution' => $derniere->executed_at->toDateTimeString(),
                    'date_echeance'      => $derniere->date_echeance?->toDateString(),
                    'nb_executions'      => $execs->count(),
                ];
            });

        $dernierExecParArticle = ControleExec::where('controle_id', $controleId)
            ->with('execTaches')
            ->get()
            ->groupBy('article_id')
            ->map(fn (Collection $execs) => $execs->sortByDesc('executed_at')->first());

        $maintenant = Carbon::now();

        return $agregats->map(function ($ligne) use ($dernierExecParArticle, $controle, $maintenant) {
            $dernierExec = $dernierExecParArticle->get($ligne->article_id);
            $echecTache = $dernierExec !== null && !$dernierExec->isConforme();
            $nbExecutionMaxAtteint = $controle->nb_execution_max !== null
                && $ligne->nb_executions >= $controle->nb_execution_max;

            $ligne->statut = ControleBusiness::statutArticlePourControle($controle, $ligne, $maintenant);
            $ligne->dernier_controle_echec = $echecTache || $nbExecutionMaxAtteint;

            return $ligne;
        });
    }

    /**
     * Un contrôle ne s'exécute que sur un article dont le type de matériel lui
     * est rattaché : sans ce garde-fou, une exécution enregistrée sur un article
     * arbitraire apparaîtrait dans son historique sans jamais être suivie par le
     * tableau de bord.
     */
    private static function validateArticleRattacheAuControle(Controle $controle, Article $article): void
    {
        $typeIds = $controle->materielTypes->pluck('materiel_type_id');

        if (!$typeIds->contains($article->materiel_type_id)) {
            throw new ArrayException([], "Le contrôle « {$controle->nom} » ne s'applique pas au type de matériel de cet article");
        }
    }

    private static function validateTriggerType(string $triggerType, string $recurrenceType): void
    {
        $allowed = match ($recurrenceType) {
            'PERIODIQUE'     => ['PERIODIQUE'],
            'NON_PERIODIQUE' => ['NON_PERIODIQUE'],
            default          => [],
        };

        if (!in_array($triggerType, $allowed, true)) {
            throw new ArrayException([], "Le trigger_type « {$triggerType} » ne correspond pas au type de récurrence du contrôle");
        }
    }
}
