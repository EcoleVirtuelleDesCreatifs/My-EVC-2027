<?php

namespace App\Livewire\Concerns;

use App\Models\ProjectFile;
use App\Support\ProjectBrief;
use Livewire\Attributes\Locked;

/** Images placées dans un texte mis en forme : réception, contrôle, puis rangement à l'enregistrement. */
trait ImagesDuTexte
{
    /** Réception d'une image à placer dans le texte ; les images acceptées rejoignent aussitôt `images`. */
    public array $nouvellesImages = [];

    public array $images = [];

    /** Images déjà rangées pendant cette session d'écriture : nom provisoire → adresse définitive. */
    #[Locked]
    public array $rangees = [];

    /** Refuse (403) toute personne qui ne peut pas écrire ce texte. */
    abstract protected function autoriserTexte(): void;

    protected function regleImage(): string
    {
        return 'file|max:'.(ProjectFile::IMAGE_MAX_MB * 1024).'|extensions:'.implode(',', ProjectFile::IMAGES).'|mimes:'.implode(',', ProjectFile::IMAGES);
    }

    public function updatedNouvellesImages(): void
    {
        $this->autoriserTexte();
        $this->resetErrorBag('images');
        foreach ($this->nouvellesImages as $file) {
            if (validator(['image' => $file], ['image' => $this->regleImage()])->fails()) {
                $this->addError('images', '« '.$file->getClientOriginalName().' » n’est pas une image valide (JPG, PNG, WebP ou GIF, '.ProjectFile::IMAGE_MAX_MB.' Mo max.) et ne sera pas enregistrée.');
            } else {
                $this->images[] = $file;
            }
        }
        $this->reset('nouvellesImages');
    }

    /** Range dans l'espace public les images ajoutées au texte et écrit leur adresse définitive. */
    protected function rangerImages(string $html, string $dossier): string
    {
        $envoyees = collect($this->images)->keyBy(fn ($file) => $file->getFilename());

        return ProjectBrief::mapImages($html, function (string $src) use ($envoyees, $dossier) {
            if (! str_starts_with($src, ProjectBrief::TEMP_IMAGE)) {
                return $src;
            }
            $nom = rawurldecode(substr($src, strlen(ProjectBrief::TEMP_IMAGE)));
            if (! isset($this->rangees[$nom]) && ($file = $envoyees->get($nom))) {
                $this->rangees[$nom] = '/storage/'.$file->store($dossier, 'public');
            }

            return $this->rangees[$nom] ?? null;
        });
    }
}
