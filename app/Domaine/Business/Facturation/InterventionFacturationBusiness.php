<?php

namespace App\Domaine\Business\Facturation;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\TravauxBusiness;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\Ecriture;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\FacturationParam;
use App\Models\Intervention;
use App\Models\InterventionFacturation;
use App\Models\InterventionFacturationPosition;
use App\Models\InterventionMateriel;
use App\Models\InterventionSapeur;
use App\Models\InterventionVehicule;
use App\Models\Tarif;
use App\Models\Travail;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Préparation de la facture d'une intervention : décision de facturer, choix des tarifs,
 * positions, et lignes que donnerait la facture. En lecture seule dès qu'une facture existe.
 */
class InterventionFacturationBusiness
{
    // interventions.statut_facturation
    public const STATUT_A_DECIDER = 0;
    public const STATUT_A_FACTURER = 1;
    public const STATUT_NE_PAS_FACTURER = 2;
    public const STATUT_FACTUREE = 3;

    // Colonnes `facturation*` ; null = pas sur la facture
    public const FACTURATION_FACTURE = 1;
    public const FACTURATION_OFFERT = 2;

    /** facture_lignes.section d'une facture au forfait, en plus des sections des tarifs. */
    public const SECTION_FORFAIT = -1;

    /**
     * Décision de facturer ou non. La préparation est toujours conservée : on peut revenir sur la décision.
     */
    public static function modifierStatut(int $interventionId, int $statut): void
    {
        $intervention = Intervention::findOrFail($interventionId);
        self::controlerAucuneFacture($interventionId);

        $intervention->statut_facturation = $statut;
        $intervention->save();
    }

    /**
     * Crée la préparation avec les valeurs des paramètres, au forfait si le SIS n'a pas de grille.
     */
    public static function preparer(int $interventionId): void
    {
        $intervention = Intervention::findOrFail($interventionId);
        self::controlerAucuneFacture($interventionId);

        if ($intervention->statut_facturation !== self::STATUT_A_FACTURER) {
            throw new InvalidActionException(message: "Cette intervention n'est pas à facturer.");
        }
        if ($intervention->facturation()->exists()) {
            throw new InvalidActionException(message: 'La facture de cette intervention est déjà en préparation.');
        }

        $params = FacturationParam::first();
        if ($params === null) {
            throw new InvalidActionException(message: 'Les paramètres de facturation doivent être configurés au préalable.');
        }

        $date = Carbon::parse($intervention->date_debut)->format('d.m.Y');
        $intervention->facturation()->create([
            'forfait' => $params->tarif_grille_id === null,
            'montant_forfait' => $params->montant_forfait,
            'designation_forfait' => Str::limit("Intervention du $date — $intervention->objet", 240, '…') . ', forfait',
            'tarif_grille_id' => $params->tarif_grille_id,
            'debiteur' => $intervention->proprietaire,
            'compte_id' => $params->compte_id,
            'delai_paiement' => $params->delai_paiement,
        ]);
    }

    /**
     * Changer de grille remet à null les tarifs et les statuts des véhicules, du matériel et des travaux.
     *
     * @param array<string, mixed> $data
     */
    public static function modifier(int $interventionId, array $data): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $facturation->fill($data);
        $facturation->debiteur = $data['debiteur'] ?? '';

        if ($facturation->tarif_personnel_id !== null) {
            $tarif = Tarif::where('tarif_grille_id', $facturation->tarif_grille_id)
                ->where('section', TarifBusiness::SECTION_PERSONNEL)
                ->find($facturation->tarif_personnel_id);
            if ($tarif === null) {
                throw new InvalidActionException(message: "Ce tarif de personnel n'est pas dans la grille choisie.");
            }
        }

