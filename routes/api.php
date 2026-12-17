<?php

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

use App\Application\Http\Controllers\AbsenceController;
use App\Application\Http\Controllers\AbsenceParamController;
use App\Application\Http\Controllers\AdminController;
use App\Application\Http\Controllers\ArticleController;
use App\Application\Http\Controllers\ArticleEmplacementController;
use App\Application\Http\Controllers\ArticleSapeurController;
use App\Application\Http\Controllers\AttributionController;
use App\Application\Http\Controllers\BatterieTypeController;
use App\Application\Http\Controllers\CouleurController;
use App\Application\Http\Controllers\EmplacementController;
use App\Application\Http\Controllers\MaterielTypeArticleController;
use App\Application\Http\Controllers\RtaAgriculteurController;
use App\Application\Http\Controllers\RtaFichierController;
use App\Application\Http\Controllers\RtaParamController;
use App\Application\Http\Controllers\TuyauDiametreController;
use Illuminate\Support\Facades\Route;
use Spatie\HttpLogger\Middlewares\HttpLogger;
use App\Application\Http\Middleware\DbSelector;
use App\Application\Http\Middleware\JwtTokenValidatorAuth;
use App\Application\Http\Middleware\JwtTokenValidatorAdmin;

use App\Application\Http\Controllers\AlarmeController;
use App\Application\Http\Controllers\AmendeController;
use App\Application\Http\Controllers\AmendeSapeurController;
use App\Application\Http\Controllers\AspsmsController;
use App\Application\Http\Controllers\AspsmsParamController;
use App\Application\Http\Controllers\AvsParamController;
use App\Application\Http\Controllers\CiviliteController;
use App\Application\Http\Controllers\ComptabiliteStatistiqueController;
use App\Application\Http\Controllers\CompteController;
use App\Application\Http\Controllers\ControleController;
use App\Application\Http\Controllers\ControleExecController;
use App\Application\Http\Controllers\ControleMaterielTypeController;
use App\Application\Http\Controllers\ControleMedicalController;
use App\Application\Http\Controllers\ControleMedicalTypeController;
use App\Application\Http\Controllers\ControleTacheController;
use App\Application\Http\Controllers\ConvocationParamController;
use App\Application\Http\Controllers\ConvocationsController;
use App\Application\Http\Controllers\CoursController;
use App\Application\Http\Controllers\CoursSapeurController;
use App\Application\Http\Controllers\DecompteController;
use App\Application\Http\Controllers\EcritureCategorieController;
use App\Application\Http\Controllers\EcritureController;
use App\Application\Http\Controllers\EmailController;
use App\Application\Http\Controllers\ExcuseController;
use App\Application\Http\Controllers\ExcuseParamController;
use App\Application\Http\Controllers\ExcuseTypeController;
use App\Application\Http\Controllers\ExerciceCategorieController;
use App\Application\Http\Controllers\ExerciceComptableController;
use App\Application\Http\Controllers\ExerciceController;
use App\Application\Http\Controllers\ExerciceSmsController;
use App\Application\Http\Controllers\FacturationParamController;
use App\Application\Http\Controllers\FactureController;
use App\Application\Http\Controllers\FactureRappelController;
use App\Application\Http\Controllers\FactureStatutController;
use App\Application\Http\Controllers\FonctionController;
use App\Application\Http\Controllers\FraisIndemniteAnnuelController;
use App\Application\Http\Controllers\FraisIndemniteAnnuelTypeController;
use App\Application\Http\Controllers\FraisIndemniteTypeController;
use App\Application\Http\Controllers\GradeController;
use App\Application\Http\Controllers\GroupeController;
use App\Application\Http\Controllers\GroupeSapeursController;
use App\Application\Http\Controllers\ImputationController;
use App\Application\Http\Controllers\IndemniteCoursTypeController;
use App\Application\Http\Controllers\IndemniteExerciceTypeController;
use App\Application\Http\Controllers\IndemniteInterventionTypeController;
use App\Application\Http\Controllers\InterventionAppelsController;
use App\Application\Http\Controllers\InterventionController;
use App\Application\Http\Controllers\InterventionFacturationController;
use App\Application\Http\Controllers\InterventionFacturationPositionController;
use App\Application\Http\Controllers\InterventionFacturesController;
use App\Application\Http\Controllers\InterventionGroupesController;
use App\Application\Http\Controllers\InterventionJalonsController;
use App\Application\Http\Controllers\InterventionMaterielsController;
use App\Application\Http\Controllers\InterventionMissionsController;
use App\Application\Http\Controllers\InterventionPhasesController;
use App\Application\Http\Controllers\InterventionQuittancesController;
use App\Application\Http\Controllers\InterventionSapeursController;
use App\Application\Http\Controllers\InterventionStatistiqueController;
use App\Application\Http\Controllers\InterventionTraitementController;
use App\Application\Http\Controllers\InterventionVehiculesController;
use App\Application\Http\Controllers\InventaireController;
use App\Application\Http\Controllers\InventaireEcartController;
use App\Application\Http\Controllers\InventaireLigneController;
use App\Application\Http\Controllers\JustificatifController;
use App\Application\Http\Controllers\LocaliteController;
use App\Application\Http\Controllers\LocaliteSisController;
use App\Application\Http\Controllers\MaterielController;
use App\Application\Http\Controllers\MaterielCategorieController;
use App\Application\Http\Controllers\MaterielMigrationController;
use App\Application\Http\Controllers\MaterielTypeController;
use App\Application\Http\Controllers\MaterielTypeInterventionController;
use App\Application\Http\Controllers\MedecinController;
use App\Application\Http\Controllers\MesAbsencesController;
use App\Application\Http\Controllers\MesControlesMedicauxController;
use App\Application\Http\Controllers\MesDecomptesController;
use App\Application\Http\Controllers\MesExcusesController;
use App\Application\Http\Controllers\MesExercicesController;
use App\Application\Http\Controllers\IcsController;
use App\Application\Http\Controllers\IcsTokenController;
use App\Application\Http\Controllers\MesInfosController;
use App\Application\Http\Controllers\MesInterventionsController;
use App\Application\Http\Controllers\MesProchainesConvocationsController;
use App\Application\Http\Controllers\MonitoringTunnelController;
use App\Application\Http\Controllers\MesTravauxController;
use App\Application\Http\Controllers\MissionTypeController;
use App\Application\Http\Controllers\MonMaterielController;
use App\Application\Http\Controllers\PermisController;
use App\Application\Http\Controllers\PhaseTypeController;
use App\Application\Http\Controllers\PublipostageController;
use App\Application\Http\Controllers\ReferenceRtaController;
use App\Application\Http\Controllers\RecrueController;
use App\Application\Http\Controllers\RecrutementController;
use App\Application\Http\Controllers\RecrutementTokenController;
use App\Application\Http\Controllers\SapeurControleMedicalController;
use App\Application\Http\Controllers\SapeurController;
use App\Application\Http\Controllers\SapeurCoursController;
use App\Application\Http\Controllers\SapeurExerciceController;
use App\Application\Http\Controllers\SapeurFonctionController;
use App\Application\Http\Controllers\SapeurGradeController;
use App\Application\Http\Controllers\SapeurGroupeController;
use App\Application\Http\Controllers\SapeurInterventionController;
use App\Application\Http\Controllers\SapeurMutationController;
use App\Application\Http\Controllers\SapeurPermisController;
use App\Application\Http\Controllers\SapeurPhotoController;
use App\Application\Http\Controllers\SapeurStatistiqueController;
use App\Application\Http\Controllers\SapeurTelephoneController;
use App\Application\Http\Controllers\SisContactController;
use App\Application\Http\Controllers\SisLogoController;
use App\Application\Http\Controllers\SisParamController;
use App\Application\Http\Controllers\SmsController;
use App\Application\Http\Controllers\StatFederalController;
use App\Application\Http\Controllers\StatInterventionController;
use App\Application\Http\Controllers\TarifController;
use App\Application\Http\Controllers\TarifGrilleController;
use App\Application\Http\Controllers\TelephoneController;
use App\Application\Http\Controllers\TelephoneTypeController;
use App\Application\Http\Controllers\TravailController;
use App\Application\Http\Controllers\TravailTypeController;
use App\Application\Http\Controllers\TypeInterventionController;
use App\Application\Http\Controllers\UniteController;
use App\Application\Http\Controllers\VehiculeController;

