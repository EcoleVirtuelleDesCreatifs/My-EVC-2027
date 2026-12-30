<?php

namespace App\Notifications;

use App\Models\StudioEvaluation;
use App\Support\Excellence;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Projet à évaluer, envoyé à un membre du jury avec son lien privé. */
class JuryStudio extends Notification
{
    public function __construct(public StudioEvaluation $evaluation, public bool $rappel = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $g = $this->evaluation->groupe;
        $avant = $g->jury_due_at->translatedFormat('l j F Y à H\hi');

        return (new MailMessage)->subject(($this->rappel ? 'Rappel : ' : '').'Projet à évaluer, '.$g->nom.' · EVC')
            ->view(['html' => 'mail-avis', 'text' => 'mail-avis-texte'], [
                'nom' => $this->evaluation->membre->nom, 'titre' => $this->rappel ? 'Votre évaluation est attendue' : 'Un projet attend votre évaluation', 'categorie' => 'JURY STUDIO CREATIVE',
                'introduction' => ($this->rappel ? 'Nous n’avons pas encore reçu votre évaluation de ce projet étudiant.' : 'Merci de faire partie du jury de l’École Virtuelle des Créatifs. Un groupe d’étudiants vient de terminer son projet et nous vous confions son évaluation, à huis clos.')
                    .' Tout se fait en ligne, en quelques minutes, sans créer de compte.',
                'libelleMiseEnAvant' => 'À RENDRE AVANT LE', 'miseEnAvant' => $avant,
                'details' => array_filter(['Groupe' => $g->nom, 'Projet' => $g->projet, 'Formation' => $g->formation->name]),
                'etapes' => ['Ouvrez votre lien privé et confirmez la réception.', 'Consultez le brief et le projet.', 'Notez le projet et la part de chaque étudiant, puis envoyez.'],
                'conseil' => 'Ce lien vous est personnel : ne le transférez pas. Si vous connaissez un membre du groupe, vous pouvez vous désister depuis la page.',
                'actionLabel' => 'Évaluer le projet', 'aideAction' => 'Aucun compte n’est nécessaire. Le délai est de '.Excellence::DELAI_JURY_H.' heures.', 'url' => $this->evaluation->lien(),
            ]);
    }
}
