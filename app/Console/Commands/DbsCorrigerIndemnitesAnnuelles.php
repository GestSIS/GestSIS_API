<?php

namespace App\Console\Commands;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\PaiementBusiness;
use App\Models\Decompte;
use App\Models\Ecriture;
use App\Models\ExerciceComptable;
use App\Models\Mutation;
use App\Models\Paiement;
use App\Models\Sapeur;
use App\Support\Sis;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compense les indemnités et frais annuels déjà payés en trop : recalcule ce qui était dû pour
 * l'exercice comptable, et crée un décompte avec une écriture de correction par écart. Les
 * cotisations AVS/AC retenues en trop sont rendues dans ce même décompte.
 *
 * Sans --appliquer, le décompte est simulé puis annulé : rien n'est enregistré.
 */
class DbsCorrigerIndemnitesAnnuelles extends Command
{
    protected $signature = 'dbs:corriger-indemnites-annuelles
                            {sis : SIS à corriger}
                            {annee : Année de l\'exercice comptable}
                            {--exclure=* : ID des sapeurs à ne pas corriger}
                            {--date= : Date du décompte (par défaut aujourd\'hui)}
                            {--appliquer : Créer le décompte}';

    protected $description = 'Liste les indemnités annuelles payées en trop et crée le décompte de correction';

    public function handle(): int
    {
        $sis = $this->argument('sis');
        if (!Sis::isValid($sis)) {
            $this->error("SIS inconnu : {$sis}");

            return self::FAILURE;
        }

        return Sis::each(fn(): int => $this->corriger(), [$sis])[$sis];
    }

    private function corriger(): int
    {
        $exercices = ExerciceComptable::where('annee', $this->argument('annee'))->get();
        if ($exercices->count() !== 1) {
            $this->error("{$exercices->count()} exercice comptable trouvé pour {$this->argument('annee')}, un seul attendu");

            return self::FAILURE;
        }
        $exercice = $exercices->first();
        if ($exercice->boucle) {
            $this->error("L'exercice comptable {$exercice->annee} est bouclé");

            return self::FAILURE;
        }

        $imputed = Ecriture::where('exercice_comptable_id', $exercice->id)
            ->where('module', ImputationBusiness::ECRITURE_MODULE_FRAIS_INDEMNITE_ANNUEL)
            ->get();
        if ($imputed->contains(fn($ecriture) => $ecriture->decompte_id === null)) {
            $this->error("Des indemnités annuelles ne sont pas encore dans un décompte : les annuler et relancer l'imputation annuelle, ou les mettre dans un décompte");

            return self::FAILURE;
        }

        $corrections = $this->corrections($imputed, ImputationBusiness::ecrituresAnnuelles($exercice->id));
        if ($corrections->isEmpty()) {
            $this->info('Aucune indemnité annuelle payée en trop');

            return self::SUCCESS;
        }

        // Mêmes déductions que les décomptes qui ont payé ces indemnités
        $deduction = Decompte::whereIn('id', $imputed->whereIn('sapeur_id', $corrections->keys())->pluck('decompte_id'))
            ->where('deduction', true)
            ->exists();
        $date = Carbon::parse($this->option('date') ?? 'today')->toDateString();

        DB::beginTransaction();
        try {
            $decompte = $this->creerDecompte($exercice, $corrections, $date, $deduction);
            $this->afficher($decompte, $corrections, $exercice);
            $this->option('appliquer') ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->option('appliquer')
            ? $this->info("Décompte {$decompte->id} créé : {$decompte->designation}")
            : $this->warn('Simulation, rien n\'est enregistré. Relancer avec --appliquer pour créer le décompte');

        return self::SUCCESS;
    }

    /**
     * Écarts par sapeur entre dû et imputé, pour les seuls sapeurs ayant reçu trop.
     *
     * @return Collection<int, array{imputed: float, due: float, ecritures: array<int, array<string, mixed>>}>
     */
    private function corrections(Collection $imputed, array $due): Collection
    {
        $excludedIds = array_map('intval', $this->option('exclure'));
        $dueBySapeur = collect($due)->groupBy('sapeur_id');

        return $imputed->toBase()
            ->map(fn(Ecriture $ecriture) => $ecriture->attributesToArray())
            ->whereNotNull('sapeur_id')
            ->whereNotIn('sapeur_id', $excludedIds)
            ->groupBy('sapeur_id')
            ->map(function (Collection $imputedEcritures, int $sapeurId) use ($dueBySapeur) {
                $dueEcritures = $dueBySapeur->get($sapeurId, collect());
                // Un écart par compte, catégorie et type d'imposition
                $key = fn(array $ecriture) => "{$ecriture['compte_id']}-{$ecriture['ecriture_categorie_id']}-{$ecriture['type']}";
                $imputedByKey = $imputedEcritures->groupBy($key);
                $dueByKey = $dueEcritures->groupBy($key);

                $ecritures = $imputedByKey->keys()->merge($dueByKey->keys())->unique()
                    ->map(function (string $groupKey) use ($imputedByKey, $dueByKey) {
                        $imputedGroup = $imputedByKey->get($groupKey, collect());
                        $dueGroup = $dueByKey->get($groupKey, collect());

                        return [
                            'reference' => $imputedGroup->first() ?? $dueGroup->first(),
                            'difference' => round($dueGroup->sum('total') - $imputedGroup->sum('total'), 2),
                        ];
                    })
                    ->filter(fn(array $group) => $group['difference'] !== 0.0)
                    ->values()
                    ->all();

                return [
                    'imputed' => round($imputedEcritures->sum('total'), 2),
                    'due' => round($dueEcritures->sum('total'), 2),
                    'ecritures' => $ecritures,
                ];
            })
            ->filter(fn(array $correction) => $correction['imputed'] > $correction['due']);
    }

    private function creerDecompte(ExerciceComptable $exercice, Collection $corrections, string $date, bool $deduction): Decompte
    {
        $ecritures = $corrections->flatMap(fn(array $correction, int $sapeurId) => array_map(
            fn(array $ecriture) => Ecriture::create([
                'designation' => "Correction - {$ecriture['reference']['designation']}",
                'tarif' => $ecriture['difference'],
                'quantite' => 1,
                'total' => $ecriture['difference'],
                'type_unite_id' => ImputationBusiness::UNITE_FORFAIT,
                'date' => $date,
                'sapeur_id' => $sapeurId,
                'compte_id' => $ecriture['reference']['compte_id'],
                'ecriture_categorie_id' => $ecriture['reference']['ecriture_categorie_id'],
                'exercice_comptable_id' => $exercice->id,
                'module' => ImputationBusiness::ECRITURE_MODULE_FRAIS_INDEMNITE_ANNUEL,
                'type' => $ecriture['reference']['type'],
            ]),
            $correction['ecritures']
        ));

        return PaiementBusiness::creerDecompte($ecritures, "Correction indemnités annuelles {$exercice->annee}", $exercice->id, $date, $deduction);
    }

    private function afficher(Decompte $decompte, Collection $corrections, ExerciceComptable $exercice): void
    {
        $paiements = Paiement::where('decompte_id', $decompte->id)->get()->keyBy('sapeur_id');
        $sapeurs = Sapeur::whereIn('id', $corrections->keys()->merge($paiements->keys()))->get()->keyBy('id');
        $sorties = Mutation::whereIn('sapeur_id', $corrections->keys())
            ->where('sortie', '<=', $exercice->fin)
            ->groupBy('sapeur_id')
            ->selectRaw('sapeur_id, MAX(sortie) AS sortie')
            ->pluck('sortie', 'sapeur_id');
        $nom = fn(int $id) => trim("{$sapeurs[$id]->nom} {$sapeurs[$id]->prenom} {$sapeurs[$id]->suffixe}");

        $this->table(
            ['ID', 'Personne', 'Dernière sortie', 'Payé', 'Dû', 'Trop-perçu brut', 'AVS/AC rendu', 'Net à réclamer'],
            $corrections->map(fn(array $correction, int $id) => [
                $id,
                $nom($id),
                $sorties[$id] ?? '-',
                $this->montant($correction['imputed']),
                $this->montant($correction['due']),
                $this->montant($correction['imputed'] - $correction['due']),
                $this->montant(-($paiements[$id]->avs_ac ?? 0)),
                $this->montant(-($paiements[$id]->total ?? 0)),
            ])->sortBy(1)->values()->all()
        );
        $this->line("Total net à réclamer : {$this->montant(-$paiements->only($corrections->keys()->all())->sum('total'))} CHF");

        // Un décompte avec déductions rattrape aussi les cotisations des personnes déjà payées dans l'exercice
        $others = $paiements->except($corrections->keys()->all());
        if ($others->isNotEmpty()) {
            $this->warn('Autres personnes touchées par ce décompte (rattrapage de cotisations AVS/AC) :');
            $this->table(
                ['ID', 'Personne', 'AVS/AC retenu', 'Montant'],
                $others->map(fn(Paiement $paiement) => [
                    $paiement->sapeur_id,
                    $nom($paiement->sapeur_id),
                    $this->montant($paiement->avs_ac),
                    $this->montant($paiement->total),
                ])->values()->all()
            );
        }
    }

    private function montant(float|int|string $montant): string
    {
        // + 0.0 : évite l'affichage « -0.00 »
        return number_format(round((float) $montant, 2) + 0.0, 2, '.', "'");
    }
}
