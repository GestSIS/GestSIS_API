<?php

namespace Database\Seeders;

use App\Domaine\Business\Facturation\TarifBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Exceptions\InvalidActionException;
use App\Models\Tarif;
use App\Models\TarifGrille;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Grilles de tarifs officielles du canton du Jura pour facturer les interventions.
 */
class TarifTableSeeder extends Seeder
{
    /** Tarifs renommés depuis la première version de la grille : ancienne désignation => nouvelle. */
    private const TARIFS_ECA_RENOMMES = [
        'Rémunération des hommes engagés' => 'Rémunération des personnes engagées',
    ];

    /** Tarifs de la première version qui ne sont plus dans la grille : section et désignation. */
    private const TARIFS_ECA_RETIRES = [
        [TarifBusiness::SECTION_VEHICULE, 'Motopompe type 2 ou plus'],
        [TarifBusiness::SECTION_MATERIEL, 'Échelle remorquable'],
        [TarifBusiness::SECTION_MATERIEL, 'Grand extracteur de fumée (Vogt)'],
    ];

    /**
     * Peut être relancé sur la base d'un SIS existant : les tarifs officiels sont mis à jour, ceux
     * ajoutés par le SIS ne sont pas touchés.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->synchroniserGrille('Barème ECA Jura 2023', $this->tarifsEca(), self::TARIFS_ECA_RENOMMES, self::TARIFS_ECA_RETIRES);
            $this->synchroniserGrille('Hydrocarbures (RSJU 176.21)', $this->tarifsHydrocarbures());
        });
    }

    /**
     * @param array<int, array{int, string, array<int, array{int, string, float}>}> $tarifs section,
     *     désignation, puis les prix : unité, libellé sur la facture et montant
     * @param array<string, string> $renommes
     * @param array<int, array{int, string}> $retires section et désignation
     */
    private function synchroniserGrille(string $designation, array $tarifs, array $renommes = [], array $retires = []): void
    {
        $grille = TarifGrille::where('designation', $designation)->first()
            ?? TarifBusiness::ajouterGrille(['designation' => $designation, 'actif' => true]);

        foreach ($renommes as $ancienne => $nouvelle) {
            $grille->tarifs()->where('designation', $ancienne)->update(['designation' => $nouvelle]);
        }

        foreach ($retires as [$section, $designationTarif]) {
            $tarif = $grille->tarifs()->where('section', $section)->where('designation', $designationTarif)->first();
            if ($tarif !== null) {
                $this->retirerTarif($tarif);
            }
        }

        foreach ($tarifs as [$section, $designationTarif, $prix]) {
            $composantes = [];
            foreach ($prix as $tri => [$unite, $libelle, $montant]) {
                $composantes[] = ['type_unite_id' => $unite, 'designation' => $libelle, 'prix' => $montant, 'tri' => $tri];
            }
            $data = ['section' => $section, 'designation' => $designationTarif, 'composantes' => $composantes];

            $tarif = $grille->tarifs()->where('section', $section)->where('designation', $designationTarif)->first();
            if ($tarif === null) {
                TarifBusiness::ajouterTarif($grille->id, [...$data, 'actif' => true]);
            } else {
                TarifBusiness::modifierTarif($grille->id, $tarif->id, $data);
            }
        }
    }

    /**
     * Un tarif choisi dans une intervention ne peut pas être supprimé : il est désactivé.
     */
    private function retirerTarif(Tarif $tarif): void
    {
        try {
            TarifBusiness::supprimerTarif($tarif->tarif_grille_id, $tarif->id);
        } catch (InvalidActionException) {
            $tarif->update(['actif' => false]);
            $this->command?->warn("Tarif utilisé dans une intervention, désactivé : {$tarif->designation}");
        }
    }

