<?php

namespace App\Notifications;

use App\Models\Convention;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Convention envoyée à l'entreprise d'accueil par l'étudiant, PDF joint ; les réponses arrivent chez l'étudiant. */
class ConventionASigner extends Notification
{
    public function __construct(public Convention $convention, private string $pdf) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->convention;
        $etudiant = $c->student->user;
        $courriel = $c->infos['st_mail'] ?? $etudiant->email;

        return (new MailMessage)->subject('Convention de stage à signer · '.$etudiant->name)->replyTo($courriel, $etudiant->name)
            ->view(['html' => 'mail-avis', 'text' => 'mail-avis-texte'], [
                'nom' => $c->infos['ent_rep'] ?? '', 'titre' => 'Une convention de stage à signer', 'categorie' => 'CONVENTION DE STAGE',
                'introduction' => $etudiant->name.', étudiant à l’École Virtuelle des Créatifs (EVC), vous envoie sa convention de stage. Le document est en pièce jointe.',
                'libelleMiseEnAvant' => 'STAGIAIRE', 'miseEnAvant' => $etudiant->name, 'url' => null, 'actionLabel' => '',
                'details' => array_filter(['Formation' => $c->formation->name, 'Entreprise d’accueil' => $c->company_name, 'Convention n°' => $c->number,
                    'Stage' => $c->starts_on ? 'du '.$c->starts_on->translatedFormat('j F Y').' au '.$c->ends_on->translatedFormat('j F Y') : null]),
                'etapes' => ['Vérifiez les informations et complétez-les si besoin.', 'Signez et apposez votre cachet en page 3.', 'Renvoyez le document au stagiaire, à l’adresse '.$courriel.'.'],
                'conseil' => 'Le stage commence après la validation de la convention par l’EVC.', 'signature' => 'Apprenez autrement.',
                'notePiedDePage' => 'Vous recevez cet e-mail parce que '.$etudiant->name.' vous a indiqué comme entreprise d’accueil.',
            ])
            ->attachData($this->pdf, 'convention-de-stage-'.$c->student->matricule.'.pdf', ['mime' => 'application/pdf']);
    }
}
