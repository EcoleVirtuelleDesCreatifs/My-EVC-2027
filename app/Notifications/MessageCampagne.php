<?php

namespace App\Notifications;

use App\Models\Campagne;
use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Message de relance envoyé à un contact, avec lien de désinscription. */
class MessageCampagne extends Notification
{
    public function __construct(public Campagne $campagne, public NewsletterSubscriber $contact) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->campagne;
        $prenom = trim((string) $this->contact->name);
        $texte = trim(preg_replace('/\s+([,.!])/u', '$1', str_replace('{nom}', $prenom, (string) $c->message)));

        return (new MailMessage)->subject($c->sujet)
            ->view(['html' => 'mail-actualite', 'text' => 'mail-actualite-texte'], ['titre' => $c->sujet, 'categorie' => 'École Virtuelle des Créatifs', 'chapeau' => $texte, 'couverture' => null,
                'articleUrl' => $c->lien ?: url('/preinscription'), 'bouton' => $c->bouton ?: 'Faire ma préinscription', 'rubrique' => 'École Virtuelle des Créatifs',
                'motif' => 'Vous recevez cet e-mail car vous avez contacté l’EVC, demandé un programme ou suivi une formation.', 'desabonnement' => 'Ne plus recevoir nos e-mails',
                'desinscriptionUrl' => $this->contact->desinscriptionUrl()]);
    }
}
