<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Bilan d'éligibilité envoyé à l'étudiant, avec son image en pièce jointe. */
class BilanEligibilite extends Avis
{
    public function __construct(string $title, string $body, ?string $url, array $mailData, private string $image)
    {
        parent::__construct($title, $body, $url, 'fa-award', 'info', true, $mailData);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return parent::toMail($notifiable)->attachData($this->image, 'mon-eligibilite-evc.png', ['mime' => 'image/png']);
    }
}
