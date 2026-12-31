<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Rappel envoyé depuis la fiche candidature tant que le test d'éligibilité (questionnaire SAOP) n'est pas terminé. */
class RelanceQuestionnaire extends CandidatureRecue
{
    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->candidature;
        $mail = parent::toMail($notifiable);
        $mail->subject('Rappel : votre test d’éligibilité EVC vous attend ('.$c->reference.')');
        $mail->viewData['titre'] = 'Votre test d’éligibilité vous attend';
        $mail->viewData['messageEtape'] = $c->saop_started_at
            ? 'Vous avez commencé votre test d’éligibilité, mais il n’est pas encore envoyé. Reprenez-le dès maintenant : il vous reste '.$c->saopMinutes().' min, et vos réponses déjà enregistrées sont conservées.'
            : 'Votre profil a été retenu et il ne manque plus que votre test d’éligibilité pour avancer. Prévoyez 30 minutes au calme : le temps commence seulement quand vous cliquez sur « Démarrer le questionnaire ». Une question ou une difficulté ? Écrivez-nous, nous vous aidons.';
        $mail->viewData['questionnaireUrl'] = $c->saopUrl();

        return $mail;
    }
}