    /**
     * Règlement de l'ECA Jura du 15 novembre 2022, en vigueur dès le 1er janvier 2023, partie B
     * « Indemnités pour les interventions ».
     *
     * Les frais pris en charge au coût réel (lavage des tenues, carburant, produits d'extinction,
     * location de pompe) n'ont pas de prix dans le règlement : ils se saisissent comme positions.
     *
     * @return array<int, array{int, string, array<int, array{int, string, float}>}>
     */
    private function tarifsEca(): array
    {
        $personnel = TarifBusiness::SECTION_PERSONNEL;
        $vehicule = TarifBusiness::SECTION_VEHICULE;
        $materiel = TarifBusiness::SECTION_MATERIEL;
        $travail = TarifBusiness::SECTION_TRAVAIL;

        $forfait = ImputationBusiness::UNITE_FORFAIT;
        $heure = ImputationBusiness::UNITE_HEURE;
        $km = ImputationBusiness::UNITE_KM;
        $piece = ImputationBusiness::UNITE_PIECE;

        $taxe = 'Taxe de base';
        $engagement = "Engagement sur le lieu d'intervention";
        $deplacement = 'Frais de déplacement';

        return [
            [$personnel, 'Rémunération des personnes engagées', [[$heure, 'Rémunération des personnes engagés', 33]]],

            [$vehicule, "Véhicule lourd d'intervention", [[$forfait, $taxe, 132], [$heure, $engagement, 132], [$km, $deplacement, 2.60]]],
            [$vehicule, 'VPI', [[$forfait, $taxe, 76], [$heure, $engagement, 76], [$km, $deplacement, 1.10]]],
            [$vehicule, 'Véhicule léger de transport, de traction ou équivalent', [[$forfait, $taxe, 44], [$km, $deplacement, 0.95]]],
            [$vehicule, 'Engin tracté (remorque, motopompe, échelle, etc.)', [[$forfait, $taxe, 55]]],

            // Engins tractés facturés aussi à l'heure. Selon le SIS, ils sont saisis comme véhicule
            // ou comme matériel, et seuls les tarifs de la même section sont proposés.
            [$vehicule, 'Échelle remorquable', [[$forfait, $taxe, 55], [$heure, $engagement, 11]]],
            [$vehicule, 'Grand extracteur de fumée (Vogt)', [[$forfait, $taxe, 55], [$heure, $engagement, 40]]],
            
            [$materiel, 'Motopompe type 2 ou plus', [[$piece, $taxe, 55], [$heure, $engagement, 33]]],
            [$materiel, 'Génératrice', [[$heure, 'Utilisation, y compris carburant', 22]]],
            [$materiel, 'Petit extracteur de fumée', [[$heure, 'Utilisation, y compris carburant', 22]]],
            [$materiel, "Utilisation d'une caméra thermique", [[$piece, 'Forfait', 30]]],

            [$materiel, 'Nettoyage des appareils respiratoires à air comprimé', [[$piece, 'Nettoyage', 16]]],
            [$materiel, "Remplissage des bouteilles d'air comprimé", [[$piece, 'Remplissage', 10]]],

            // Forfait dans le règlement : le matériel se facture par pièce ou par heure
            [$travail, 'Nettoyage des appareils respiratoires à air comprimé', [[$piece, 'Nettoyage', 16]]],
            [$travail, "Remplissage des bouteilles d'air comprimé", [[$piece, 'Remplissage', 10]]],
        ];
    }

    /**
     * Décret fixant les émoluments de l'administration cantonale (RSJU 176.21), art. 15, ch. 8
     * « Lutte contre les dégâts dus aux hydrocarbures ».
     *
     * Les prix au km et du personnel sont les maximums du décret. Le matériel détérioré et le
     * nettoyage sont au coût effectif : ils se saisissent comme positions.
     *
     * @return array<int, array{int, string, array<int, array{int, string, float}>}>
     */
    private function tarifsHydrocarbures(): array
    {
        $personnel = TarifBusiness::SECTION_PERSONNEL;
        $vehicule = TarifBusiness::SECTION_VEHICULE;

        $forfait = ImputationBusiness::UNITE_FORFAIT;
        $heure = ImputationBusiness::UNITE_HEURE;
        $km = ImputationBusiness::UNITE_KM;

        $taxe = 'Taxe de base';
        $utilisation = 'Utilisation du véhicule';
        $deplacement = 'Indemnité kilométrique';

        return [
            [$personnel, 'Mise à disposition de personnel et de matériel (maximum)', [[$heure, 'Mise à disposition de personnel et de matériel', 100]]],

            [$vehicule, 'Camion équipé hydrocarbures, sans chauffeur', [[$forfait, $taxe, 150], [$heure, $utilisation, 165], [$km, $deplacement, 3]]],
            [$vehicule, 'Remorque équipée hydrocarbures', [[$forfait, $taxe, 150], [$heure, $utilisation, 115]]],
            [$vehicule, 'Citerne à aspiration ou à pression', [[$forfait, $taxe, 150], [$heure, $utilisation, 90], [$km, $deplacement, 3]]],
            [$vehicule, 'Véhicule pour le contrôle des citernes', [[$forfait, $taxe, 150], [$heure, $utilisation, 45], [$km, $deplacement, 3]]],
        ];
    }
}
