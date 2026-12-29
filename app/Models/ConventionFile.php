<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fichier déposé dans une e-convention ; chaque nouveau dépôt crée une version, les précédentes sont conservées. */
class ConventionFile extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['signee' => 'Convention signée', 'rapport' => 'Rapport de stage', 'notation' => 'Fiche de notation', 'attestation' => 'Attestation de fin de stage'];

    public function convention(): BelongsTo
    {
        return $this->belongsTo(Convention::class);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }

    /** Type MIME d'affichage dans le navigateur ; null : téléchargement seulement. */
    public function inlineMime(): ?string
    {
        return ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$this->extension()] ?? null;
    }

    public function icon(): string
    {
        return match ($this->extension()) {
            'pdf' => 'fa-file-pdf', 'jpg', 'jpeg', 'png' => 'fa-file-image', 'doc', 'docx', 'odt' => 'fa-file-word', default => 'fa-file',
        };
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1, ',', ' ').' Mo' : max(1, (int) round($this->size / 1024)).' Ko';
    }
}
