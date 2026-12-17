<?php

namespace Database\Seeders;

use App\Domaine\Business\Facturation\TarifBusiness;
use App\Domaine\Business\ImputationBusiness;
use App\Models\TarifGrille;
use Illuminate\Database\Seeder;

/**
 * Grilles de tarifs officielles du canton du Jura pour facturer les interventions.
 */
class TarifTableSeeder extends Seeder
{
    /**
     * Peut être lancé sur la base d'un SIS existant : une grille déjà présente n'est pas recréée.
     */
    public function run(): void
    {
        $this->creerGrille('Barème ECA Jura 2023', $this->tarifsEca());
        $this->creerGrille('Hydrocarbures (RSJU 176.21)', $this->tarifsHydrocarbures());
    }

    /**
     * @param array<int, array{int, string, array<int, array{int, string, float}>}> $tarifs section,
     *     désignation, puis les prix : unité, libellé sur la facture et montant
     */
    private function creerGrille(string $designation, array $tarifs): void
    {
        if (TarifGrille::where('designation', $designation)->exists()) {
            return;
        }

        $grille = TarifBusiness::ajouterGrille(['designation' => $designation, 'actif' => true]);

        foreach ($tarifs as [$section, $designationTarif, $prix]) {
            $composantes = [];
            foreach ($prix as $tri => [$unite, $libelle, $montant]) {
                $composantes[] = ['type_unite_id' => $unite, 'designation' => $libelle, 'prix' => $montant, 'tri' => $tri];
            }

            TarifBusiness::ajouterTarif($grille->id, [
                'section' => $section,
                'designation' => $designationTarif,
                'actif' => true,
                'composantes' => $composantes,
            ]);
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

        $forfait = ImputationBusiness::UNITE_FORFAIT;
        $heure = ImputationBusiness::UNITE_HEURE;
        $km = ImputationBusiness::UNITE_KM;
        $piece = ImputationBusiness::UNITE_PIECE;

        $taxe = 'Taxe de base';
        $engagement = "Engagement sur le lieu d'intervention";
        $deplacement = 'Frais de déplacement';

        return [
            [$personnel, 'Rémunération des hommes engagés', [[$heure, 'Rémunération des hommes engagés', 33]]],

            [$vehicule, "Véhicule lourd d'intervention", [[$forfait, $taxe, 132], [$heure, $engagement, 132], [$km, $deplacement, 2.60]]],
            [$vehicule, 'VPI', [[$forfait, $taxe, 76], [$heure, $engagement, 76], [$km, $deplacement, 1.10]]],
            [$vehicule, 'Véhicule léger de transport, de traction ou équivalent', [[$forfait, $taxe, 44], [$km, $deplacement, 0.95]]],
            [$vehicule, 'Engin tracté (remorque, motopompe, échelle, etc.)', [[$forfait, $taxe, 55]]],

            // Engins tractés facturés aussi à l'heure. Selon le SIS, ils sont saisis comme véhicule
            // ou comme matériel, et seuls les tarifs de la même section sont proposés.
            [$vehicule, 'Échelle remorquable', [[$forfait, $taxe, 55], [$heure, $engagement, 11]]],
            [$vehicule, 'Motopompe type 2 ou plus', [[$forfait, $taxe, 55], [$heure, $engagement, 33]]],
            [$vehicule, 'Grand extracteur de fumée (Vogt)', [[$forfait, $taxe, 55], [$heure, $engagement, 40]]],
            [$materiel, 'Échelle remorquable', [[$piece, $taxe, 55], [$heure, $engagement, 11]]],
            [$materiel, 'Motopompe type 2 ou plus', [[$piece, $taxe, 55], [$heure, $engagement, 33]]],
            [$materiel, 'Grand extracteur de fumée (Vogt)', [[$piece, $taxe, 55], [$heure, $engagement, 40]]],

            [$materiel, 'Génératrice', [[$heure, 'Utilisation, y compris carburant', 22]]],
            [$materiel, 'Petit extracteur de fumée', [[$heure, 'Utilisation, y compris carburant', 22]]],
            // Forfait dans le règlement : le matériel se facture par pièce ou par heure
            [$materiel, "Utilisation d'une caméra thermique", [[$piece, 'Forfait', 30]]],
            [$materiel, 'Nettoyage des appareils respiratoires à air comprimé', [[$piece, 'Nettoyage', 16]]],
            [$materiel, "Remplissage des bouteilles d'air comprimé", [[$piece, 'Remplissage', 10]]],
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