// Routes spéciales pour le serveur d'authentification
Route::group(['prefix' => 'v2', 'middleware' => [HttpLogger::class, JwtTokenValidatorAuth::class]], function () {
    Route::get('email-validate', [EmailController::class, 'validateEmail']);
    Route::get('identites-actives', [EmailController::class, 'listeIdentitesActives']);
});

// Routes spéciales pour admin GestSIS
Route::group(['prefix' => 'v2', 'middleware' => [HttpLogger::class, JwtTokenValidatorAdmin::class]], function () {
    Route::get('sis-contacts-tous', [AdminController::class, 'sisContacts']);
    Route::get('sis-localites-tous', [AdminController::class, 'sisLocalites']);
    Route::get('sis-communes-tous', [AdminController::class, 'sisCommunes']);
    Route::get('sis-params-tous', [AdminController::class, 'sisParams']);
    Route::get('sis-stockage-tous', [AdminController::class, 'sisStockage']);
});

// Routes sapeur, tous SIS confondus (pas de Sis-Key : le contrôleur boucle sur les SIS du sapeur connecté)
Route::group(['prefix' => 'v2', 'middleware' => [HttpLogger::class, 'jwtTokenAny']], function () {
    Route::get('mes-prochaines-convocations', [MesProchainesConvocationsController::class, 'index'])->name('mes-prochaines-convocations');
    Route::get('ics-tokens', [IcsTokenController::class, 'index'])->name('ics-tokens.index');
    Route::post('ics-tokens/{sisKey}/regenerate', [IcsTokenController::class, 'regenerate'])->name('ics-tokens.regenerate');
});

Route::group(['prefix' => 'v2'], function () {
    Route::apiResource('sis-logo', SisLogoController::class)->only(['show']);
    Route::get('ics/{sisKey}/{token}', [IcsController::class, 'show'])->name('ics.show');

    // Formulaire public d'auto-inscription des recrues, protégé par jeton de recrutement (pas de JWT)
    Route::get('recrutement/{sisKey}/{token}', [RecrutementController::class, 'show'])->name('recrutement.show');
    Route::post('recrutement/{sisKey}/{token}', [RecrutementController::class, 'store'])->name('recrutement.store');

    // Relais Sentry/Bugsink pour GestSIS_APP (voir MonitoringTunnelController), appelé avant toute
    // authentification possible (ex: erreur sur la page de login) donc pas de JWT non plus.
    Route::post('monitoring-tunnel', [MonitoringTunnelController::class, 'store'])->name('monitoring-tunnel.store');
});

