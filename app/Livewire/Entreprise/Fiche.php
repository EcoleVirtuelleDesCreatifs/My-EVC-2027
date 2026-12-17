<?php

namespace App\Livewire\Entreprise;

use App\Livewire\Concerns\EntrepriseCourante;
use App\Livewire\Page;
use App\Models\RecoCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\WithFileUploads;

/** Fiche de l'entreprise, remplie par son responsable : identité, offre, communication, pages et documents. */
class Fiche extends Page
{
    use EntrepriseCourante, WithFileUploads;

    private const CHAMPS = ['name', 'sector', 'city', 'address', 'website', 'hours', 'team_size', 'description', 'products', 'audience', 'tone', 'brand_colors', 'to_avoid', 'need', 'objectives', 'manager_name', 'manager_role', 'manager_phone'];

    public const EFFECTIFS = ['1 personne', '2 à 5', '6 à 20', '21 à 50', 'Plus de 50'];

    public array $c = [];

    public array $pages = [];

    public $logo;

    public string $docTitre = '';

    public $doc;

    public function mount(): void
    {
        $this->charger();
    }

    private function charger(): void
    {
        $co = $this->company()->load('pages');
        $this->c = array_map(fn ($v) => (string) $v, $co->only(self::CHAMPS));
        $this->pages = $co->pages->map(fn ($p) => ['id' => $p->id, 'platform' => $p->platform, 'name' => $p->name, 'url' => (string) $p->url, 'followers_start' => $p->followers_start])->all();
    }

    public function ajouterPage(): void
    {
        $this->pages[] = ['id' => null, 'platform' => 'Facebook', 'name' => '', 'url' => '', 'followers_start' => null];
    }

    public function retirerPage(int $i): void
    {
        unset($this->pages[$i]);
        $this->pages = array_values($this->pages);
    }

    public function enregistrer(): void
    {
        $co = $this->company();
        $this->pages = RecoCompany::nettoyerPages($this->pages);
        $long = 'nullable|string|max:3000';
        $data = $this->validate([
            'c.name' => 'required|string|max:150', 'c.sector' => 'nullable|string|max:120', 'c.city' => 'nullable|string|max:120', 'c.address' => 'nullable|string|max:200',
            'c.website' => 'nullable|url:http,https|max:250', 'c.hours' => 'nullable|string|max:200', 'c.team_size' => 'nullable|in:'.implode(',', self::EFFECTIFS),
            'c.description' => $long, 'c.products' => $long, 'c.audience' => $long, 'c.tone' => $long, 'c.to_avoid' => $long, 'c.need' => $long, 'c.objectives' => $long,
            'c.brand_colors' => 'nullable|string|max:200', 'c.manager_name' => 'required|string|max:120', 'c.manager_role' => 'nullable|string|max:120',
            'c.manager_phone' => ['required', 'string', 'max:40', 'regex:'.RecoCompany::TELEPHONE], 'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ] + RecoCompany::REGLES_PAGES, RecoCompany::MESSAGES + ['c.website.url' => 'L\'adresse doit commencer par https://'],
            RecoCompany::LIBELLES + ['c.website' => 'site web', 'logo' => 'logo']);

        $ancien = $co->logo_path;
        DB::transaction(function () use ($co, $data) {
            $co->fill(array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), array_intersect_key($data['c'], array_flip(self::CHAMPS))));
            if ($this->logo) {
                $co->logo_path = $this->logo->store('reco-logos', 'public');
            }
            $co->save();
            $co->enregistrerPages($this->pages);
        });
        if ($this->logo && $ancien) {
            Storage::disk('public')->delete($ancien);
        }
        $this->reset('logo');
        $this->charger();
        $this->toast('Fiche enregistrée. Votre étudiant voit ces informations.');
    }

    public function ajouterDocument(): void
    {
        $co = $this->company();
        $this->validate(['docTitre' => 'required|string|max:120', 'doc' => 'required|file|max:20480|mimes:pdf,jpg,jpeg,png,webp,doc,docx,ppt,pptx,xls,xlsx,zip,ai,psd,eps'], [], ['docTitre' => 'nom du document', 'doc' => 'fichier']);
        if ($co->documents()->count() >= 20) {
            $this->addError('doc', 'Vous avez atteint 20 documents. Retirez-en un avant d\'en ajouter.');

            return;
        }
        $co->documents()->create(['title' => trim($this->docTitre), 'file_path' => $this->doc->store('reco-entreprises/'.$co->id, 'local'), 'file_name' => $this->doc->getClientOriginalName(), 'size' => $this->doc->getSize()]);
        $this->reset('docTitre', 'doc');
        $this->toast('Document ajouté.');
    }

    public function retirerDocument(int $id): void
    {
        $d = $this->company()->documents()->findOrFail($id);
        Storage::disk('local')->delete($d->file_path);
        $d->delete();
        $this->toast('Document retiré.');
    }

    public function render()
    {
        $co = $this->company()->load('documents');

        return $this->page('livewire.entreprise.fiche', compact('co'), 'Mon entreprise', 'Espace entreprise <span class="sep">›</span> '.e($co->name));
    }
}
