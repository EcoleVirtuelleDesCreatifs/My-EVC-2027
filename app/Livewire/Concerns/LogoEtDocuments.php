<?php

namespace App\Livewire\Concerns;

use App\Models\RecoCompany;
use Illuminate\Support\Facades\Storage;
use Livewire\WithFileUploads;

/** Logo et documents d'une entreprise RECO 60, gérés par son responsable ou par l'administration. */
trait LogoEtDocuments
{
    use WithFileUploads;

    public $logo;

    public string $docTitre = '';

    public $doc;

    /** Entreprise dont on gère les fichiers (accès vérifié par le composant). */
    abstract protected function entrepriseFichiers(): RecoCompany;

    /** Enregistre le logo choisi et supprime l'ancien fichier. */
    protected function remplacerLogo(RecoCompany $co): void
    {
        if (! $this->logo) {
            return;
        }
        $ancien = $co->logo_path;
        $co->update(['logo_path' => $this->logo->store('reco-logos', 'public')]);
        if ($ancien) {
            Storage::disk('public')->delete($ancien);
        }
        $this->reset('logo');
    }

    public function retirerLogo(): void
    {
        $co = $this->entrepriseFichiers();
        if ($co->logo_path) {
            Storage::disk('public')->delete($co->logo_path);
            $co->update(['logo_path' => null]);
        }
        $this->reset('logo');
        $this->toast('Logo retiré.');
    }

    public function ajouterDocument(): void
    {
        $co = $this->entrepriseFichiers();
        $this->validate(['docTitre' => 'required|string|max:120', 'doc' => 'required|file|max:20480|mimes:pdf,jpg,jpeg,png,webp,doc,docx,ppt,pptx,xls,xlsx,zip,ai,psd,eps'], [], ['docTitre' => 'nom du document', 'doc' => 'fichier']);
        if ($co->documents()->count() >= 20) {
            $this->addError('doc', 'La limite de 20 documents est atteinte. Retirez-en un avant d\'en ajouter.');

            return;
        }
        $co->documents()->create(['title' => trim($this->docTitre), 'file_path' => $this->doc->store('reco-entreprises/'.$co->id, 'local'), 'file_name' => $this->doc->getClientOriginalName(), 'size' => $this->doc->getSize()]);
        $this->reset('docTitre', 'doc');
        $this->toast('Document ajouté.');
    }

    public function retirerDocument(int $id): void
    {
        $d = $this->entrepriseFichiers()->documents()->findOrFail($id);
        Storage::disk('local')->delete($d->file_path);
        $d->delete();
        $this->toast('Document retiré.');
    }
}
