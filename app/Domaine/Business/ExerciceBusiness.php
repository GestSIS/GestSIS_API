<?php

namespace App\Domaine\Business;

use App\Application\Typst\TypstTemplate;
use App\Application\Typst\TypstToPdfGenerator;
use App\Domaine\Exceptions\InvalidActionException;
use App\Domaine\Exceptions\ArrayException;
use App\Domaine\Exceptions\NotReportableException;
use App\Models\Civilite;
use App\Models\ConvocationParam;
use App\Models\ExcuseParam;
use App\Models\ExcuseType;
use App\Models\Exercice;
use App\Models\ExerciceComptable;
use App\Models\ExerciceCategorie;
use App\Models\ExerciceSapeur;
use App\Models\Fonction;
use App\Models\Localite;
use App\Models\Mutation;
use App\Models\Sapeur;
use App\Models\Sms;
use App\Models\Travail;
use Carbon\Carbon;
use Ds\Set;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExerciceBusiness
{
    // Statut:
    // 0 -> Annulé
    // 1 -> A saisir
    // 2 -> En attente de validation
    // 3 -> Disponible pour imputation
    // 4 -> Imputée
    public const EXERCICE_STATUT_ANNULE = 0;
    public const EXERCICE_STATUT_VIDE = 1;
    public const EXERCICE_STATUT_SAISI = 2;
    public const EXERCICE_STATUT_VALIDE = 3;
    public const EXERCICE_STATUT_IMPUTE = 4;

    public const EXCUSE_STATUT_AMENDEE = -2;
    public const EXCUSE_STATUT_REFUSEE = -1;
    public const EXCUSE_STATUT_A_TRAITER = 0;
    public const EXCUSE_STATUT_ACCEPTEE = 1;

    /**
     * Modifie le statut de l'exercice saisi si toutes les présences ont été saisies
     */
    public static function updateStatut($exerciceId)
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut == self::EXERCICE_STATUT_ANNULE || $statut > self::EXERCICE_STATUT_VALIDE) {
            return $statut;
        }

        // Check saisi des présences sont saisies
        $presences = ExerciceSapeur::where('exercice_id', $exerciceId)->get()->toArray();
        $presenceIncompletes = array_filter($presences, function ($p) {
            // Si convoqué alors une saisie doit être faite pour chaque sapeur
            return ($p['convoque'] ?? false) && !($p['present'] ?? false) && !($p['absent'] ?? false) && !($p['amende'] ?? false) && !($p['remplace'] ?? false) && !($p['excuse_type_id'] ?? null);
        });

        // Update statut si l'exercice est incomplet
        if (count($presenceIncompletes) > 0) {
            $statut = self::EXERCICE_STATUT_VIDE;
        } else {
            $statut = max($statut, self::EXERCICE_STATUT_SAISI);
        }

        self::updateExerciceById($exerciceId, ["statut" => $statut]);

        return $statut;
    }

    /**
     * Create a exercice
     *
     * @param $data
     * @throws ArrayException
     */
    public static function createExercice($data): Exercice
    {
        $data['statut'] = self::EXERCICE_STATUT_VIDE;

        $data['lieu'] ??= '';
        $data['communications'] ??= '';

        $exercice = new Exercice();
        $exercice->fill($data);
        $exercice->exercice_categorie_id = $data['exercice_categorie_id'];
        $exercice->exercice_comptable_id = $data['exercice_comptable_id'];
        $exercice->save();

        return $exercice;
    }

    /**
     * Duplique un exercice à une nouvelle date dans le même exercice comptable.
     * Seules les convocations des sapeurs et civils encore actifs sont reprises (pas les présences,
     * excuses, remarques ni travaux).
     *
     * @param array{date: string, designation: string, garder_sapeurs: bool} $data
     * @throws NotReportableException
     */
    public static function dupliquerExercice(int $exerciceId, array $data): Exercice
    {
        $exercice = Exercice::findOrFail($exerciceId);
        $exerciceComptable = ExerciceComptable::findOrFail($exercice->exercice_comptable_id);
        $date = Carbon::parse($data['date'])->toDateString();
        if ($date < $exerciceComptable->debut || $date > $exerciceComptable->fin) {
            throw new NotReportableException([], "La date doit être comprise dans l'exercice comptable.");
        }

        return DB::transaction(function () use ($exercice, $data, $date) {
            $copy = self::createExercice([
                ...$exercice->only(['heure', 'lieu', 'localite_id', 'communications', 'duree', 'exercice_categorie_id', 'exercice_comptable_id']),
                'date' => $date,
                'designation' => $data['designation'],
            ]);

            if ($data['garder_sapeurs']) {
                $sapeurIds = ExerciceSapeur::where('exercice_id', $exercice->id)
                    ->where('convoque', 1)
                    ->whereIn('sapeur_id', Sapeur::where('statut_sapeur', SapeurBusiness::STATUT_ACTIF)
                        ->orWhere('statut_civil', SapeurBusiness::STATUT_ACTIF)->select('id'))
                    ->pluck('sapeur_id');
                $now = now();
                ExerciceSapeur::insert($sapeurIds->map(fn(int $sapeurId): array => [
                    'exercice_id' => $copy->id,
                    'sapeur_id' => $sapeurId,
                    'convoque' => 1,
                    'present' => 0,
                    'remplace' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            return $copy;
        });
    }

    /**
     * Importe plusieurs exercices dans un exercice comptable, en tout ou rien :
     * une seule requête (donc une seule connexion à la base) au lieu d'un POST par exercice.
     *
     * @param array<int, array<string, mixed>> $exercices
     * @return array<int, Exercice>
     */
    public static function importExercices(int $exerciceComptableId, array $exercices): array
    {
        return DB::transaction(fn (): array => array_map(
            fn (array $data): Exercice => self::createExercice([...$data, 'exercice_comptable_id' => $exerciceComptableId]),
            $exercices,
        ));
    }

    private static function updateExerciceById($exerciceId, $data)
    {
        // Ne remplace que les valeurs null explicites : une mise à jour partielle (ex. statut) ne doit pas effacer ces champs
        foreach (['lieu', 'communications'] as $champ) {
            if (array_key_exists($champ, $data) && $data[$champ] === null) {
                $data[$champ] = '';
            }
        }

        $exercice = Exercice::findOrFail($exerciceId);
        $exercice->update($data);

        return $exercice;
    }

    public static function updatExercice($exerciceId, $data)
    {
        return self::updateExerciceById($exerciceId, $data);
    }

    public static function cancelExerciceById($exerciceId)
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut == self::EXERCICE_STATUT_ANNULE || $statut > self::EXERCICE_STATUT_VALIDE) {
            return $statut;
        }

        self::updateExerciceById($exerciceId, ["statut" => self::EXERCICE_STATUT_ANNULE]);
        return self::EXERCICE_STATUT_ANNULE;
    }

    public static function reactivateExerciceById($exerciceId)
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut != self::EXERCICE_STATUT_ANNULE) {
            return $statut;
        }

        self::updateExerciceById($exerciceId, ["statut" => self::EXERCICE_STATUT_VIDE]);
        $statut = self::updateStatut($exerciceId);
        return $statut;
    }

    public static function deleteExerciceById($exerciceId)
    {
        // Check pas déjà imputé
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut > self::EXERCICE_STATUT_VALIDE) {
            throw new InvalidActionException([], "Impossible de supprimer un exercice déjà imputé");
        }

        $justificatifs = ExerciceSapeur::where('exercice_id', '=', $exerciceId)
            ->whereNotNull('justificatif_path')
            ->where('justificatif_path', '<>', '')
            ->pluck('justificatif_path')
            ->all();

        DB::transaction(function () use ($exerciceId) {
            ExerciceSapeur::where('exercice_id', '=', $exerciceId)->delete();
            TravauxBusiness::supprimerLies('exercice_id', $exerciceId);
            // Garde la trace des SMS envoyés : détachés avant que le ON DELETE CASCADE ne les supprime
            Sms::where('exercice_id', '=', $exerciceId)->update(['exercice_id' => null]);
            Exercice::whereId($exerciceId)->delete();
        });

        // Après le commit : un fichier supprimé ne serait pas restauré par un rollback
        if ($justificatifs !== []) {
            Storage::delete($justificatifs);
        }
    }

    public static function validateExerciceById($exerciceId)
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut !== self::EXERCICE_STATUT_SAISI) {
            throw new ArrayException([], "Impossible de valider l'exercice.");
        }

        // Check saisi des présences sont saisies
        $presences = ExerciceSapeur::where('exercice_id', $exerciceId)->get()->toArray();
        $presenceIncompletes = array_filter($presences, function ($p) {
            // Si convoqué alors une saisie doit être faite pour chaque sapeur
            return ($p['convoque'] ?? false)
                && !($p['present'] ?? false)
                && !($p['absent'] ?? false)
                && !($p['amende'] ?? false)
                && !($p['remplace'] ?? false)
                && !($p['excuse_type_id'] ?? null);
        });
        if (count($presenceIncompletes)) {
            throw new ArrayException([], "Certains sapeurs convoqué sont incomplet");
        }

        // TODO: Valider les absences amendées ?? Non

        TravauxBusiness::controlerAucuneEnAttente('exercice_id', $exerciceId);

        return self::updateExerciceById($exerciceId, [
            "statut" => self::EXERCICE_STATUT_VALIDE
        ]);
    }

    /**
     * Annule la validation d'un exercice (retour à Saisi), pour permettre à
     * un titulaire de la permission de validation de corriger une erreur
     * sans devoir passer par l'annulation complète de l'exercice. Seul un
     * exercice fraîchement validé (pas encore imputé) peut être dévalidé.
     *
     * @throws ArrayException
     */
    public static function devaliderExerciceById($exerciceId)
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut !== self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([], "Impossible d'annuler la validation de l'exercice.");
        }

        self::updateExerciceById($exerciceId, ["statut" => self::EXERCICE_STATUT_SAISI]);
        return self::EXERCICE_STATUT_SAISI;
    }

    /**
     * Update presences à partir d'une liste complète saisie
     *
     * @param $data
     * @return Collection
     * @throws ArrayException
     */
    public static function updateSapeurPresences($presences, $hasValidationPermission)
    {
        $exerciceIds = array_map(fn($e) => $e['exercice_id'], $presences);

        // fetch exercices status
        $exercices = Exercice::whereIn('id', $exerciceIds)->get(['id', 'statut'])->toArray();
        $indexedExercice = [];
        foreach ($exercices as $exercice) {
            $indexedExercice[$exercice['id']] = $exercice['statut'];
        }

        foreach ($presences as $presence) {
            if ($presence['excuse_type_id'] == 0) {
                $presence['excuse_type_id'] = null;
            }

            // Check si statut de l'exercice
            $exerciceStatut = $indexedExercice[$presence['exercice_id']] ?? null;
            if ($exerciceStatut == null) {
                continue;
            }
            // Check si imputé
            if ($exerciceStatut === self::EXERCICE_STATUT_IMPUTE && $hasValidationPermission) {
                // Update uniquement de l'excuse type et amende
                $p = ExerciceSapeur::where([
                    ['id', '=', $presence['id']],
                    ['exercice_id', '=', $presence['exercice_id']],
                    ['present', '=', 0],
                ])->first();

                // Controller que le statut de present est compatible
                if ($p != null) {
                    ExerciceSapeur::where([
                        ['id', '=', $presence['id']],
                        ['sapeur_id', '=', $presence['sapeur_id']],
                        ['exercice_id', '=', $presence['exercice_id']],
                    ])->update([
                                'convoque' => $presence['convoque'],
                                'remplace' => $presence['remplace'],
                                'excuse_type_id' => $presence['excuse_type_id'],
                            ]);
                } else {
                    ExerciceSapeur::where([
                        ['id', '=', $presence['id']],
                        ['sapeur_id', '=', $presence['sapeur_id']],
                        ['exercice_id', '=', $presence['exercice_id']],
                    ])->update([
                                'convoque' => $presence['convoque'],
                            ]);
                }
            } else if ($exerciceStatut === self::EXERCICE_STATUT_ANNULE) {
                continue;
            } else if ($exerciceStatut === self::EXERCICE_STATUT_VALIDE && $hasValidationPermission || $exerciceStatut < self::EXERCICE_STATUT_VALIDE) {
                // Update all
                ExerciceSapeur::where([
                    ['id', '=', $presence['id']],
                    ['sapeur_id', '=', $presence['sapeur_id']],
                    ['exercice_id', '=', $presence['exercice_id']],
                ])->update([
                            'convoque' => $presence['convoque'],
                            'present' => $presence['present'],
                            'absent' => $presence['absent'],
                            'remplace' => $presence['remplace'],
                            'excuse_type_id' => $presence['excuse_type_id'],
                        ]);
            }
        }
    }

    public static function creerExcuse($sapeurId, $exerciceId, $excuse, $file, $sisKey)
    {
        $param = ExcuseParam::first();

        // Check que le module est activé
        $param = ExcuseParam::first();
        if (!$param || !$param->actif) {
            throw new ArrayException([], 'Module excuse non activé');
        }

        // Charger la présence
        $exerciceSapeur = ExerciceSapeur::with('exercice')
            ->where('sapeur_id', '=', $sapeurId)
            ->where('exercice_id', '=', $exerciceId)
            ->first();

        if (!$exerciceSapeur) {
            throw new ArrayException([], "Convocation introuvable");
        }

        // Check que le délai de réponse n'est pas dépassé
        $now = Carbon::now();
        $now->setTime(0, 0);

        if (Carbon::createFromFormat("Y-m-d", $exerciceSapeur->exercice->date)->addDays($param->delai_excuse)->lt($now)) {
            throw new ArrayException([], "Délai d'excuse expiré, $param->delai_excuse jours");
        }

        // Vérifier que le sapeur est convoqué à cet exercice
        if (!$exerciceSapeur->convoque) {
            throw new ArrayException([], "Vous n'êtes pas convoqué à cet exercice");
        }

        // Vérifier que l'excuse n'a pas encore été traité
        if ($exerciceSapeur->excuse_statut != self::EXCUSE_STATUT_A_TRAITER) {
            throw new ArrayException([], "Excuse déjà traitée, impossible de la modifier");
        }

        // Check si justificatif
        if ($file) {
            if ($exerciceSapeur->justificatif_path) {
                Storage::delete($exerciceSapeur->justificatif_path);
            }
            // Then add the new one
            $exerciceSapeur['justificatif_path'] = $file->store('documents/' . $sisKey . '/excuses');
            $exerciceSapeur['justificatif_filename'] = $file->getClientOriginalName();
        }

        $exerciceSapeur['excuse_type_id'] = $excuse['excuse_type_id'];
        $exerciceSapeur['remarque'] = $excuse['remarque'] ?? '';
        $exerciceSapeur['date_excuse'] = Carbon::now();

        // Créer excuse
        $exerciceSapeur->save();
        return $exerciceSapeur;
    }

    /**
     * Update presences à partir d'une liste complète saisie
     *
     * @param $data
     * @return Collection
     * @throws ArrayException
     */
    public static function updatePresences($exerciceId, $presences, bool $hasValidationPermission)
    {
        // Fetch exercice
        $exercice = Exercice::with("sapeurs")->whereId($exerciceId)->first();

        // Ignore si l'exercice n'existe plus
        if ($exercice == NULL) {
            return;
        }

        // Ignore si déjà imputé
        if ($exercice->statut === self::EXERCICE_STATUT_IMPUTE) {
            // FIXME: permettre le changement du type d'excuse/amende
            return;
        }

        // Ajout des sapeurs manquants
        $sapeursIdsActuel = new Set(array_map(function ($e) {
            return $e['sapeur_id'];
        }, $exercice->sapeurs->toArray()));

        $sapeursAjoutes = array_filter($presences, fn($e) => !$sapeursIdsActuel->contains($e['sapeur_id']));
        self::addSapeurs($exerciceId, $sapeursAjoutes, $hasValidationPermission);

        // Updated sapeurs
        $sapeursModifies = array_filter($presences, fn($e) => $sapeursIdsActuel->contains($e['sapeur_id']));
        self::updateSapeurs($exerciceId, $sapeursModifies, $hasValidationPermission);

        // On ignore les sapeurs déjà saisi mais non présent dans les présences envoyées

        // Modification du status
        self::updateStatut($exerciceId);
    }

    /**
     * Modification d'une présence d'un exercice
     *
     * @param $data
     * @return Collection
     * @throws ArrayException
     */
    public static function updatePresence($presenceId, $presence, $file, $hasValidationPermission, $sisKey)
    {
        $exerciceSapeur = ExerciceSapeur::with('exercice')->find($presenceId);

        // Ignore si l'exercice n'existe plus
        if ($exerciceSapeur == NULL) {
            return;
        }

        $exercice = $exerciceSapeur->exercice;
        $sapeurId = $exerciceSapeur->sapeur_id;
        $exerciceId = $exercice->id;

        // Ignore si déjà imputé
        if (!$hasValidationPermission && $exercice->statut >= self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([$exercice->statut], 'Permissions insuffisantes pour modifier les présences.');
        }

        // Check si pas déjà imputé
        if ($exercice->statut >= self::EXERCICE_STATUT_IMPUTE) {
            self::checkValiditeChangementsSiImpute($presenceId, $presence);
        }

        // Check si justificatif
        if ($file) {
            if ($exerciceSapeur->justificatif_path) {
                Storage::delete($exerciceSapeur->justificatif_path);
            }
            // Then add the new one
            $presence['justificatif_path'] = $file->store('documents/' . $sisKey . '/excuses');
            $presence['justificatif_filename'] = $file->getClientOriginalName();
        } else {
            $presence['justificatif_path'] = $exerciceSapeur->justificatif_path;
            $presence['justificatif_filename'] = $exerciceSapeur->justificatif_filename;
        }

        // Changement de la présence
        {
            if ($presence['present'] == true || $presence['remplace'] == true) {
                $presence['excuse_statut'] = ExerciceBusiness::EXCUSE_STATUT_A_TRAITER;
            }

            $nouvelExcuseTypeId = $presence['excuse_type_id'] == 0 ? null : $presence['excuse_type_id'];
            $estNouvelleExcuse = $exerciceSapeur->excuse_type_id === null && $nouvelExcuseTypeId !== null;

            // Permission: Saisie présence
            ExerciceSapeur
                ::where('exercice_id', $exerciceId)
                ->whereId($presenceId)
                ->update([
                    'convoque' => $presence['convoque'],
                    'present' => $presence['present'],
                    'absent' => $presence['absent'],
                    'remplace' => $presence['remplace'],

                    ...($hasValidationPermission ? [
                        'excuse_type_id' => $nouvelExcuseTypeId,
                        'excuse_statut' => $presence['excuse_statut'],

                        'remarque' => $presence['remarque'] ?? '',
                        'justificatif_path' => $presence['justificatif_path'],
                        'justificatif_filename' => $presence['justificatif_filename'],
                        'justification' => $presence['justification'] ?? '',
                        ...($estNouvelleExcuse ? ['date_excuse' => Carbon::now()] : []),
                    ] : [])
                ]);
        }

        return self::updateStatut($exerciceId);
    }

    private static function checkValiditeChangementsSiImpute($exerciceSapeurId, $presenceEffective)
    {
        // check que les modifications n'ont lieu que sur l'excuse type, remplacé ou amende
        $presenceReference = ExerciceSapeur
            ::find($exerciceSapeurId);

        // Check si d'autres modifications sont proposées
        if ($presenceEffective['present'] != $presenceReference['present']) {
            throw new ArrayException([], 'Permissions insuffisantes pour modifier les présences.');
        }
    }

    /**
     * Ajout de sapeurs à un exercice
     *
     * @param $data
     * @return Collection
     * @throws ArrayException
     */
    public static function addSapeurs($exerciceId, $sapeurs, bool $hasValidationPermission)
    {
        // Check pas déjà imputé
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut == self::EXERCICE_STATUT_ANNULE || $statut > self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([], 'Impossible de modifier un exercice déjà imputé');
        }
        if (!$hasValidationPermission && $statut >= self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([$statut], 'Permissions insuffisantes pour modifier les présences.');
        }

        // Check sapeur not duplicated
        $ids = array_map(function ($sap) {
            return $sap['sapeur_id'];
        }, ExerciceSapeur::where('exercice_id', $exerciceId)->get()->toArray());

        $sapeurFiltered = array_filter($sapeurs, fn($sap) => !in_array($sap['sapeur_id'], $ids));

        foreach ($sapeurFiltered as $sapeur) {
            self::addSapeurToExercice($exerciceId, $sapeur);
        }

        return self::updateStatut($exerciceId);
    }

    public static function addSapeurToExercice($exerciceId, $data)
    {
        $sapeur = new ExerciceSapeur();
        $sapeur->fill($data);
        $sapeur->exercice_id = $exerciceId;
        $sapeur->sapeur_id = $data['sapeur_id'];
        $sapeur->save();
        return $sapeur->toArray();
    }

    /**
     * Convoque ou déconvoque plusieurs sapeurs d'un exercice
     *
     * @param array<int, int> $sapeurIds
     * @throws ArrayException
     */
    public static function updateConvocations(int $exerciceId, array $sapeurIds, bool $convoque, bool $hasValidationPermission): int
    {
        $statut = Exercice::findOrFail($exerciceId)->statut;
        if ($statut == self::EXERCICE_STATUT_ANNULE || $statut > self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([], 'Impossible de modifier un exercice déjà imputé');
        }
        if (!$hasValidationPermission && $statut >= self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([$statut], 'Permissions insuffisantes pour modifier les présences.');
        }

        $presences = ExerciceSapeur::where('exercice_id', $exerciceId)->whereIn('sapeur_id', $sapeurIds);
        if ($presences->count() !== count($sapeurIds)) {
            throw new ArrayException([], "Certains sapeurs ne font pas partie de l'exercice.");
        }

        $presences->update(['convoque' => $convoque]);

        return self::updateStatut($exerciceId);
    }

    /**
     * Modification de sapeurs d'un exercice
     *
     * @param $data
     * @return Collection
     * @throws ArrayException
     */
    public static function updateSapeurs($exerciceId, $sapeurs, $hasValidationPermission)
    {
        // FIXME: update sapeurs d'un exercice
        // Check pas déjà imputé
        $statut = Exercice::findOrFail($exerciceId)->statut;

        if (!$hasValidationPermission && $statut >= self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([$statut], 'Permissions insuffisantes pour modifier les présences.');
        }

        // Exercice imputé : seuls l'excuse, le remplacement et l'amende restent modifiables
        if ($statut >= self::EXERCICE_STATUT_IMPUTE) {
            $presencesActuelles = ExerciceSapeur
                ::where('exercice_id', $exerciceId)
                ->get()
                ->keyBy('sapeur_id');

            foreach ($sapeurs as $sapeur) {
                $presenceActuelle = $presencesActuelles->get($sapeur['sapeur_id']);
                if ($presenceActuelle === null || $presenceActuelle->present != $sapeur['present']) {
                    throw new ArrayException([], 'Permissions insuffisantes pour modifier les présences.');
                }
            }
        }

        $anciensExcuseTypeIds = ExerciceSapeur::where('exercice_id', $exerciceId)
            ->whereIn('id', array_column($sapeurs, 'id'))
            ->pluck('excuse_type_id', 'id');

        foreach ($sapeurs as $sapeur) {
            $ancienExcuseTypeId = $anciensExcuseTypeIds[$sapeur['id']] ?? null;
            $estNouvelleExcuse = ($ancienExcuseTypeId === null || $ancienExcuseTypeId === 0)
                && $sapeur['excuse_type_id'] !== null && $sapeur['excuse_type_id'] !== 0;

            ExerciceSapeur
                ::where('exercice_id', $exerciceId)
                ->whereId($sapeur['id'])
                ->update([
                    'convoque' => $sapeur['convoque'],
                    'present' => $sapeur['present'],
                    'absent' => $sapeur['absent'],
                    'remplace' => $sapeur['remplace'],
                    'excuse_type_id' => $sapeur['excuse_type_id'],
                    ...(array_key_exists('excuse_statut', $sapeur) ? ['excuse_statut' => $sapeur['excuse_statut']] : []),
                    ...($estNouvelleExcuse ? ['date_excuse' => Carbon::now()] : [])
                ]);

        }

        return self::updateStatut($exerciceId);
    }

    /**
     * Suppression d'une excuse
     *
     * @param $data
     */
    public static function removeExcuse($sapeurId, $exerciceId, $hasValidationPermission)
    {
        $exerciceSapeur = ExerciceSapeur::with('exercice')->where([
            ['sapeur_id', '=', $sapeurId],
            ['exercice_id', '=', $exerciceId]
        ])->first();

        // Ignore si l'exercice n'existe plus
        if ($exerciceSapeur == NULL) {
            return;
        }

        $exercice = $exerciceSapeur->exercice;

        // Ignore si déjà imputé
        if (!$hasValidationPermission && ($exercice->statut >= self::EXERCICE_STATUT_VALIDE || $exerciceSapeur->excuse_statut != self::EXCUSE_STATUT_A_TRAITER)) {
            throw new ArrayException([$exercice->statut], 'Permissions insuffisantes pour supprimer cette excuse.');
        }

        // Suppression justificatif
        if ($exerciceSapeur->justificatif_path) {
            Storage::delete($exerciceSapeur->justificatif_path);
        }

        // Then add the new one
        $exerciceSapeur->justificatif_path = '';
        $exerciceSapeur->justificatif_filename = '';
        $exerciceSapeur->excuse_type_id = null;
        $exerciceSapeur->date_validation = null;
        $exerciceSapeur->date_excuse = null;
        $exerciceSapeur->remarque = '';
        $exerciceSapeur->justification = '';
        $exerciceSapeur->save();
        return self::sapeurOfExerciceById($exerciceId, $sapeurId);
    }

    /**
     * Suppression de sapeurs d'un exercice
     *
     * @param $data
     */
    public static function removeSapeurs($exerciceId, $ids, bool $hasValidationPermission)
    {
        // Check pas déjà imputé
        $exercice = Exercice::findOrFail($exerciceId);
        $statut = $exercice->statut;
        if ($statut == self::EXERCICE_STATUT_ANNULE || $statut > self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([], 'Impossible de modifier un exercice déjà imputé');
        }
        if (!$hasValidationPermission && $statut >= self::EXERCICE_STATUT_VALIDE) {
            throw new ArrayException([$statut], 'Permissions insuffisantes pour modifier les présences.');
        }

        // FIXME: Supprimer excuse si existante

        self::cancelSmsOfDepartedSapeurs($exercice, $ids);
        ExerciceSapeur::where('exercice_id', $exerciceId)
            ->whereIn('sapeur_id', $ids)
            ->delete();

        return self::updateStatut($exerciceId);
    }

    /**
     * Annule les SMS planifiés de l'exercice pour les sapeurs sortis avant sa date :
     * une mutation terminée avant l'exercice et aucune mutation en cours à cette date.
     *
     * @param array<int, int> $sapeurIds
     */
    private static function cancelSmsOfDepartedSapeurs(Exercice $exercice, array $sapeurIds): void
    {
        $date = Carbon::parse($exercice->date)->toDateString();
        $activeSapeurIds = Mutation::whereIn('sapeur_id', $sapeurIds)
            ->where('incorporation', '<=', $date)
            ->where(fn($query) => $query->whereNull('sortie')->orWhere('sortie', '>=', $date))
            ->pluck('sapeur_id');
        $departedSapeurIds = Mutation::whereIn('sapeur_id', $sapeurIds)
            ->where('sortie', '<', $date)
            ->whereNotIn('sapeur_id', $activeSapeurIds)
            ->distinct()
            ->pluck('sapeur_id')
            ->all();

        if ($departedSapeurIds !== []) {
            AspsmsBusiness::cancelPendingForSapeurs($exercice->id, $departedSapeurIds);
        }
    }

    public static function supprimerConvocations($sapeurId, $exercicesIds)
    {
        $exercices = Exercice::whereIn('id', $exercicesIds)->get();
        if ($exercices->contains('statut', self::EXERCICE_STATUT_IMPUTE)) {
            throw new ArrayException([], 'Impossible de modifier un exercice déjà imputé');
        }

        foreach ($exercices as $exercice) {
            self::cancelSmsOfDepartedSapeurs($exercice, [$sapeurId]);
        }
        ExerciceSapeur::where('sapeur_id', $sapeurId)
            ->whereIn('exercice_id', $exercicesIds)
            ->delete();
        return true;
    }

    public static function listeSapeurOfExerciceById($exerciceId, $hasPresencePermission = false)
    {
        $champs = [
            'id',
            'created_at',
            'updated_at',
            'sapeur_id',
            'exercice_id',
            'excuse_type_id',
            'convoque',
            'present',
            'remplace',
            'absent',
            'excuse_statut',
            'date_excuse',
            'justificatif_path',
            'date_validation',
        ];
        // Fiches de travail liées à l'exercice, par sapeur (remplacent les heures supplémentaires)
        $travaux = Travail::where('exercice_id', $exerciceId)->get()->toArray();
        $sapeurs = ExerciceSapeur::where('exercice_id', $exerciceId)
            ->get($hasPresencePermission ? '*' : $champs)->toArray();

        $dictionary = [];
        foreach ($sapeurs as $sapeur) {
            $dictionary[$sapeur['sapeur_id']] = $sapeur;
            $dictionary[$sapeur['sapeur_id']]['travaux'] = [];
            // Compatibilité : l'appli mobile (versions antérieures aux fiches de travail) lit encore `heures`
            $dictionary[$sapeur['sapeur_id']]['heures'] = [];
        }
        foreach ($travaux as $travail) {
            if (!array_key_exists($travail['sapeur_id'], $dictionary)) {
                $dictionary[$travail['sapeur_id']] = [
                    'sapeur_id' => $travail['sapeur_id'],
                    'convoque' => False,
                    'present' => False,
                    'absent' => False,
                    'remplace' => False,
                    'excuse_type_id' => null,
                    'travaux' => [],
                    'heures' => [],
                ];
            }
            $dictionary[$travail['sapeur_id']]['travaux'][] = $travail;
        }
        return array_values($dictionary);
    }

    public static function sapeurOfExerciceById($exerciceId, $sapeurId)
    {
        $travaux = Travail::where('exercice_id', $exerciceId)
            ->where('sapeur_id', $sapeurId)
            ->get()->toArray();
        $sapeur = ExerciceSapeur::where('exercice_id', $exerciceId)
            ->where('sapeur_id', $sapeurId)
            ->first();

        if (!$sapeur) {
            $sapeur = [
                'convoque' => False,
                'present' => False,
                'absent' => False,
                'remplace' => False,
                'excuse_type_id' => null,
            ];
        } else {
            $sapeur = $sapeur->toArray();
        }
        $sapeur['travaux'] = $travaux;
        // Compatibilité : l'appli mobile (versions antérieures aux fiches de travail) lit encore `heures`
        $sapeur['heures'] = [];

        return $sapeur;
    }

    public static function convoquer($exerciceComptableId, array $sapeurIds, string $sisKey)
    {
        $civilites = Civilite::all();
        $localites = Localite::all();
        $categories = ExerciceCategorie::all();
        $params = ConvocationParam::first();

        $exercices = Exercice::with('sapeurs')->where('exercice_comptable_id', $exerciceComptableId)->orderBy('date')->orderBy('heure')->get();
        $sapeurs = array_values(array_unique(
            array_merge(...array_map(
                fn($e) => array_map(fn($c) => $c['sapeur_id'], $e['sapeurs']),
                $exercices->toArray()
            ))
        ));
        if (count($sapeurIds) > 0) {
            $sapeurs = array_intersect($sapeurs, $sapeurIds);
        }
        $sapeurs = Sapeur::whereIn('id', $sapeurs)->orderBy('nom')->orderBy('prenom')->get(['id', 'nom', 'prenom', 'civilite_id', 'no_rue', 'rue', 'localite_id']);
        if ($sapeurs->isEmpty()) {
            throw new ArrayException([], "Aucun sapeur convoqué à un exercice de cet exercice comptable.");
        }

        $civilitesMap = [];
        $localitesMap = [];
        $categoriesMap = [];
        $sapeursMap = [];
        $exercicesMap = [];
        foreach ($civilites as $e) {
            $civilitesMap[$e->id] = $e->forme_politesse;
        }
        foreach ($localites as $e) {
            // La localité "-" ne représente aucun lieu
            $designation = $e->designation === '-' ? '' : $e->designation;
            $localitesMap[$e->id] = [
                'complete' => trim($e->npa . ' ' . $designation),
                'designation' => $designation,
            ];
        }
        foreach ($categories as $e) {
            $categoriesMap[$e->id] = $e->designation;
        }
        foreach ($sapeurs as $e) {
            $sapeur = $e->toArray();
            $sapeur['exercices'] = [];
            $sapeursMap[$e->id] = $sapeur;
        }
        foreach ($exercices as $e) {
            foreach ($e['sapeurs'] as $s) {
                if (array_key_exists(strval($s->sapeur_id), $sapeursMap)) {
                    $sapeursMap[strval($s->sapeur_id)]['exercices'][] = $s->toArray();
                }
            }
            $exercicesMap[$e->id] = $e;
        }

        $logoPath = SisParamBusiness::getLogo($sisKey);
        $content = TypstToPdfGenerator::generateDocument(
            TypstTemplate::Convocations,
            [
                "params" => $params ?? [],
                "sapeurs" => $sapeursMap,
                "exercices" => $exercicesMap,
                "civilites" => $civilitesMap,
                "localites" => $localitesMap,
                "categories" => $categoriesMap,
            ],
            $logoPath
        );
        return response()->streamDownload(
            function () use ($content) {
                echo $content;
            },
            'convocations.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public static function listeAppel($exerciceId, string $sisKey)
    {
        $exercice = Exercice::with(['sapeurs', 'localite'])->findOrFail($exerciceId)->toArray();

        $now = Carbon::now();
        $oneMonthFurther = Carbon::now()->addMonths(1);
        $sapeurs = Sapeur::with([
            'permis',
            'fonctions' => function ($query) use ($oneMonthFurther, $now) {
                $query->where('debut', '<=', $oneMonthFurther)->where(function ($query) use ($now) {
                    $query->where('fin', '=', null)
                        ->orWhere('fin', '>=', $now);
                });
            }
        ])->orderBy('nom_prenom')->get([
                    'id',
                    'nom',
                    'prenom',
                    'email',
                    'localite_id',
                    'fonction_id',
                    'grade_id',
                    'civilite_id',
                    'date_naissance',
                    'annee_incorporation',
                    DB::raw("CONCAT(nom, ' ', prenom) AS nom_prenom")
                ])->toArray();

        $exercice['sapeurs'] = array_map(function ($s) use ($sapeurs) {
            $id = $s['sapeur_id'];
            $sap = array_values(array_filter($sapeurs, fn($sapeur) => $sapeur['id'] == $id))[0];
            $s['excuse_type_id'] = $s['excuse_type_id'] ?? -1;
            $s['display'] = $sap['nom_prenom'];
            $s['fonction_id'] = $sap['fonction_id'] ?? 0;
            return $s;
        }, array_values($exercice['sapeurs']));

        usort($exercice['sapeurs'], function ($a, $b) {
            return strcmp($a['display'], $b['display']);
        });

        $excuses = ExcuseType::get();
        $excusesMap = [];
        foreach ($excuses as $excuse) {
            $excusesMap[$excuse->id] = $excuse->designation;
        }

        $fonctions = Fonction::get();
        $fonctionsMap = [];
        foreach ($fonctions as $fonction) {
            $fonctionsMap[$fonction->id] = $fonction->nom;
        }

        $logoPath = SisParamBusiness::getLogo($sisKey);
        $content = TypstToPdfGenerator::generateDocument(
            TypstTemplate::ListeAppel,
            ["exercice" => $exercice, "fonctions" => $fonctionsMap, "excuses" => $excusesMap],
            $logoPath
        );
        return response()->streamDownload(
            function () use ($content) {
                echo $content;
            },
            'liste-appel.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public static function listePresence($exerciceId, string $sisKey)
    {
        $exercice = Exercice::with(['sapeurs', 'localite'])->findOrFail($exerciceId)->toArray();

        $now = Carbon::now();
        $oneMonthFurther = Carbon::now()->addMonths(1);
        $sapeurs = Sapeur::with([
            'permis',
            'fonctions' => function ($query) use ($oneMonthFurther, $now) {
                $query->where('debut', '<=', $oneMonthFurther)->where(function ($query) use ($now) {
                    $query->where('fin', '=', null)
                        ->orWhere('fin', '>=', $now);
                });
            }
        ])->orderBy('nom_prenom')->get([
                    'id',
                    'nom',
                    'prenom',
                    'email',
                    'localite_id',
                    'fonction_id',
                    'grade_id',
                    'civilite_id',
                    'date_naissance',
                    'annee_incorporation',
                    DB::raw("CONCAT(nom, ' ', prenom) AS nom_prenom")
                ])->toArray();

        $exercice['sapeurs'] = array_map(function ($s) use ($sapeurs) {
            $id = $s['sapeur_id'];
            $sap = array_values(array_filter($sapeurs, fn($sapeur) => $sapeur['id'] == $id))[0];
            $s['excuse_type_id'] = $s['excuse_type_id'] ?? -1;
            $s['display'] = $sap['nom_prenom'];
            return $s;
        }, array_values($exercice['sapeurs']));

        usort($exercice['sapeurs'], function ($a, $b) {
            return strcmp($a['display'], $b['display']);
        });

        $excuses = ExcuseType::get();
        $excusesMap = [];
        foreach ($excuses as $excuse) {
            $excusesMap[$excuse->id] = $excuse->designation;
        }

        $logoPath = SisParamBusiness::getLogo($sisKey);
        $content = TypstToPdfGenerator::generateDocument(
            TypstTemplate::ListePresence,
            ["exercice" => $exercice, "excuses" => $excusesMap],
            $logoPath
        );
        return response()->streamDownload(
            function () use ($content) {
                echo $content;
            },
            'liste-presence.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }
}