        DB::transaction(function () use ($facturation, $interventionId): void {
            if ($facturation->isDirty('tarif_grille_id')) {
                InterventionVehicule::where('intervention_id', $interventionId)
                    ->update(['tarif_id' => null, 'facturation_base' => null, 'facturation_heures' => null, 'facturation_km' => null]);
                InterventionMateriel::where('intervention_id', $interventionId)
                    ->update(['tarif_id' => null, 'facturation_quantite' => null, 'facturation_heures' => null]);
                Travail::where('intervention_id', $interventionId)
                    ->update(['tarif_id' => null, 'facturation' => null]);
            }
            $facturation->save();
        });
    }

    /**
     * Tarif et statuts d'un véhicule engagé. Un statut dont le tarif n'a pas l'unité est mis à null.
     *
     * @param int $id id de la ligne `intervention_vehicule`
     * @param array<string, mixed> $data
     */
    public static function modifierVehicule(int $interventionId, int $id, array $data): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $vehicule = InterventionVehicule::where('intervention_id', $interventionId)->findOrFail($id);

        $unites = collect();
        if ($data['tarif_id'] !== null) {
            $tarif = Tarif::with('composantes')
                ->where('tarif_grille_id', $facturation->tarif_grille_id)
                ->where('section', TarifBusiness::SECTION_VEHICULE)
                ->find($data['tarif_id']);
            if ($tarif === null) {
                throw new InvalidActionException(message: "Ce tarif de véhicule n'est pas dans la grille choisie.");
            }
            $unites = $tarif->composantes->pluck('type_unite_id');
        }

        $vehicule->tarif_id = $data['tarif_id'];
        $vehicule->facturation_base = $unites->contains(ImputationBusiness::UNITE_FORFAIT) ? $data['facturation_base'] : null;
        $vehicule->facturation_heures = $unites->contains(ImputationBusiness::UNITE_HEURE) ? $data['facturation_heures'] : null;
        $vehicule->facturation_km = $unites->contains(ImputationBusiness::UNITE_KM) ? $data['facturation_km'] : null;
        $vehicule->save();
    }

    /**
     * Tarif et statuts d'une ligne de matériel. Un statut dont le tarif n'a pas l'unité est mis à null.
     *
     * @param int $id id de la ligne `intervention_materiel`
     * @param array<string, mixed> $data
     */
    public static function modifierMateriel(int $interventionId, int $id, array $data): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $materiel = InterventionMateriel::where('intervention_id', $interventionId)->findOrFail($id);

        $unites = collect();
        if ($data['tarif_id'] !== null) {
            if ($materiel->materiel_type_id === null) {
                throw new InvalidActionException(message: "Ce matériel vient de l'ancienne liste et ne peut pas être facturé.");
            }
            $tarif = Tarif::with('composantes')
                ->where('tarif_grille_id', $facturation->tarif_grille_id)
                ->where('section', TarifBusiness::SECTION_MATERIEL)
                ->find($data['tarif_id']);
            if ($tarif === null) {
                throw new InvalidActionException(message: "Ce tarif de matériel n'est pas dans la grille choisie.");
            }
            $unites = $tarif->composantes->pluck('type_unite_id');
        }

        $materiel->tarif_id = $data['tarif_id'];
        $materiel->facturation_quantite = $unites->contains(ImputationBusiness::UNITE_PIECE) ? $data['facturation_quantite'] : null;
        $materiel->facturation_heures = $unites->contains(ImputationBusiness::UNITE_HEURE) ? $data['facturation_heures'] : null;
        $materiel->save();
    }

    /**
     * Tarif et statut d'une fiche de travail. Sans tarif, une fiche facturée ou offerte est au coût effectif.
     *
     * @param array<string, mixed> $data
     */
    public static function modifierTravail(int $interventionId, int $id, array $data): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $travail = Travail::with('travailType')->where('intervention_id', $interventionId)->findOrFail($id);

        if ($data['tarif_id'] !== null) {
            $tarif = Tarif::with('composantes')
                ->where('tarif_grille_id', $facturation->tarif_grille_id)
                ->where('section', TarifBusiness::SECTION_TRAVAIL)
                ->find($data['tarif_id']);
            if ($tarif === null) {
                throw new InvalidActionException(message: "Ce tarif de travail n'est pas dans la grille choisie.");
            }

            // La quantité de la fiche est dans l'unité de son type de travail
            $unite = $tarif->composantes->first()?->type_unite_id;
            if ($unite !== ImputationBusiness::UNITE_FORFAIT && $unite !== $travail->travailType->type_unite_id) {
                throw new InvalidActionException(message: "L'unité de ce tarif n'est pas celle de la fiche de travail.");
            }
        }

        $travail->tarif_id = $data['tarif_id'];
        $travail->facturation = $data['facturation'];
        $travail->save();
    }

    /**
     * Lignes que donnerait la facture si elle était émise maintenant, pas enregistrées.
     *
     * @return Collection<int, FactureLigne>
     */
    public static function lignes(int $interventionId): Collection
    {
        $facturation = InterventionFacturation::with(['positions', 'tarifPersonnel.composantes'])
            ->where('intervention_id', $interventionId)
            ->firstOrFail();

        if ($facturation->forfait) {
            return collect([new FactureLigne([
                'tri' => 1,
                'section' => self::SECTION_FORFAIT,
                'designation' => $facturation->designation_forfait,
                'quantite' => 1,
                'type_unite_id' => ImputationBusiness::UNITE_FORFAIT,
                'prix' => $facturation->montant_forfait,
                'total' => $facturation->montant_forfait,
                'facturation' => self::FACTURATION_FACTURE,
            ])]);
        }

        $lignes = collect([
            ...self::lignesPersonnel($facturation),
            ...self::lignesVehicules($interventionId),
            ...self::lignesMateriels($interventionId),
            ...self::lignesTravaux($interventionId),
            ...self::lignesPositions($facturation),
        ]);
        foreach ($lignes as $index => $ligne) {
            $ligne->tri = $index + 1;
        }

        return $lignes;
    }

    /**
     * PDF de la facture qui serait émise aujourd'hui : sans numéro, et rien n'est enregistré.
     */
    public static function apercu(int $interventionId, string $sisKey): StreamedResponse
    {
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $lignes = self::lignes($interventionId);

        $facture = new Facture([
            'numero' => null,
            'intervention_id' => $interventionId,
            'total' => $lignes->where('facturation', self::FACTURATION_FACTURE)->sum('total'),
            'statut' => FactureBusiness::STATUT_EMISE,
            'debiteur' => $facturation->debiteur,
            'reference_debiteur' => $facturation->reference_debiteur,
            'remarque' => $facturation->remarque,
            'date_emission' => Carbon::today(),
            'date_echeance' => Carbon::today()->addDays($facturation->delai_paiement),
        ]);
        $facture->setRelation('lignes', $lignes);

        return FactureBusiness::genererPdf($facture, $sisKey, 'facture-apercu.pdf');
    }

    /**
     * Ajoute toutes les positions, ou aucune en cas d'erreur.
     *
     * @param array<int, array<string, mixed>> $positions
     * @return Collection<int, InterventionFacturationPosition>
     */
    public static function ajouterPositions(int $interventionId, array $positions): Collection
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();

        return DB::transaction(fn () => $facturation->positions()->createMany($positions));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function modifierPosition(int $interventionId, int $id, array $data): InterventionFacturationPosition
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $position = $facturation->positions()->findOrFail($id);
        $position->update($data);

        return $position;
    }

    public static function supprimerPosition(int $interventionId, int $id): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $position = $facturation->positions()->findOrFail($id);
        $position->delete();

        if ($position->justificatif_path !== null) {
            Storage::delete($position->justificatif_path);
        }
    }

    public static function telechargerJustificatif(int $interventionId, int $id): StreamedResponse
    {
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $position = $facturation->positions()->whereNotNull('justificatif_path')->findOrFail($id);

        return Storage::download($position->justificatif_path, $position->justificatif_filename);
    }

    /**
     * Ajoute ou remplace le justificatif d'une position.
     */
    public static function ajouterJustificatif(int $interventionId, int $id, UploadedFile $file, string $sisKey): InterventionFacturationPosition
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $position = $facturation->positions()->findOrFail($id);
        $oldPath = $position->justificatif_path;

        $position->update([
            'justificatif_path' => $file->store("documents/$sisKey/facturation"),
            'justificatif_filename' => $file->getClientOriginalName(),
        ]);

        if ($oldPath !== null) {
            Storage::delete($oldPath);
        }

        return $position;
    }

    public static function supprimerJustificatif(int $interventionId, int $id): void
    {
        self::controlerAucuneFacture($interventionId);
        $facturation = InterventionFacturation::where('intervention_id', $interventionId)->firstOrFail();
        $position = $facturation->positions()->findOrFail($id);
        $path = $position->justificatif_path;

        if ($path !== null) {
            $position->update(['justificatif_path' => null, 'justificatif_filename' => null]);
            Storage::delete($path);
        }
    }

    private static function controlerAucuneFacture(int $interventionId): void
    {
        if (Facture::where('intervention_id', $interventionId)->exists()) {
            throw new InvalidActionException(message: 'Cette intervention a déjà une facture, sa préparation ne peut plus être modifiée.');
        }
    }

    /**
     * Une seule ligne pour tout le personnel. Avec un tarif : heures des présences.
     * Au coût effectif : Total effectif payé pour les présences.
     *
     * @return array<int, FactureLigne>
     */
    private static function lignesPersonnel(InterventionFacturation $facturation): array
    {
        if ($facturation->facturation_personnel === null) {
            return [];
        }

        $presences = InterventionSapeur::where('intervention_id', $facturation->intervention_id)->where('piquet', false)->get();
        $nombre = $presences->unique('sapeur_id')->count();
        $designation = $nombre > 1 ? "Personnel engagé ($nombre personnes)" : "Personnel engagé ($nombre personne)";

        if ($facturation->tarif_personnel_id === null) {
            return [new FactureLigne([
                'section' => TarifBusiness::SECTION_PERSONNEL,
                'designation' => $designation,
                'total' => ImputationBusiness::arrondi_5_centimes(Ecriture::where('intervention_id', $facturation->intervention_id)->whereNull('travail_id')->sum('total')),
                'facturation' => $facturation->facturation_personnel,
            ])];
        }

        $minutes = 0;
        foreach ($presences as $presence) {
            $minutes += Carbon::parse($presence->debut)->diffInMinutes($presence->fin);
        }
        $heures = round($minutes / 60, 2);

        $lignes = [];
        foreach ($facturation->tarifPersonnel->composantes as $composante) {
            $lignes[] = new FactureLigne([
                'section' => TarifBusiness::SECTION_PERSONNEL,
                'designation' => $designation,
                'quantite' => $heures,
                'type_unite_id' => $composante->type_unite_id,
                'prix' => $composante->prix,
                'total' => ImputationBusiness::arrondi_5_centimes($heures * $composante->prix),
                'facturation' => $facturation->facturation_personnel,
            ]);
        }

        return $lignes;
    }

    /**
     * Une ligne par composante facturée ou offerte. Des heures ou des km non renseignés ne donnent aucune ligne.
     *
     * @return array<int, FactureLigne>
     */
    private static function lignesVehicules(int $interventionId): array
    {
        $vehicules = InterventionVehicule::with(['vehicule', 'tarif.composantes'])
            ->where('intervention_id', $interventionId)
            ->whereNotNull('tarif_id')
            ->orderBy('id')
            ->get();

        $lignes = [];
        foreach ($vehicules as $vehicule) {
            foreach ($vehicule->tarif->composantes as $composante) {
                [$facturation, $quantite] = match ($composante->type_unite_id) {
                    ImputationBusiness::UNITE_FORFAIT => [$vehicule->facturation_base, 1],
                    ImputationBusiness::UNITE_HEURE => [$vehicule->facturation_heures, $vehicule->heures_engagement],
                    ImputationBusiness::UNITE_KM => [$vehicule->facturation_km, $vehicule->km],
                };
                if ($facturation === null || $quantite === null) {
                    continue;
                }

                $lignes[] = new FactureLigne([
                    'section' => TarifBusiness::SECTION_VEHICULE,
                    'intervention_vehicule_id' => $vehicule->id,
                    'titre' => $vehicule->vehicule->designation,
                    'designation' => $composante->designation,
                    'quantite' => $quantite,
                    'type_unite_id' => $composante->type_unite_id,
                    'prix' => $composante->prix,
                    'total' => ImputationBusiness::arrondi_5_centimes($quantite * $composante->prix),
                    'facturation' => $facturation,
                ]);
            }
        }

        return $lignes;
    }

    /**
     * Une ligne par composante facturée ou offerte. Des heures non renseignées ne donnent aucune ligne.
     *
     * @return array<int, FactureLigne>
     */
    private static function lignesMateriels(int $interventionId): array
    {
        $materiels = InterventionMateriel::avecDesignation()
            ->with('tarif.composantes')
            ->where('intervention_id', $interventionId)
            ->whereNotNull('tarif_id')
            ->get();

        $lignes = [];
        foreach ($materiels as $materiel) {
            foreach ($materiel->tarif->composantes as $composante) {
                [$facturation, $quantite] = match ($composante->type_unite_id) {
                    ImputationBusiness::UNITE_PIECE => [$materiel->facturation_quantite, $materiel->quantite],
                    ImputationBusiness::UNITE_HEURE => [$materiel->facturation_heures, $materiel->heures_utilisation],
                };
                if ($facturation === null || $quantite === null) {
                    continue;
                }

                $lignes[] = new FactureLigne([
                    'section' => TarifBusiness::SECTION_MATERIEL,
                    'intervention_materiel_id' => $materiel->id,
                    'titre' => $materiel->designation,
                    'designation' => $composante->designation,
                    'quantite' => $quantite,
                    'type_unite_id' => $composante->type_unite_id,
                    'prix' => $composante->prix,
                    'total' => ImputationBusiness::arrondi_5_centimes($quantite * $composante->prix),
                    'facturation' => $facturation,
                ]);
            }
        }

        return $lignes;
    }

    /**
     * Une ligne par fiche facturée ou offerte, sauf les fiches refusées.
     *
     * @return array<int, FactureLigne>
     */
    private static function lignesTravaux(int $interventionId): array
    {
        $travaux = Travail::with(['travailType', 'tarif.composantes'])
            ->withSum('ecritures', 'total')
            ->where('intervention_id', $interventionId)
            ->where('statut', '<>', TravauxBusiness::TRAVAIL_STATUT_INVALIDE)
            ->whereNotNull('facturation')
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $lignes = [];
        foreach ($travaux as $travail) {
            // Sans tarif : coût effectif
            if ($travail->tarif_id === null) {
                $lignes[] = new FactureLigne([
                    'section' => TarifBusiness::SECTION_TRAVAIL,
                    'travail_id' => $travail->id,
                    'designation' => $travail->travailType->designation,
                    'quantite' => $travail->quantite,
                    'type_unite_id' => $travail->travailType->type_unite_id,
                    'total' => ImputationBusiness::arrondi_5_centimes($travail->ecritures_sum_total ?? 0),
                    'facturation' => $travail->facturation,
                ]);
                continue;
            }

            // Un tarif de travail n'a qu'une composante
            $composante = $travail->tarif->composantes->firstOrFail();
            $quantite = $composante->type_unite_id === ImputationBusiness::UNITE_FORFAIT ? 1 : $travail->quantite;
            $lignes[] = new FactureLigne([
                'section' => TarifBusiness::SECTION_TRAVAIL,
                'travail_id' => $travail->id,
                'designation' => $travail->travailType->designation,
                'quantite' => $quantite,
                'type_unite_id' => $composante->type_unite_id,
                'prix' => $composante->prix,
                'total' => ImputationBusiness::arrondi_5_centimes($quantite * $composante->prix),
                'facturation' => $travail->facturation,
            ]);
        }

        return $lignes;
    }

    /**
     * Une ligne par position. Une information n'a ni quantité ni prix : son total est 0.
     *
     * @return array<int, FactureLigne>
     */
    private static function lignesPositions(InterventionFacturation $facturation): array
    {
        $lignes = [];
        foreach ($facturation->positions as $position) {
            $lignes[] = new FactureLigne([
                'section' => TarifBusiness::SECTION_DIVERS,
                'titre' => $position->titre,
                'designation' => $position->designation,
                'complement' => $position->complement,
                'quantite' => $position->quantite,
                'type_unite_id' => $position->type_unite_id,
                'prix' => $position->prix,
                'total' => $position->information ? 0 : ImputationBusiness::arrondi_5_centimes($position->quantite * $position->prix),
                'facturation' => $position->information ? null : self::FACTURATION_FACTURE,
            ]);
        }

        return $lignes;
    }
}
