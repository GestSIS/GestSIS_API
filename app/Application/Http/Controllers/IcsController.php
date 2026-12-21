<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Exceptions\NotReportableException;
use App\Models\Exercice;
use App\Models\IcsToken;
use App\Models\ExerciceSapeur;
use App\Models\SisParam;
use App\Support\Sis;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Spatie\IcalendarGenerator\Components\Calendar;
use Spatie\IcalendarGenerator\Components\Event;
use Spatie\IcalendarGenerator\Enums\EventStatus;
use Symfony\Component\HttpFoundation\Response;

class IcsController extends Controller
{
    /**
     * Flux ICS public (protégé par token) des exercices d'un sapeur pour un SIS donné.
     * Accessible sans authentification JWT : consommé par des clients calendrier (Google, Outlook, Apple).
     */
    public function show(Request $request, string $sisKey, string $token)
    {
        if (!App::environment('testing')) {
            if (!Sis::isValid($sisKey)) {
                throw new NotReportableException([], 'Page introuvable', status: 404);
            }

            Sis::use($sisKey);
        }

        $icsToken = IcsToken::where('token', $token)->first();
        if ($icsToken === null) {
            throw new NotReportableException([], 'Page introuvable', status: 404);
        }

        $convoqueParExerciceId = ExerciceSapeur::where('sapeur_id', $icsToken->sapeur_id)
            ->pluck('convoque', 'exercice_id');

        $exercices = Exercice::whereIn('id', $convoqueParExerciceId->keys())
            ->orderBy('date')
            ->get();

        $sisNom = SisParam::first()?->nom;

        $calendar = Calendar::create($sisNom !== null ? "GestSIS - {$sisNom}" : 'GestSIS')
            ->refreshInterval(60)
            ->event($exercices->map(function (Exercice $exercice) use ($convoqueParExerciceId) {
                $starts = Carbon::parse($exercice->date . ' ' . $exercice->heure, 'Europe/Zurich');
                $ends = $starts->clone()->addMinutes((int) $exercice->duree);
                $reminder = $starts->clone()->subDay()->setTime(18, 0);
                $convoque = (bool) $convoqueParExerciceId->get($exercice->id);
                $annule = $exercice->statut === 0;

                $suffixe = match (true) {
                    $annule => ' - ANNULÉ',
                    !$convoque => ' - pour info',
                    default => '',
                };

                $title = $exercice->designation . $suffixe;

                $event = Event::create($title)
                    ->uniqueIdentifier("exercice-{$exercice->id}@gestsis")
                    ->startsAt($starts)
                    ->endsAt($ends)
                    ->alertMinutesBefore((int) $reminder->diffInMinutes($starts), $title);

                if ($annule) {
                    $event->status(EventStatus::Cancelled)->transparent();
                } elseif (!$convoque) {
                    $event->status(EventStatus::Tentative)->transparent();
                }

                if ($exercice->communications !== null && $exercice->communications !== '') {
                    $event->description($exercice->communications);
                }

                if ($exercice->lieu !== null && $exercice->lieu !== '') {
                    $event->address($exercice->lieu);
                }

                return $event;
            })->all());

        return response($calendar->get(), Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="agenda.ics"',
        ]);
    }
}
