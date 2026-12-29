<?php

namespace App\Notifications;

use App\Models\Convention;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Documents envoyés à l'entreprise d'accueil par l'étudiant ; les réponses arrivent chez l'étudiant.
 * Avant la validation : convention à signer et fiche de notation. Après : fiche de notation seule, à remplir en fin de stage.
 */
class ConventionASigner extends Notification
{
    public function __construct(public Convention $convention, private ?string $pdf, private string $fiche) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->convention;
        $etudiant = $c->student->user;
        $courriel = $c->infos['st_mail'] ?? $etudiant->email;

        $signer = $this->pdf !== null;
        $mail = (new MailMessage)->subject(($signer ? 'Convention de stage à signer · ' : 'Fiche de notation du stage · ').$etudiant->name)->replyTo($courriel, $etudiant->name)
            ->view(['html' => 'mail-avis', 'text' => 'mail-avis-texte'], [
                'nom' => $c->infos['ent_rep'] ?? '', 'titre' => $signer ? 'Une convention de stage à signer' : 'La fiche de notation du stage', 'categorie' => 'STAGE EVC',
                'introduction' => $etudiant->name.', étudiant à l’École Virtuelle des Créatifs (EVC), '.($signer ? 'vous envoie sa convention de stage et la fiche de notation à remplir à la fin du stage. Les deux documents sont en pièces jointes.'
                    : 'vous envoie la fiche de notation de son stage. Le document est en pièce jointe.'),
                'libelleMiseEnAvant' => 'STAGIAIRE', 'miseEnAvant' => $etudiant->name, 'url' => null, 'actionLabel' => '',
                'details' => array_filter(['Formation' => $c->formation->name, 'Entreprise d’accueil' => $c->company_name, 'Convention n°' => $c->number,
                    'Stage' => $c->starts_on ? 'du '.$c->starts_on->translatedFormat('j F Y').' au '.$c->ends_on->translatedFormat('j F Y') : null]),
                'etapes' => $signer ? ['Vérifiez la convention et complétez-la si besoin.', 'Signez et apposez votre cachet en page 3.', 'Renvoyez la convention au stagiaire, à l’adresse '.$courriel.'.', 'Gardez la fiche de notation : le maître de stage la remplit à la fin du stage.']
                    : ['Notez les cinq critères et inscrivez le total sur 100.', 'Signez et apposez votre cachet.', 'Renvoyez la fiche au stagiaire, à l’adresse '.$courriel.'.'],
                'conseil' => $signer ? 'Le stage commence après la validation de la convention par l’EVC.' : 'La fiche se remplit à la fin du stage. L’EVC en a besoin pour valider le stage.', 'signature' => 'Apprenez autrement.',
                'notePiedDePage' => 'Vous recevez cet e-mail parce que '.$etudiant->name.' vous a indiqué comme entreprise d’accueil.',
            ]);
        if ($signer) {
            $mail->attachData($this->pdf, 'convention-de-stage-'.$c->student->matricule.'.pdf', ['mime' => 'application/pdf']);
        }

        return $mail->attachData($this->fiche, 'fiche-de-notation-'.$c->student->matricule.'.pdf', ['mime' => 'application/pdf']);
    }
}