Route::group(['prefix' => 'v2', 'middleware' => [HttpLogger::class, DbSelector::class]], function () {

    // Mes infos
    Route::group(['middleware' => 'jwtTokenSapeur'], function () {
        Route::get('mes-infos', [MesInfosController::class, 'index'])->name('mes-infos');
        Route::get('mes-fonctions', [MesInfosController::class, 'fonctions'])->name('mes-fonctions');
        Route::get('mes-mutations', [MesInfosController::class, 'mutations'])->name('mes-mutations');
        Route::get('mes-grades', [MesInfosController::class, 'grades'])->name('mes-grades');
        Route::get('mes-cours', [MesInfosController::class, 'cours'])->name('mes-cours');
        Route::get('mes-groupes', [MesInfosController::class, 'groupes'])->name('mes-groupes');
        Route::get('mes-permis', [MesInfosController::class, 'permis'])->name('mes-permis');
        Route::get('mon-materiel', [MonMaterielController::class, 'index'])->name('mon-materiel');

        Route::get('mes-controles-medicaux', [MesControlesMedicauxController::class, 'index'])->name('mes-controles-medicaux');
        Route::get('mon-justificatif/{controleMedicalId}', [MesControlesMedicauxController::class, 'justificatif'])->name('mon-justificatif');

        Route::get('mes-travaux/{exerciceComptableId}', [MesTravauxController::class, 'index'])->name('mes-travaux');
        Route::get('mes-exercices/{exerciceComptableId}', [MesExercicesController::class, 'index'])->name('mes-exercices');
        Route::get('mes-absences/{exerciceComptableId}', [MesAbsencesController::class, 'index'])->name('mes-absences');
        Route::get('mes-decomptes/{exerciceComptableId}', [MesDecomptesController::class, 'index'])->name('mes-decomptes');
        Route::get('mes-interventions/{exerciceComptableId}', [MesInterventionsController::class, 'index'])->name('mes-interventions');

        Route::get('mes-exercices-comptable/{exerciceComptableId}/print', [MesDecomptesController::class, 'printResumeAnnuel'])->name('api.v2.mes-exercices-comptable.print');
        Route::get('mes-decomptes/{decompteId}/print', [MesDecomptesController::class, 'print'])->name('api.v2.mes-decomptes.print');
        Route::get('mon-certificat-salaire/{exerciceComptableId}', [MesDecomptesController::class, 'certificatSalaire'])->name('api.v2.mon-certificat-salaire');

        Route::post('mes-excuses/{exerciceId}', [MesExcusesController::class, 'store'])->name('api.v2.creer-excuse');
        Route::delete('mes-excuses/{exerciceId}', [MesExcusesController::class, 'delete'])->name('api.v2.delete-excuse');
        Route::get('mes-excuses/{exerciceId}/justificatif', [MesExcusesController::class, 'download'])->name('api.v2.download-excuse-justificatif');

        Route::post('mes-absences', [MesAbsencesController::class, 'store'])->name('api.v2.creer-absence');
        Route::put('mes-absences/{absenceId}', [MesAbsencesController::class, 'update'])->name('api.v2.update-absence');
        Route::delete('mes-absences/{absenceId}', [MesAbsencesController::class, 'delete'])->name('api.v2.delete-absence');
    });

    // Paramètres accessible pour tout droit config
    Route::group(['middleware' => 'jwtTokenRole:utilisateur.config,sis.config,sapeur.config,organisation.modification,exercice.config,intervention.config,comptabilite.config,controle_medical.config,materiel.config,fiche_travail.config,absence.config,rta.config,facture.config'], function () {
        Route::apiResource('sis-param', SisParamController::class)->only(['index']);
        Route::apiResource('sis-contacts', SisContactController::class)->only(['index']);
    });

    // Sis Params
    Route::group(['middleware' => 'jwtTokenRole:sis.config'], function () {
        Route::apiResource('sis-contacts', SisContactController::class)->only(['store', 'destroy']);
        Route::apiResource('sis-param', SisParamController::class)->only(['store']);
        Route::apiResource('sis-logo', SisLogoController::class)->only(['store']);
        Route::post('localites-sis', [LocaliteSisController::class, 'store'])->name('api.v2.localite-sis-store');
        Route::delete('localites-sis', [LocaliteSisController::class, 'destroy'])->name('api.v2.localites-sis-destroy');
    });

    Route::group(['middleware' => 'jwtTokenRole:effectif.tout'], function () {
        Route::get('effectif', [SapeurController::class, 'effectif'])->name('api.v2.effectif');
        Route::get('liste-fssp', [SapeurController::class, 'listeFssp'])->name('api.v2.liste-fssp');
        Route::get('liste-foad', [SapeurController::class, 'listeFoad'])->name('api.v2.liste-foad');

        Route::get('trombinoscope', [SapeurController::class, 'trombinoscope'])->name('api.v2.trombinoscope');
    });

    // All
    Route::group(['middleware' => 'jwtTokenSapeurOrRole'], function () {
        // Static Params Sapeurs ---
        Route::get('civilites', [CiviliteController::class, 'index'])->name('api.v2.civilites');
        Route::get('localites', [LocaliteController::class, 'index'])->name('api.v2.localites');
        Route::get('localites-sis', [LocaliteSisController::class, 'index'])->name('api.v2.localites-sis');
        Route::get('telephone-types', [TelephoneTypeController::class, 'index'])->name('api.v2.telephone-types');
        Route::get('permis', [PermisController::class, 'index'])->name('api.v2.permis');

        // Params Sapeurs
        Route::apiResource('grades', GradeController::class)->only(['index']);
        Route::apiResource('fonctions', FonctionController::class)->only(['index']);
        Route::apiResource('cours', CoursController::class)->only(['index']);

        // Interventions
        Route::apiResource('type-intervention', TypeInterventionController::class)->only(['index']);

        // Exercices
        Route::apiResource('exercice-categories', ExerciceCategorieController::class)->only(['index']);
        Route::apiResource('excuses-types', ExcuseTypeController::class)->only(['index']);

        // Contrôles médicaux
        Route::apiResource('medecins', MedecinController::class)->only(['index']);
        Route::apiResource('controles-medicaux-types', ControleMedicalTypeController::class)->only(['index']);

        // Heures supp remplacées par les fiches de travail : liste vide pour l'appli mobile
        Route::get('heure-exercice-types', [ExerciceController::class, 'heureExerciceTypes'])->name('api.v2.heure-exercice-types.index');
    });

    // Sapeurs
    Route::group(['middleware' => 'jwtTokenRole:sapeur.lecture,exercice.lecture,intervention.lecture,organisation.modification,comptabilite.lecture,cours.lecture,materiel.lecture,materiel.inventaire,fiche_travail.saisie_perso,fiche_travail.saisie_commune,fiche_travail.validation,fiche_travail.lecture'], function () {
        Route::apiResource('sapeurs', SapeurController::class)->only(['index']);

        Route::get('statistiques/{id}/civilite', [SapeurStatistiqueController::class, 'civilite']);
        Route::get('statistiques/{id}/fonction', [SapeurStatistiqueController::class, 'fonction']);
        Route::get('statistiques/{id}/grade', [SapeurStatistiqueController::class, 'grade']);
        Route::get('statistiques/{id}/permis', [SapeurStatistiqueController::class, 'permis']);
        Route::get('statistiques/{id}/localite', [SapeurStatistiqueController::class, 'localite']);
    });

    Route::group(['middleware' => 'jwtTokenRole:sapeur.lecture'], function () {
        // Détail complet (n° AVS, IBAN, adresse…) : réservé à la gestion des sapeurs.
        Route::apiResource('sapeurs', SapeurController::class)->only(['show']);
        Route::get('sapeurs/{id}/fiche', [SapeurController::class, 'fiche']);

        Route::apiResource('sapeurs.permis', SapeurPermisController::class)->only(['index']);
        Route::apiResource('sapeurs.telephones', SapeurTelephoneController::class)->only(['index']);
        Route::apiResource('sapeurs.fonctions', SapeurFonctionController::class)->only(['index']);
        Route::apiResource('sapeurs.grades', SapeurGradeController::class)->only(['index']);
        Route::apiResource('sapeurs.mutations', SapeurMutationController::class)->only(['index']);
        Route::apiResource('sapeurs.cours', SapeurCoursController::class)->only(['index']);
        Route::apiResource('sapeurs.photo', SapeurPhotoController::class)->only(['index']);
        Route::apiResource('sapeurs.groupes', SapeurGroupeController::class)->only(['index']);

        // Publipostage
        Route::post('publipostage', [PublipostageController::class, 'index'])->name('publipostage');

        Route::get('sapeurs/{id}/exercices/{exerciceComptableId}', [SapeurExerciceController::class, 'index']);
        Route::get('sapeurs/{id}/interventions/{exerciceComptableId}', [SapeurInterventionController::class, 'index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:sapeur.lecture,materiel.lecture,materiel.inventaire'], function () {
        Route::apiResource('sapeurs.articles', ArticleSapeurController::class)->only(['index']);
        Route::get('sapeurs/{sapeurId}/liste-articles', [ArticleSapeurController::class, 'pdf']);
        Route::get('articles/{articleId}/attributions', [AttributionController::class, 'indexPourArticle']);
        Route::get('sapeurs/{sapeurId}/attributions', [AttributionController::class, 'indexPourSapeur']);
    });

    // Sapeurs
    Route::group(['middleware' => 'jwtTokenRole:sapeur.modification'], function () {
        Route::apiResource('sapeurs', SapeurController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.permis', SapeurPermisController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.telephones', SapeurTelephoneController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.fonctions', SapeurFonctionController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.grades', SapeurGradeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.mutations', SapeurMutationController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('sapeurs.cours', SapeurCoursController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('cours-sapeurs', CoursSapeurController::class)->only(['store']);
        Route::apiResource('sapeurs.photo', SapeurPhotoController::class)->only(['store']);
        Route::delete('sapeurs/{sapeurId}/photo', [SapeurPhotoController::class, 'destroy'])->name('api.v2.sapeur.photo-destroy');

        Route::post('sapeurs/{id}/fin-fonctions', [SapeurFonctionController::class, 'fin']);
        Route::post('sapeurs/{id}/quitter-groupes', [SapeurGroupeController::class, 'quitter']);
        Route::post('sapeurs/{id}/supprimer-convocations', [ConvocationsController::class, 'supprimerConvocations']);

        // Jeton de recrutement (formulaire public d'auto-inscription des recrues)
        Route::get('recrutement/token', [RecrutementTokenController::class, 'show'])->name('api.v2.recrutement-token.show');
        Route::post('recrutement/token', [RecrutementTokenController::class, 'store'])->name('api.v2.recrutement-token.store');
        Route::delete('recrutement/token', [RecrutementTokenController::class, 'destroy'])->name('api.v2.recrutement-token.destroy');

        // Validation d'une recrue (bascule en sapeur réel) ; le rejet réutilise le destroy sapeurs existant
        Route::post('recrues/{id}/valider', [RecrueController::class, 'valider'])->name('api.v2.recrues.valider');
    });

    // Params Sapeur
    Route::group(['middleware' => 'jwtTokenRole:sapeur.config'], function () {
        Route::apiResource('grades', GradeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('fonctions', FonctionController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('cours', CoursController::class)->only(['store', 'update', 'destroy']);
    });

    // Absences
    Route::group(['middleware' => 'jwtTokenSapeurOrRole:absence.lecture'], function () {
        Route::apiResource('absence-param', AbsenceParamController::class)->only(['index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:absence.lecture'], function () {
        Route::get('absences/{exerciceComptableId}', [AbsenceController::class, 'index'])->name('absences.index');
    });
    Route::group(['middleware' => 'jwtTokenRole:absence.modification'], function () {
        Route::apiResource('absences', AbsenceController::class)->only(['store', 'update', 'destroy']);
    });
    Route::group(['middleware' => 'jwtTokenRole:absence.config'], function () {
        Route::apiResource('absence-param', AbsenceParamController::class)->only(['store']);
    });

    // Organisation
    Route::group(['middleware' => 'jwtTokenSapeurOrRole:intervention.lecture,effectif.tout,sapeur.lecture,organisation.modification,comptabilite.lecture'], function () {
        Route::apiResource('groupes', GroupeController::class)->only(['index']);
    });

    // Param organisation
    Route::group(['middleware' => 'jwtTokenRole:organisation.modification'], function () {
        Route::apiResource('groupes', GroupeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('groupes.sapeurs', GroupeSapeursController::class)->only(['store']);
    });

    // Exercices
    Route::group(['middleware' => 'jwtTokenSapeurOrRole:exercice.lecture,exercice.presence,comptabilite.lecture'], function () {
        // Paramètres publiques car nécessaire pour le frontend
        Route::apiResource('excuse-param', ExcuseParamController::class)->only(['index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.lecture,exercice.presence,comptabilite.lecture'], function () {
        Route::apiResource('exercices', ExerciceController::class)->only(['index', 'show']);
        Route::apiResource('exercices.sapeurs', ConvocationsController::class)->only(['index']);

        Route::get('exercices/{id}/liste-presence', [ExerciceController::class, 'listePresence']);
        Route::get('exercices/{id}/liste-appel', [ExerciceController::class, 'listeAppel']);
        Route::get('exercices/{id}/travaux', [TravailController::class, 'parExercice'])->name('api.v2.exercices.travaux');

        Route::get('exercices-absences/{exerciceComptableId}', [ExerciceController::class, 'absences']);

        // Convocations
        Route::get('convocation/{id}', [ConvocationsController::class, 'convocationPdf']);
        Route::apiResource('convocation-param', ConvocationParamController::class)->only(['index']);

        // Statistiques
        Route::get('statistiques/{id}/presence-exercice', [SapeurExerciceController::class, 'stat']);
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.presence'], function () {
        Route::get('exercices-derniers', [ExerciceController::class, 'last'])->name('api.v2.exercices.derniers');

        Route::post('exercices/{id}/sapeurs', [ConvocationsController::class, 'store'])->name('api.v2.exercices.sapeurs.store');
        Route::delete('exercices/{id}/sapeurs', [ConvocationsController::class, 'destroy'])->name('api.v2.exercices.sapeurs.delete');
        // Update presence
        Route::post('exercices/presence/{presenceId}', [ConvocationsController::class, 'updatePresence'])->name('api.v2.exercices.presence.update');
        // Convocations groupées
        Route::put('exercices/{id}/convocations', [ConvocationsController::class, 'updateConvocations'])->name('api.v2.exercices.convocations.update');

        // Heures supp

        // Mobile
        Route::post('exercices/{id}/presences', [ConvocationsController::class, 'updatePresences'])->name('api.v2.exercices.presences');

        // Route::post('exercices/{convocationId}/excuses', [ExcuseController::class, 'store'])->name('api.v2.excuses.store');
        Route::delete('exercices/{exerciceId}/excuses/{sapeurId}', [ExcuseController::class, 'destroy'])->name('api.v2.excuses.delete');
        Route::get('exercices/{exerciceId}/excuses/{sapeurId}/justificatif', [ExcuseController::class, 'downloadJustificatif'])->name('api.v2.exercices.excuse.justificatif');
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.modification'], function () {
        Route::apiResource('exercices', ExerciceController::class)->only(['store', 'update']);
        Route::post('exercices/import', [ExerciceController::class, 'import'])->name('api.v2.exercices.import');
        Route::post('exercices/{id}/dupliquer', [ExerciceController::class, 'dupliquer'])->name('api.v2.exercices.dupliquer');
        Route::apiResource('convocation-param', ConvocationParamController::class)->only(['store']);
        Route::get('sapeurs-convocation', [SapeurController::class, 'convocationSms'])->name('sapeurs-convocation');
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.validation'], function () {
        Route::apiResource('exercices', ExerciceController::class)->only(['destroy']);
        Route::post('exercices/{id}/valider', [ExerciceController::class, 'valider'])->name('api.v2.exercices.valider');
        Route::post('exercices/{id}/devalider', [ExerciceController::class, 'devalider'])->name('api.v2.exercices.devalider');
        Route::post('exercices/{id}/annuler', [ExerciceController::class, 'annuler'])->name('api.v2.exercices.annuler');
        Route::post('exercices/{id}/reactiver', [ExerciceController::class, 'reactiver'])->name('api.v2.exercices.reactiver');
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.config'], function () {
        Route::apiResource('exercice-categories', ExerciceCategorieController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('excuses-types', ExcuseTypeController::class)->only(['store', 'update', 'destroy']);

        Route::apiResource('excuse-param', ExcuseParamController::class)->only(['store']);
    });

    // Fiche de travail
    Route::group(['middleware' => 'jwtTokenRole:fiche_travail.validation,exercice.validation,intervention.validation'], function () {
        Route::post('travaux/{id}/review', [TravailController::class, 'review'])->name('api.v2.travaux.review');
        Route::delete('travaux/{id}/review', [TravailController::class, 'cancelReview'])->name('api.v2.travaux.cancel-review');
    });
    Route::group(['middleware' => 'jwtTokenSapeurOrRole:comptabilite.lecture,comptabilite.modification,fiche_travail.saisie_perso,fiche_travail.saisie_commune,fiche_travail.validation,fiche_travail.lecture'], function () {
        Route::apiResource('travail-types', TravailTypeController::class)->only(['index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:fiche_travail.saisie_perso,fiche_travail.saisie_commune,fiche_travail.validation,fiche_travail.lecture'], function () {
        Route::get('travaux/{exerciceComptableId}', [TravailController::class, 'index'])->name('api.v2.travaux.index');
    });
    Route::group(['middleware' => 'jwtTokenRole:fiche_travail.saisie_perso,fiche_travail.saisie_commune,fiche_travail.validation'], function () {
        Route::apiResource('travaux', TravailController::class)->only(['store', 'update', 'destroy']);
        Route::get('travaux/evenements/{exerciceComptableId}', [TravailController::class, 'evenements'])->name('api.v2.travaux.evenements');
    });
    Route::group(['middleware' => 'jwtTokenRole:fiche_travail.config'], function () {
        Route::apiResource('travail-types', TravailTypeController::class)->only(['store', 'update', 'destroy']);
    });

    // SMS
    Route::group(['middleware' => 'jwtTokenRole:sms.envoie'], function () {
        Route::get('sapeurs-telephones', [SapeurController::class, 'sapeursTelephones'])->name('sapeurs-telephones');
        Route::post('aspsms/send', [AspsmsController::class, 'send'])->name('aspsms-send');
        Route::post('aspsms/{smsId}/cancel', [AspsmsController::class, 'cancel'])->name('aspsms-cancel');
        Route::get('aspsms/credit', [AspsmsController::class, 'credit'])->name('credit');
    });
    Route::group(['middleware' => 'jwtTokenRole:sms.config'], function () {
        Route::apiResource('aspsms/param', AspsmsParamController::class)->only(['index', 'store'])->names([
            'index' => 'api.v2.aspsms.param.index',
            'store' => 'api.v2.aspsms.param.store',
        ]);
    });
    Route::group(['middleware' => 'jwtTokenRole:sms.lecture'], function () {
        Route::get('sms/{exerciceComptableId}', [SmsController::class, 'index'])->name('sms.index');
    });
    Route::group(['middleware' => 'jwtTokenRole:exercice.lecture,sms.lecture'], function () {
        Route::apiResource('exercices.sms', ExerciceSmsController::class)->only('index');
    });

    // RTA
    Route::group(['prefix' => 'rta'], function () {
        Route::group(['middleware' => 'jwtTokenRole:rta.lecture'], function () {
            Route::get('gestsis', [ReferenceRtaController::class, 'getReferenceGestSis'])->name('api.v2.rta.get-gestsis');
            Route::get('reference', [ReferenceRtaController::class, 'getReferenceRta'])->name('api.v2.rta.get');

            Route::get('demandes', [ReferenceRtaController::class, 'demandes'])->name('api.v2.rta.demandes');
            Route::apiResource('fichiers', RtaFichierController::class)->only(['index', 'show']);
            Route::apiResource('agriculteurs', RtaAgriculteurController::class)->only(['index', 'show']);
        });

        Route::group(['middleware' => 'jwtTokenRole:rta.modification'], function () {
            Route::post('reference', [ReferenceRtaController::class, 'setReference'])->name('api.v2.rta.set');
            Route::apiResource('agriculteurs', RtaAgriculteurController::class)->only(['store', 'update', 'destroy']);
            Route::put('agriculteurs/{agriculteurId}/tri', [RtaAgriculteurController::class, 'tri'])->name('api.v2.rta.agriculteurs.tri');
        });

        Route::group(['middleware' => 'jwtTokenRole:rta.config'], function () {
            Route::apiResource('param', RtaParamController::class)->only(['index', 'store'])->names([
                'index' => 'api.v2.rta.param.index',
                'store' => 'api.v2.rta.param.store',
            ]);
        });
    });

    // Interventions
    // Lu aussi par la facturation : tarifs et statuts sont portés par ces lignes
    Route::group(['middleware' => 'jwtTokenRole:intervention.lecture,comptabilite.lecture,facture.lecture'], function () {
        Route::apiResource('interventions', InterventionController::class)->only(['index', 'show']);
        Route::apiResource('interventions.materiels', InterventionMaterielsController::class)->only(['index']);
        Route::apiResource('interventions.vehicules', InterventionVehiculesController::class)->only(['index']);
        Route::get('interventions/{id}/travaux', [TravailController::class, 'parIntervention'])->name('api.v2.interventions.travaux');
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.lecture,comptabilite.lecture'], function () {
        Route::apiResource('interventions.missions', InterventionMissionsController::class)->only(['index']);
        Route::apiResource('interventions.appels', InterventionAppelsController::class)->only(['index']);
        Route::apiResource('interventions.sapeurs', InterventionSapeursController::class)->only(['index']);
        Route::apiResource('interventions.quittances', InterventionQuittancesController::class)->only(['index']);
        Route::apiResource('interventions.groupes', InterventionGroupesController::class)->only(['index']);
        Route::apiResource('interventions.phases', InterventionPhasesController::class)->only(['index']);
        Route::apiResource('interventions.jalons', InterventionJalonsController::class)->only(['index']);

        // Impressions interventions
        Route::get('interventions/{id}/rapport', [InterventionController::class, 'rapport'])->name('api.v2.interventions.rapport');

        // Statistiques véhicule et matériel
        Route::get('statistiques/{id}/materiel', [InterventionStatistiqueController::class, 'materiel']);
        Route::get('statistiques/{id}/vehicule', [InterventionStatistiqueController::class, 'vehicule']);
        Route::get('statistiques/{id}/type-intervention', [InterventionStatistiqueController::class, 'typeIntervention']);
        Route::get('statistiques/{id}/stat-federal', [InterventionStatistiqueController::class, 'statFederal']);
        Route::get('statistiques/{id}/intervention-traitement', [InterventionStatistiqueController::class, 'traitement']);
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.modification'], function () {
        Route::apiResource('interventions', InterventionController::class)->only(['store', 'update', 'destroy']);
        Route::post('interventions-complet', [InterventionController::class, 'complet'])->name('complet');

        Route::post('interventions/{id}/materiels', [InterventionMaterielsController::class, 'store'])->name('api.v2.interventions.materiels.store');
        Route::put('interventions/{id}/materiels', [InterventionMaterielsController::class, 'update'])->name('api.v2.interventions.materiels.update');
        Route::delete('interventions/{id}/materiels', [InterventionMaterielsController::class, 'destroy'])->name('api.v2.interventions.materiels.delete');

        Route::post('interventions/{id}/vehicules', [InterventionVehiculesController::class, 'store'])->name('api.v2.interventions.vehicules.store');
        Route::put('interventions/{id}/vehicules', [InterventionVehiculesController::class, 'update'])->name('api.v2.interventions.vehicules.update');
        Route::delete('interventions/{id}/vehicules', [InterventionVehiculesController::class, 'destroy'])->name('api.v2.interventions.vehicules.delete');

        Route::post('interventions/{id}/missions', [InterventionMissionsController::class, 'store'])->name('api.v2.interventions.missions.store');
        Route::put('interventions/{id}/missions', [InterventionMissionsController::class, 'update'])->name('api.v2.interventions.missions.update');
        Route::delete('interventions/{id}/missions', [InterventionMissionsController::class, 'destroy'])->name('api.v2.interventions.missions.delete');

        Route::post('interventions/{id}/appels', [InterventionAppelsController::class, 'store'])->name('api.v2.interventions.appels.store');
        Route::put('interventions/{id}/appels', [InterventionAppelsController::class, 'update'])->name('api.v2.interventions.appels.update');
        Route::delete('interventions/{id}/appels', [InterventionAppelsController::class, 'destroy'])->name('api.v2.interventions.appels.delete');

        Route::post('interventions/{id}/sapeurs', [InterventionSapeursController::class, 'store'])->name('api.v2.interventions.sapeurs.store');
        Route::put('interventions/{id}/sapeurs', [InterventionSapeursController::class, 'update'])->name('api.v2.interventions.sapeurs.update');
        Route::delete('interventions/{id}/sapeurs', [InterventionSapeursController::class, 'destroy'])->name('api.v2.interventions.sapeurs.delete');

        Route::post('interventions/{id}/quittances', [InterventionQuittancesController::class, 'store'])->name('api.v2.interventions.quittances.store');
        Route::delete('interventions/{id}/quittances', [InterventionQuittancesController::class, 'destroy'])->name('api.v2.interventions.quittances.delete');

        Route::post('interventions/{id}/groupes', [InterventionGroupesController::class, 'store'])->name('api.v2.interventions.groupes.store');
        Route::delete('interventions/{id}/groupes', [InterventionGroupesController::class, 'destroy'])->name('api.v2.interventions.groupes.delete');

        Route::post('interventions/{id}/phases', [InterventionPhasesController::class, 'store'])->name('api.v2.interventions.phases.store');
        Route::put('interventions/{id}/phases', [InterventionPhasesController::class, 'update'])->name('api.v2.interventions.phases.update');
        Route::delete('interventions/{id}/phases', [InterventionPhasesController::class, 'destroy'])->name('api.v2.interventions.phases.delete');

        Route::post('interventions/{id}/jalons', [InterventionJalonsController::class, 'store'])->name('api.v2.interventions.jalons.store');
        Route::put('interventions/{id}/jalons', [InterventionJalonsController::class, 'update'])->name('api.v2.interventions.jalons.update');
        Route::delete('interventions/{id}/jalons', [InterventionJalonsController::class, 'destroy'])->name('api.v2.interventions.jalons.delete');
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.validation'], function () {
        Route::post('interventions/{id}/valider', [InterventionController::class, 'valider'])->name('api.v2.interventions.valider');
        Route::post('interventions/{id}/devalider', [InterventionController::class, 'devalider'])->name('api.v2.interventions.devalider');
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.lecture,intervention.modification,comptabilite.lecture'], function () {
        Route::apiResource('phase-types', PhaseTypeController::class)->only(['index']);
        Route::apiResource('stat-federal', StatFederalController::class)->only(['index']);
        Route::apiResource('stat-intervention', StatInterventionController::class)->only(['index']);
        Route::apiResource('intervention-traitement', InterventionTraitementController::class)->only(['index']);

        // Statistiques
        Route::get('statistiques/{id}/presence-intervention', [InterventionSapeursController::class, 'stat']);
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.lecture'], function () {
        Route::apiResource('alarmes', AlarmeController::class)->only(['index']);

        Route::apiResource('vehicules', VehiculeController::class)->only(['index']);
        Route::apiResource('materiels', MaterielController::class)->only(['index']);
        Route::apiResource('materiel-types-intervention', MaterielTypeInterventionController::class)->only(['index']);
        Route::apiResource('mission-types', MissionTypeController::class)->only(['index']);
        Route::apiResource('telephones', TelephoneController::class)->only(['index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:intervention.config'], function () {
        Route::apiResource('type-intervention', TypeInterventionController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('materiels', MaterielController::class)->only(['store', 'update', 'destroy']);
        Route::get('materiels/migration', [MaterielMigrationController::class, 'index']);
        Route::post('materiels/{id}/migrer', [MaterielMigrationController::class, 'migrer']);
        Route::post('materiels/{id}/migrer-vehicule', [MaterielMigrationController::class, 'migrerVehicule']);
        Route::delete('materiels/{id}/lignes', [MaterielMigrationController::class, 'supprimerLignes']);
        Route::apiResource('stat-intervention', StatInterventionController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('intervention-traitement', InterventionTraitementController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('telephones', TelephoneController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('mission-types', MissionTypeController::class)->only(['store', 'update', 'destroy']);
    });

    // Exercices comptables
    Route::group(['middleware' => 'jwtTokenSapeurOrRole'], function () {
        Route::apiResource('exercices-comptable', ExerciceComptableController::class)->only(['index']);

        // Static param Comptabilite
        Route::get('unites', [UniteController::class, 'index'])->name('api.v2.unites');
    });

    Route::group(['middleware' => 'jwtTokenRole:cours.lecture,comptabilite.lecture'], function () {
        Route::get('cours-sapeurs/{exerciceComptableId}', [CoursSapeurController::class, 'index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:comptabilite.lecture,fiche_travail.config,facture.lecture,facture.config'], function () {
        Route::apiResource('comptes', CompteController::class)->only(['index']);
        Route::apiResource('ecriture-categories', EcritureCategorieController::class)->only(['index']);
    });

    // Comptabilite
    Route::group(['middleware' => 'jwtTokenRole:comptabilite.modification'], function () {
        Route::post('imputation/annuel/{id}', [ImputationController::class, 'annuel']);
        Route::delete('imputation/annuel/{id}', [ImputationController::class, 'cancelAnnuel']);
        Route::post('imputation/cours/{id}', [ImputationController::class, 'cours']);
        Route::delete('imputation/cours/{id}', [ImputationController::class, 'cancelCours']);
        Route::post('imputation/travail', [ImputationController::class, 'travail']);
        Route::delete('imputation/travail/{id}', [ImputationController::class, 'cancelTravail']);
        Route::post('imputation/exercice/{id}', [ImputationController::class, 'exercice']);
        Route::delete('imputation/exercice/{id}', [ImputationController::class, 'cancelExercice']);
        Route::post('imputation/intervention/{id}', [ImputationController::class, 'intervention']);
        Route::delete('imputation/intervention/{id}', [ImputationController::class, 'cancelIntervention']);

        Route::apiResource('ecritures', EcritureController::class)->only(['store', 'update', 'destroy']);

        Route::post('decomptes/creer-annuel', [DecompteController::class, 'creerAnnuel']);
        Route::post('decomptes/creer-sapeur', [DecompteController::class, 'creerSapeur']);
        Route::post('decomptes/creer-exercice', [DecompteController::class, 'creerExercice']);
        Route::apiResource('decomptes', DecompteController::class)->only(['destroy']);

        // Amendes
        Route::post('generer-amendes/{id}/sapeur/{sapeurId}', [AmendeSapeurController::class, 'sapeur']);
        Route::post('generer-amendes/{id}', [AmendeSapeurController::class, 'annuel']);
    });

    Route::group(['middleware' => 'jwtTokenRole:comptabilite.lecture'], function () {
        Route::get('ecritures/exercices/{id}', [EcritureController::class, 'exercices']);
        Route::get('ecritures/exercice/{id}', [EcritureController::class, 'exercice']);
        Route::get('ecritures/annuel/{id}', [EcritureController::class, 'annuel']);
        Route::get('ecritures/amende/{id}', [EcritureController::class, 'amende']);
        Route::get('ecritures/intervention/{id}', [EcritureController::class, 'intervention']);
        Route::get('ecritures/divers/{id}', [EcritureController::class, 'divers']);
        Route::get('ecritures/{id}', [EcritureController::class, 'all']);

        Route::get('comptes/{id}/ecritures/{exerciceComptableId}', [CompteController::class, 'ecritures']);

        Route::get('exercices-comptable/{exercieComptableId}/comptes/{compteId}/justificatif', [CompteController::class, 'justificatifIndividuel']);
        Route::get('exercices-comptable/{exercieComptableId}/justificatif', [CompteController::class, 'justificatifComplet']);

        // Params Comptabilite
        Route::apiResource('indemnites-exercice-types', IndemniteExerciceTypeController::class)->only(['index']);
        Route::apiResource('indemnites-intervention-types', IndemniteInterventionTypeController::class)->only(['index']);
        Route::apiResource('indemnites-cours-types', IndemniteCoursTypeController::class)->only(['index']);
        Route::apiResource('frais-indemnites-types', FraisIndemniteTypeController::class)->only(['index']);
        Route::apiResource('frais-indemnites-annuel-types', FraisIndemniteAnnuelTypeController::class)->only(['index']);

        // Décomptes
        Route::get('decomptes/{id}/ecritures', [DecompteController::class, 'ecritures']);
        Route::get('decomptes/exercice-comptable/{id}', [DecompteController::class, 'getByExerciceComptable']);
        Route::get('decomptes/{id}/iso20022', [DecompteController::class, 'iso20022']);
        Route::get('decomptes/{id}/a-facturer', [DecompteController::class, 'aFacturer']);
        Route::get('decomptes/{id}/export-ecritures', [DecompteController::class, 'exportEcritures']);
        Route::get('decomptes/{id}/print', [DecompteController::class, 'print']);
        Route::get('decomptes/{id}/print-par-sapeur', [DecompteController::class, 'printParSapeur']);
        Route::get('decomptes/{id}/print-par-sapeur/{sapeurId}', [DecompteController::class, 'printPourSapeur']);
        Route::get('decomptes/{id}/print-par-compte', [DecompteController::class, 'printParCompte']);
        Route::apiResource('decomptes', DecompteController::class)->only(['show']);

        // Params Amendes
        Route::apiResource('amendes', AmendeController::class)->only(['index']);

        // Certificats de salaire et résumé
        Route::get('exercices-comptable/{ExerciceComptableId}/resume-pour-sapeur/{sapeurId}', [DecompteController::class, 'resumePourSapeur']);
        Route::get('exercices-comptable/{ExerciceComptableId}/resume-par-sapeur', [DecompteController::class, 'resumeParSapeur']);
        Route::get('exercices-comptable/{ExerciceComptableId}/certificat-salaire', [DecompteController::class, 'certificatSalaire']);
        Route::get('exercices-comptable/{ExerciceComptableId}/certificat-salaire/{SapeurId}', [DecompteController::class, 'certificatSalaireSapeur']);

        // Statistiques
        Route::get('statistiques/{id}/categorie-comptable', [ComptabiliteStatistiqueController::class, 'categorie']);
        Route::get('statistiques/{id}/compte', [ComptabiliteStatistiqueController::class, 'compte']);
        Route::get('statistiques/{id}/module-comptable', [ComptabiliteStatistiqueController::class, 'module']);
    });

    Route::group(['middleware' => 'jwtTokenRole:comptabilite.config'], function () {
        Route::apiResource('exercices-comptable', ExerciceComptableController::class)->only(['store', 'update']);
        //TODO: Regarder que faire avec cloturer, déjà modifiable via la route update pour le moment
        // Route::post('exercice-comptable/{id}/cloturer', [ExerciceComptableController::class, 'cloturer']);

        Route::apiResource('avs-param', AvsParamController::class)->only(['index', 'store']);

        Route::apiResource('comptes', CompteController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('indemnites-exercice-types', IndemniteExerciceTypeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('indemnites-intervention-types', IndemniteInterventionTypeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('frais-indemnites-annuel', FraisIndemniteAnnuelController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('frais-indemnites-annuel-types', FraisIndemniteAnnuelTypeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('ecriture-categories', EcritureCategorieController::class)->only(['store', 'update', 'destroy']);

        Route::apiResource('amendes', AmendeController::class)->only(['store']);

        Route::apiResource('indemnites-cours-types', IndemniteCoursTypeController::class)->only(['store', 'update', 'destroy']);
    });

    // Facturation des interventions
    Route::group(['middleware' => 'jwtTokenRole:facture.lecture,facture.config'], function () {
        Route::apiResource('facturation-param', FacturationParamController::class)->only(['index']);
        Route::apiResource('tarif-grilles', TarifGrilleController::class)->only(['index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:facture.lecture'], function () {
        Route::get('interventions-a-facturer', [InterventionFacturationController::class, 'index']);
    });
    Route::group(['middleware' => 'jwtTokenRole:facture.lecture,comptabilite.lecture'], function () {
        Route::get('interventions/{id}/facturation', [InterventionFacturationController::class, 'show']);
        Route::get('interventions/{id}/facturation/lignes', [InterventionFacturationController::class, 'lignes']);
        Route::get('interventions/{id}/facturation/apercu', [InterventionFacturationController::class, 'apercu']);
        Route::get('interventions/{id}/facturation-positions/{positionId}/justificatif', [InterventionFacturationPositionController::class, 'telechargerJustificatif']);
        Route::apiResource('interventions.factures', InterventionFacturesController::class)->only(['index']);

        Route::apiResource('factures', FactureController::class)->only(['index', 'show']);
        Route::get('factures/{id}/print', [FactureController::class, 'print']);
        Route::get('factures/{id}/rappels/{rappelId}/print', [FactureRappelController::class, 'print']);
    });
    // La décision de facturer peut se prendre à la validation du rapport, sans préparer la facture
    Route::group(['middleware' => 'jwtTokenRole:intervention.validation,facture.modification'], function () {
        Route::put('interventions/{id}/statut-facturation', [InterventionFacturationController::class, 'statut']);
    });
    Route::group(['middleware' => 'jwtTokenRole:facture.modification'], function () {
        // Préparation
        Route::post('interventions/{id}/facturation', [InterventionFacturationController::class, 'store']);
        Route::put('interventions/{id}/facturation', [InterventionFacturationController::class, 'update']);
        Route::put('interventions/{id}/facturation/vehicules/{ligneId}', [InterventionFacturationController::class, 'vehicule']);
        Route::put('interventions/{id}/facturation/materiels/{ligneId}', [InterventionFacturationController::class, 'materiel']);
        Route::put('interventions/{id}/facturation/travaux/{travailId}', [InterventionFacturationController::class, 'travail']);
        Route::post('interventions/{id}/facturation/emission', [InterventionFacturationController::class, 'emettre']);
        Route::apiResource('interventions.facturation-positions', InterventionFacturationPositionController::class)->only(['store', 'update', 'destroy']);
        Route::post('interventions/{id}/facturation-positions/{positionId}/justificatif', [InterventionFacturationPositionController::class, 'ajouterJustificatif']);
        Route::delete('interventions/{id}/facturation-positions/{positionId}/justificatif', [InterventionFacturationPositionController::class, 'supprimerJustificatif']);

        // Factures
        Route::apiResource('factures', FactureController::class)->only(['destroy']);
        Route::apiResource('factures.rappels', FactureRappelController::class)->only(['store', 'destroy']);
        Route::post('factures/{id}/annulation', [FactureStatutController::class, 'annuler']);
        Route::delete('factures/{id}/annulation', [FactureStatutController::class, 'retablir']);
        Route::post('factures/{id}/paiement', [FactureStatutController::class, 'payer']);
        Route::delete('factures/{id}/paiement', [FactureStatutController::class, 'annulerPaiement']);
    });
    // Comptabilisation de la facture et de son paiement : droit de la comptabilité
    Route::group(['middleware' => 'jwtTokenRole:comptabilite.modification'], function () {
        Route::post('factures/{id}/comptabilisation', [FactureStatutController::class, 'comptabiliser']);
        Route::delete('factures/{id}/comptabilisation', [FactureStatutController::class, 'annulerComptabilisation']);
        Route::post('factures/{id}/comptabilisation-paiement', [FactureStatutController::class, 'comptabiliserPaiement']);
        Route::delete('factures/{id}/comptabilisation-paiement', [FactureStatutController::class, 'annulerComptabilisationPaiement']);
    });
    Route::group(['middleware' => 'jwtTokenRole:facture.config'], function () {
        Route::apiResource('facturation-param', FacturationParamController::class)->only(['store']);
        Route::apiResource('tarif-grilles', TarifGrilleController::class)->only(['store', 'update', 'destroy']);
        Route::post('tarif-grilles/{id}/dupliquer', [TarifGrilleController::class, 'dupliquer']);
        Route::apiResource('tarif-grilles.tarifs', TarifController::class)->only(['store', 'update', 'destroy']);
        Route::put('tarif-grilles/{grilleId}/tarifs/{id}/tri', [TarifController::class, 'updateTri']);
    });

    // Controles médicaux
    Route::group(['middleware' => 'jwtTokenRole:controle_medical.lecture'], function () {
        Route::apiResource('controles-medicaux', ControleMedicalController::class)->only(['index', 'show']);
        Route::get('controles-medicaux/{id}/justificatif', [JustificatifController::class, 'show']);

        // Controles médicaux pour sapeur
        Route::apiResource('sapeurs.controles-medicaux', SapeurControleMedicalController::class)->only(['index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:controle_medical.modification'], function () {
        Route::apiResource('controles-medicaux', ControleMedicalController::class)->only(['store', 'update', 'destroy']);
        Route::post('controles-medicaux/{id}/justificatif', [JustificatifController::class, 'store']);
        Route::delete('controles-medicaux/{id}/justificatif', [JustificatifController::class, 'destroy']);
    });

    Route::group(['middleware' => 'jwtTokenRole:controle_medical.config'], function () {
        Route::apiResource('medecins', MedecinController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('controles-medicaux-types', ControleMedicalTypeController::class)->only(['store', 'update', 'destroy']);
    });

    // Matériel
    Route::group(['middleware' => 'jwtTokenSapeurOrRole:materiel.lecture,materiel.inventaire'], function () {
        Route::apiResource('materiel-types', MaterielTypeController::class)->only(['index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:sapeur.lecture,materiel.lecture,materiel.inventaire'], function () {
        Route::apiResource('materiel-categories', MaterielCategorieController::class)->only(['index']);
        Route::apiResource('couleurs', CouleurController::class)->only(['index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.lecture'], function () {
        Route::apiResource('materiel-types.articles', MaterielTypeArticleController::class)->only(['index']);
        Route::apiResource('batterie-types', BatterieTypeController::class)->only(['index']);
        Route::apiResource('tuyau-diametres', TuyauDiametreController::class)->only(['index']);
        Route::get('materiel-types/statuts', [MaterielTypeController::class, 'statuts']);
        Route::get('materiel-types/articles-perimes', [MaterielTypeController::class, 'articlesPerimes']);
        Route::get('materiel-types/articles-sans-numero', [MaterielTypeController::class, 'articlesSansNumero']);
        Route::get('articles/a-recuperer', [ArticleController::class, 'aRecuperer']);
        Route::apiResource('articles', ArticleController::class)->only(['index']);

        Route::apiResource('emplacements.articles', ArticleEmplacementController::class)->only(['index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.modification'], function () {
        Route::apiResource('emplacements', EmplacementController::class)->only(['store', 'update', 'destroy']);
        Route::put('emplacements/{id}/tri', [EmplacementController::class, 'updateTri']);
        Route::post('emplacements/{emplacement}/dupliquer-enfants', [EmplacementController::class, 'dupliquerEnfants']);

        // Attribution et retour de matériel
        Route::apiResource('sapeurs.articles', ArticleSapeurController::class)->only(['store']);
        Route::apiResource('emplacements.articles', ArticleEmplacementController::class)->only(['store']);

        // Batch Modifier des articles
        Route::post('articles', [ArticleController::class, 'create'])->name('articles.create');
        Route::put('articles', [ArticleController::class, 'update'])->name('articles.update');
        Route::delete('articles', [ArticleController::class, 'destroy'])->name('articles.destroy');
        Route::post('articles/supprimer-lot', [ArticleController::class, 'supprimerLot'])->name('articles.supprimer-lot');
        Route::post('articles/restaurer', [ArticleController::class, 'restaurer'])->name('articles.restaurer');
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.config'], function () {
        Route::apiResource('couleurs', CouleurController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('materiel-categories', MaterielCategorieController::class)->only(['store', 'update', 'destroy']);
        Route::put('materiel-categories/{id}/tri', [MaterielCategorieController::class, 'updateTri']);
        Route::apiResource('materiel-types', MaterielTypeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('batterie-types', BatterieTypeController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('tuyau-diametres', TuyauDiametreController::class)->only(['store', 'update', 'destroy']);
    });

    // Contrôles & Inspections
    // Déclarées avant controles/{controle} (show) pour ne pas être capturées par celle-ci.
    Route::group(['middleware' => 'jwtTokenRole:materiel.lecture'], function () {
        Route::get('controles/statuts', [ControleController::class, 'statuts']);
        Route::get('controles/articles-a-controler', [ControleController::class, 'articlesAControler']);
        Route::get('controles/articles-limite-executions', [ControleController::class, 'articlesLimiteExecutions']);
        Route::apiResource('controles.taches', ControleTacheController::class)->only(['index'])->parameters(['taches' => 'tache']);
        Route::apiResource('controles.materiel-types', ControleMaterielTypeController::class)->only(['index']);
        Route::get('controles/{controle}/dernieres-executions', [ControleExecController::class, 'dernieresExecutionsParArticle']);
    });

    // Historique des contrôles d'un article, affiché dans ModalArticleInfo
    // (aussi ouverte depuis la fiche d'un sapeur, avec sapeur.lecture).
    Route::group(['middleware' => 'jwtTokenRole:sapeur.lecture,materiel.lecture,materiel.inventaire'], function () {
        Route::apiResource('controles', ControleController::class)->only(['index', 'show']);
        Route::get('articles/{article}/controle-execs', [ControleExecController::class, 'indexForArticle']);
        Route::get('articles/{article}/controle-composants', [ControleExecController::class, 'composantsForArticle']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.lecture,materiel.inventaire'], function () {
        // L'arbre des emplacements sert aussi à l'inventaire (étiquettes, chemins)
        Route::apiResource('emplacements', EmplacementController::class)->only(['index']);
        // Consultation des inventaires (liste et détail)
        Route::apiResource('inventaires', InventaireController::class)->only(['index', 'show']);
        // Écarts d'un inventaire validé, comparés au stock actuel
        Route::get('inventaires/{inventaire}/ecarts', [InventaireEcartController::class, 'index']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.inventaire'], function () {
        // Démarrage sur un emplacement et ses sous-emplacements, ou abandon d'un inventaire en cours
        Route::apiResource('inventaires', InventaireController::class)->only(['store', 'destroy']);
        // Saisie : pièces vérifiées, matériel en plus, lots comptés, nœud conforme
        Route::apiResource('inventaires.lignes', InventaireLigneController::class)->only(['store', 'update', 'destroy']);
        Route::get('inventaires/{inventaire}/article-par-numero', [InventaireLigneController::class, 'articleParNumero']);
        Route::put('inventaires/{inventaire}/lots/{ligne}', [InventaireLigneController::class, 'compterLot']);
        Route::post('inventaires/{inventaire}/emplacements/{emplacement}/conformes', [InventaireLigneController::class, 'marquerConformes']);
        // Validation : la saisie est terminée, l'inventaire n'est plus en cours
        Route::post('inventaires/{id}/valider', [InventaireController::class, 'valider'])->name('api.v2.inventaires.valider');
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.modification'], function () {
        // Traitement d'un écart d'inventaire validé : décision définitive, appliquée au stock
        Route::post('inventaires/{inventaire}/ecarts/traiter', [InventaireEcartController::class, 'traiter']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.controle'], function () {
        // Exécution d'un contrôle par article (trigger_type dans le body : PERIODIQUE, NON_PERIODIQUE)
        Route::post('controles/{controle}/articles/{article}/execs', [ControleExecController::class, 'store']);
        Route::post('controles/{controle}/execs-multiple', [ControleExecController::class, 'storeMultiple']);
        Route::put('controle-execs/{id}', [ControleExecController::class, 'update']);
        Route::delete('controle-execs/{id}', [ControleExecController::class, 'destroy']);
    });

    Route::group(['middleware' => 'jwtTokenRole:materiel.config'], function () {
        Route::apiResource('controles', ControleController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('controles.taches', ControleTacheController::class)->only(['store', 'update', 'destroy'])->parameters(['taches' => 'tache']);
        Route::apiResource('controles.materiel-types', ControleMaterielTypeController::class)->only(['store', 'update', 'destroy']);
    });

    // TODO: Ajouter route type d'unité
    // (optionnel) Liste des dernières interventions (30 derniers jours)
});
