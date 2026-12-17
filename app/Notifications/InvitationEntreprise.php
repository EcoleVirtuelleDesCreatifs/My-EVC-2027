<?php

namespace App\Notifications;

use App\Models\RecoCompany;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail : l'entreprise est sélectionnée pour le RECO 60. */
class InvitationEntreprise extends Notification
{
    public function __construct(public RecoCompany $company) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Votre entreprise est sélectionnée pour le RECO 60')
            ->view(['html' => 'mail-avis', 'text' => 'mail-avis-texte'], [
                'nom' => $this->company->manager_name, 'titre' => 'Votre entreprise est sélectionnée', 'categorie' => 'PROGRAMME RECO 60',
                'introduction' => '« '.$this->company->name.' » a été retenue pour le RECO 60 de l\'École Virtuelle des Créatifs. Un étudiant travaillera gratuitement avec vous pendant 60 jours, sur les tâches que vous lui confierez.',
                'miseEnAvant' => null, 'libelleMiseEnAvant' => '', 'details' => [],
                'etapes' => ['Acceptez l\'invitation et choisissez votre mot de passe.', 'Présentez votre entreprise, vos pages et vos objectifs.', 'Donnez des tâches à votre étudiant, confirmez son travail et notez-le.'],
                'conseil' => 'Ce lien est personnel et valable '.RecoCompany::INVITATION_JOURS.' jours.', 'actionLabel' => 'Voir l\'invitation', 'url' => $this->company->lien(),
            ]);
    }
}
