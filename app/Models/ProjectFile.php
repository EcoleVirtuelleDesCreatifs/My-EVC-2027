<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fichier joint aux consignes d'un projet. */
class ProjectFile extends Model
{
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'svg',
        'ai', 'psd', 'indd', 'idml', 'eps', 'zip', 'rar', 'mp4', 'mov', 'mp3', 'wav', 'ttf', 'otf'];

    /** Images affichées dans le texte des consignes. */
    public const IMAGES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const IMAGE_MAX_MB = 10;

    public const MAX_MB = 50;

    public const MAX_FILES = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['inline' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return array{label: string, icon: string} */
    public static function format(string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        [$label, $icon] = \App\Support\Portfolio::FORMATS[$ext] ?? match (true) {
            in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) => ['Image '.strtoupper($ext), 'fa-file-image'],
            in_array($ext, ['mp3', 'wav'], true) => ['Audio '.strtoupper($ext), 'fa-file-audio'],
            in_array($ext, ['ttf', 'otf'], true) => ['Police '.strtoupper($ext), 'fa-font'],
            $ext === 'csv' => ['CSV', 'fa-file-csv'],
            $ext === 'txt' => ['Texte', 'fa-file-lines'],
            $ext === 'idml' => ['InDesign', 'fa-book-open'],
            default => [strtoupper($ext) ?: 'Fichier', 'fa-file'],
        };

        return ['label' => $label, 'icon' => $icon];
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', ' ').' Mo' : max(1, (int) round($bytes / 1024)).' Ko';
    }
}
