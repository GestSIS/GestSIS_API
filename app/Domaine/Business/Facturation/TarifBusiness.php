<?php

namespace App\Domaine\Business\Facturation;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\FacturationParam;
use App\Models\InterventionFacturation;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Tarif;
use App\Models\TarifGrille;
use App\Models\Travail;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Grilles de tarifs et leurs tarifs. Les factures émises ont leurs propres prix : modifier un
 * tarif ne change que les interventions pas encore facturées.
 */
class TarifBusiness
{
    public const SECTION_DIVERS = 0;
    public const SECTION_PERSONNEL = 1;
    public const SECTION_VEHICULE = 2;
    public const SECTION_MATERIEL = 3;
    public const SECTION_TRAVAIL = 4;

    /** Unités facturables par section : une composante dans une autre unité ne serait jamais facturée. */
    private const UNITES_PAR_SECTION = [
        self::SECTION_PERSONNEL => [ImputationBusiness::UNITE_HEURE],
        self::SECTION_VEHICULE => [ImputationBusiness::UNITE_FORFAIT, ImputationBusiness::UNITE_HEURE, ImputationBusiness::UNITE_KM],
        self::SECTION_MATERIEL => [ImputationBusiness::UNITE_PIECE, ImputationBusiness::UNITE_HEURE],
    ];

    /**
     * @param array<string, mixed> $data
     */
    public static function ajouterGrille(array $data): TarifGrille
    {
        return TarifGrille::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function modifierGrille(int $id, array $data): TarifGrille
    {
        $grille = TarifGrille::findOrFail($id);
        $grille->update($data);

        return $grille;
    }

    public static function supprimerGrille(int $id): void
    {
        $grille = TarifGrille::with('tarifs')->findOrFail($id);

        if (FacturationParam::where('tarif_grille_id', $id)->exists()) {
            throw new InvalidActionException(message: "Impossible de supprimer cette grille, c'est celle des paramètres de facturation.");
        }
        if (
            InterventionFacturation::where('tarif_grille_id', $id)->exists()
            || self::sontUtilises($grille->tarifs->modelKeys())
        ) {
            throw new InvalidActionException(message: 'Impossible de supprimer cette grille, elle est utilisée dans une intervention. Vous pouvez la désactiver.');
        }

        $grille->delete();
    }

    /**
     * Copie une grille avec ses tarifs et leurs composantes. La copie est active.
     */
    public static function dupliquerGrille(int $id, string $designation): TarifGrille
    {
        $grille = TarifGrille::with('tarifs.composantes')->findOrFail($id);

        return DB::transaction(function () use ($grille, $designation): TarifGrille {
            $copie = TarifGrille::create(['designation' => $designation, 'actif' => true]);
            foreach ($grille->tarifs as $tarif) {
                $copieTarif = $copie->tarifs()->create($tarif->only(['section', 'designation', 'tri', 'actif']));
                foreach ($tarif->composantes as $composante) {
                    $copieTarif->composantes()->create($composante->only(['designation', 'prix', 'type_unite_id', 'tri']));
                }
            }

            return $copie;
        });
    }

    /**
     * Ajoute un tarif à la fin de sa section.
     *
     * @param array<string, mixed> $data tarif et ses `composantes`
     */
    public static function ajouterTarif(int $grilleId, array $data): Tarif
    {
        $grille = TarifGrille::findOrFail($grilleId);
        self::verifierComposantes($data);

        return DB::transaction(function () use ($grille, $data): Tarif {
            $dernierTri = Tarif::where('tarif_grille_id', $grille->id)->where('section', $data['section'])->max('tri');
            $tarif = $grille->tarifs()->create([...Arr::except($data, 'composantes'), 'tri' => $dernierTri + 1]);
            $tarif->composantes()->createMany($data['composantes']);

            return $tarif;
        });
    }

    /**
     * Modifie un tarif et remplace ses composantes. S'il change de section, il est placé à la fin de la nouvelle.
     *
     * @param array<string, mixed> $data tarif et ses `composantes`
     */
    public static function modifierTarif(int $grilleId, int $id, array $data): Tarif
    {
        $tarif = Tarif::where('tarif_grille_id', $grilleId)->findOrFail($id);
        self::verifierComposantes($data);

        // Une fiche de travail reprend sa quantité telle quelle : l'unité du tarif choisi doit rester la sienne
        $uniteTravailChange = $tarif->section === self::SECTION_TRAVAIL
            && $tarif->composantes()->value('type_unite_id') !== (int) $data['composantes'][0]['type_unite_id'];
        if (((int) $data['section'] !== $tarif->section || $uniteTravailChange) && self::sontUtilises([$id])) {
            throw new InvalidActionException(message: "Impossible de changer la section ou l'unité de ce tarif, il est utilisé dans une intervention.");
        }

        return DB::transaction(function () use ($tarif, $data): Tarif {
            if ((int) $data['section'] !== $tarif->section) {
                $dernierTri = Tarif::where('tarif_grille_id', $tarif->tarif_grille_id)->where('section', $data['section'])->max('tri');
                $tarif->tri = $dernierTri + 1;
            }
            $tarif->update(Arr::except($data, 'composantes'));
            $tarif->composantes()->delete();
            $tarif->composantes()->createMany($data['composantes']);

            return $tarif;
        });
    }

    /**
     * Place le tarif à la position $tri de sa section : ceux situés entre son ancienne et sa
     * nouvelle position sont décalés d'un cran.
     */
    public static function deplacerTarif(int $grilleId, int $id, int $tri): void
    {
        DB::transaction(function () use ($grilleId, $id, $tri): void {
            $tarif = Tarif::where('tarif_grille_id', $grilleId)->lockForUpdate()->findOrFail($id);
            $section = Tarif::where('tarif_grille_id', $grilleId)->where('section', $tarif->section);

            if ($tri < $tarif->tri) {
                $section->whereBetween('tri', [$tri, $tarif->tri - 1])->increment('tri');
            } else {
                $section->whereBetween('tri', [$tarif->tri + 1, $tri])->decrement('tri');
            }
            $tarif->update(['tri' => $tri]);
        });
    }

    public static function supprimerTarif(int $grilleId, int $id): void
    {
        $tarif = Tarif::where('tarif_grille_id', $grilleId)->findOrFail($id);

        if (self::sontUtilises([$id])) {
            throw new InvalidActionException(message: 'Impossible de supprimer ce tarif, il est utilisé dans une intervention. Vous pouvez le désactiver.');
        }

        $tarif->delete();
    }

    /**
     * @param array<int, int> $tarifIds
     */
    private static function sontUtilises(array $tarifIds): bool
    {
        return InterventionFacturation::whereIn('tarif_personnel_id', $tarifIds)->exists()
            || InterventionVehicule::whereIn('tarif_id', $tarifIds)->exists()
            || InterventionMateriel::whereIn('tarif_id', $tarifIds)->exists()
            || Travail::whereIn('tarif_id', $tarifIds)->exists();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function verifierComposantes(array $data): void
    {
        // Une fiche de travail n'a qu'un statut de facturation, donc qu'un montant
        if ((int) $data['section'] === self::SECTION_TRAVAIL && count($data['composantes']) > 1) {
            throw new InvalidActionException(message: 'Un tarif de travail ne peut avoir qu\'une composante.');
        }

        $unites = self::UNITES_PAR_SECTION[$data['section']] ?? null;

        if ($unites !== null && array_diff(array_column($data['composantes'], 'type_unite_id'), $unites) !== []) {
            throw new InvalidActionException(message: "L'unité d'une composante ne convient pas à la section de ce tarif.");
        }
    }
}
