<?php

namespace App\Console\Commands;

use App\Domaine\Business\SapeurBusiness;
use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\ControleMedical;
use App\Models\ControleMedicalType;
use App\Models\Medecin;
use App\Models\Sapeur;
use App\Models\CoursSapeur;
use App\Models\FonctionSapeur;
use App\Models\GradeSapeur;
use App\Models\Permis;
use App\Models\SapeurTelephone;
use App\Models\Mutation;

class CloneSapeur extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sapeur:clone {sapeur_id} {source_sis} {target_sis}
        {--dry-run : Affiche le bilan et les problèmes sans rien enregistrer}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clone un sapeur et ses données (cours, fonctions, grades, permis, contrôles médicaux) d\'une base SIS vers une autre';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $sapeurId = $this->argument('sapeur_id');
        $sourceSis = $this->argument('source_sis');
        $targetSis = $this->argument('target_sis');
        $dryRun = (bool) $this->option('dry-run');

        // Vérifier que les deux SIS existent dans la configuration
        if (!Sis::isValid($sourceSis)) {
            $this->error("La base source '{$sourceSis}' n'existe pas dans la configuration.");
            return 1;
        }
        if (!Sis::isValid($targetSis)) {
            $this->error("La base cible '{$targetSis}' n'existe pas dans la configuration.");
            return 1;
        }

        $this->info("Clonage du sapeur {$sapeurId} de {$sourceSis} vers {$targetSis}...");

        // Connexion à la base source
        Sis::use($sourceSis);

        // Récupérer le sapeur source avec toutes ses relations
        $sapeur = Sapeur::find($sapeurId);
        if (!$sapeur) {
            $this->error("Sapeur {$sapeurId} non trouvé dans la base {$sourceSis}.");
            return 1;
        }

        $this->info("Sapeur trouvé: {$sapeur->nom} {$sapeur->prenom}");

        // Récupérer toutes les données associées
        $cours = CoursSapeur::where('sapeur_id', $sapeurId)->get();
        $fonctions = FonctionSapeur::where('sapeur_id', $sapeurId)->get();
        $grades = GradeSapeur::where('sapeur_id', $sapeurId)->get();
        $permis = Permis::where('sapeur_id', $sapeurId)->get();
        $telephones = SapeurTelephone::where('sapeur_id', $sapeurId)->get();
        $controles = ControleMedical::where('sapeur_id', $sapeurId)->get();
        $sourceMedecins = Medecin::whereIn('id', $controles->pluck('medecin_id'))->get()->keyBy('id');
        $sourceTypes = ControleMedicalType::whereIn('id', $controles->pluck('controle_medical_type_id'))->get()->keyBy('id');

        $this->info("Données récupérées:");
        $this->info("  - Cours: {$cours->count()}");
        $this->info("  - Fonctions: {$fonctions->count()}");
        $this->info("  - Grades: {$grades->count()}");
        $this->info("  - Permis: {$permis->count()}");
        $this->info("  - Téléphones: {$telephones->count()}");
        $this->info("  - Contrôles médicaux: {$controles->count()}");

        // Connexion à la base cible pour vérifier les IDs disponibles
        Sis::use($targetSis);

        // Récupérer les IDs valides dans la base cible
        $validCoursIds = DB::table('cours')->pluck('id')->toArray();
        $validFonctionIds = DB::table('fonctions')->pluck('id')->toArray();
        $validGradeIds = DB::table('grades')->pluck('id')->toArray();
        $validPermisTypeIds = DB::table('permis_types')->pluck('id')->toArray();
        $validLocaliteIds = DB::table('localites')->pluck('id')->toArray();
        $targetTypes = ControleMedicalType::all()->keyBy('id');

        // civilite_id et localite_id sont obligatoires sur le sapeur : impossible de
        // cloner si la valeur source n'existe pas dans la cible.
        if (!DB::table('civilites')->where('id', $sapeur->civilite_id)->exists()) {
            $this->error("La civilité {$sapeur->civilite_id} du sapeur n'existe pas dans la base {$targetSis}.");
            return 1;
        }
        if (!in_array($sapeur->localite_id, $validLocaliteIds)) {
            $this->error("La localité {$sapeur->localite_id} du sapeur n'existe pas dans la base {$targetSis}.");
            return 1;
        }

        // Justificatifs copiés : supprimés si le clonage échoue
        $copiedFiles = [];

        DB::beginTransaction();
        try {
            // Créer le sapeur dans la base cible
            $newSapeur = new Sapeur();
            $newSapeur->fill($sapeur->getAttributes());
            unset($newSapeur->id); // Laisser auto-increment générer un nouvel ID
            // Fonction et grade principaux : recalculés après le clonage des fonctions
            // et grades, les ids source pouvant ne pas exister dans la cible.
            $newSapeur->fonction_id = null;
            $newSapeur->grade_id = null;
            // Le clone est incorporé aujourd'hui comme sapeur (mutation créée plus bas), sans période civile
            $newSapeur->statut_sapeur = SapeurBusiness::STATUT_ACTIF;
            $newSapeur->statut_civil = SapeurBusiness::STATUT_JAMAIS;
            $newSapeur->save();

            $newSapeurId = $newSapeur->id;
            $this->info("Sapeur cloné avec le nouvel ID: {$newSapeurId}");

            // Cloner les cours (uniquement si le cours existe dans la base cible)
            $coursCloned = 0;
            $coursSkipped = 0;
            foreach ($cours as $c) {
                if (in_array($c->cours_id, $validCoursIds) && in_array($c->localite_id, $validLocaliteIds)) {
                    $newCours = new CoursSapeur();
                    $newCours->fill($c->getAttributes());
                    $newCours->sapeur_id = $newSapeurId;
                    $newCours->cours_id = $c->cours_id;
                    unset($newCours->id);
                    $newCours->save();
                    $coursCloned++;
                } else {
                    $coursSkipped++;
                }
            }
            $this->info("  ✓ {$coursCloned} cours clonés" . ($coursSkipped > 0 ? " ({$coursSkipped} ignorés car cours ou localité inexistants dans la cible)" : ""));

            // Cloner les fonctions (uniquement si la fonction existe dans la base cible)
            $fonctionsCloned = 0;
            $fonctionsSkipped = 0;
            foreach ($fonctions as $f) {
                if (in_array($f->fonction_id, $validFonctionIds)) {
                    $newFonction = new FonctionSapeur();
                    $newFonction->fill($f->getAttributes());
                    $newFonction->sapeur_id = $newSapeurId;
                    $newFonction->fonction_id = $f->fonction_id;
                    unset($newFonction->id);
                    $newFonction->save();
                    $fonctionsCloned++;
                } else {
                    $fonctionsSkipped++;
                }
            }
            $this->info("  ✓ {$fonctionsCloned} fonctions clonées" . ($fonctionsSkipped > 0 ? " ({$fonctionsSkipped} ignorées car inexistantes dans la cible)" : ""));

            // Cloner les grades (uniquement si le grade existe dans la base cible)
            $gradesCloned = 0;
            $gradesSkipped = 0;
            foreach ($grades as $g) {
                if (in_array($g->grade_id, $validGradeIds)) {
                    $newGrade = new GradeSapeur();
                    $newGrade->fill($g->getAttributes());
                    $newGrade->sapeur_id = $newSapeurId;
                    $newGrade->grade_id = $g->grade_id;
                    unset($newGrade->id);
                    $newGrade->save();
                    $gradesCloned++;
                } else {
                    $gradesSkipped++;
                }
            }
            $this->info("  ✓ {$gradesCloned} grades clonés" . ($gradesSkipped > 0 ? " ({$gradesSkipped} ignorés car inexistants dans la cible)" : ""));

            // Cloner les permis (uniquement si le type de permis existe dans la base cible)
            $permisCloned = 0;
            $permisSkipped = 0;
            foreach ($permis as $p) {
                if (in_array($p->permis_type_id, $validPermisTypeIds)) {
                    $newPermis = new Permis();
                    $newPermis->fill($p->getAttributes());
                    $newPermis->sapeur_id = $newSapeurId;
                    $newPermis->permis_type_id = $p->permis_type_id;
                    unset($newPermis->id);
                    $newPermis->save();
                    $permisCloned++;
                } else {
                    $permisSkipped++;
                }
            }
            $this->info("  ✓ {$permisCloned} permis clonés" . ($permisSkipped > 0 ? " ({$permisSkipped} ignorés car type inexistant dans la cible)" : ""));

            SapeurBusiness::updateFonctionPrincipale($newSapeurId);
            SapeurBusiness::updateMainGrade($newSapeurId);

            // Cloner les téléphones
            foreach ($telephones as $t) {
                $newTelephone = new SapeurTelephone();
                $newTelephone->fill($t->getAttributes());
                $newTelephone->sapeur_id = $newSapeurId;
                unset($newTelephone->id);
                $newTelephone->save();
            }
            $this->info("  ✓ {$telephones->count()} téléphones clonés");

            // Cloner les contrôles médicaux : le type doit exister dans la cible (même id, même
            // désignation), le médecin est repris par sa désignation ou créé dans la cible
            $controlesCloned = 0;
            $controlesSkipped = 0;
            foreach ($controles as $c) {
                $label = "{$c->designation} ({$c->consultation})";
                $sourceType = $sourceTypes->get($c->controle_medical_type_id);
                $targetType = $targetTypes->get($c->controle_medical_type_id);
                if ($targetType === null || $targetType->designation !== $sourceType->designation) {
                    $this->warn("    ⚠ Contrôle « {$label} » ignoré : type « {$sourceType->designation} » (id {$c->controle_medical_type_id}) inexistant dans la cible");
                    $controlesSkipped++;
                    continue;
                }

                $medecinId = $this->findOrCreateMedecin($sourceMedecins->get($c->medecin_id), $validLocaliteIds, $label);
                if ($medecinId === null) {
                    $controlesSkipped++;
                    continue;
                }

                $newControle = new ControleMedical();
                $newControle->fill($c->getAttributes());
                $newControle->sapeur_id = $newSapeurId;
                $newControle->medecin_id = $medecinId;

                if ($c->path !== null) {
                    if (!Storage::exists($c->path)) {
                        $this->warn("    ⚠ Contrôle « {$label} » : justificatif introuvable ({$c->path}), cloné sans justificatif");
                    } else {
                        $newPath = "documents/{$targetSis}/controles_medicaux/" . Str::uuid() . '.' . pathinfo($c->path, PATHINFO_EXTENSION);
                        if (!$dryRun) {
                            Storage::copy($c->path, $newPath);
                            $copiedFiles[] = $newPath;
                        }
                        $newControle->path = $newPath;
                        $newControle->filename = $c->filename;
                    }
                }

                $newControle->save();
                $controlesCloned++;
            }
            $this->info("  ✓ {$controlesCloned} contrôles médicaux clonés" . ($controlesSkipped > 0 ? " ({$controlesSkipped} ignorés, voir ci-dessus)" : ""));

            // Créer une nouvelle mutation (incorporation aujourd'hui)
            $newMutation = new Mutation();
            $newMutation->sapeur_id = $newSapeurId;
            $newMutation->nature = SapeurBusiness::NATURE_SAPEUR;
            $newMutation->incorporation = now()->format('Y-m-d');
            $newMutation->sortie = null;
            $newMutation->motif = 'Incorporation';
            $newMutation->save();
            $this->info("  ✓ Nouvelle mutation créée (incorporation: " . now()->format('d.m.Y') . ")");

            if ($dryRun) {
                DB::rollBack();
                $this->info("[dry-run] Rien n'a été enregistré.");

                return 0;
            }

            DB::commit();
            $this->info("✅ Clonage terminé avec succès!");
            $this->info("Ancien ID: {$sapeurId} → Nouvel ID: {$newSapeurId}");

            return 0;

        } catch (\Exception $e) {
            DB::rollBack();
            Storage::delete($copiedFiles);
            $this->error("❌ Erreur lors du clonage: " . $e->getMessage());
            return 1;
        }
    }

    /**
     * Médecin de la cible portant la même désignation, créé s'il n'existe pas.
     * Null (contrôle ignoré) si sa localité n'existe pas dans la cible.
     */
    private function findOrCreateMedecin(Medecin $source, array $validLocaliteIds, string $label): ?int
    {
        $existing = Medecin::where('designation', $source->designation)->first();
        if ($existing !== null) {
            return $existing->id;
        }

        if (!in_array($source->localite_id, $validLocaliteIds)) {
            $this->warn("    ⚠ Contrôle « {$label} » ignoré : la localité {$source->localite_id} du médecin « {$source->designation} » n'existe pas dans la cible");
            return null;
        }

        $medecin = Medecin::create($source->only(['designation', 'adresse', 'actif', 'localite_id']));
        $this->info("    + Médecin « {$source->designation} » créé dans la cible");

        return $medecin->id;
    }
}
