<?php

namespace App\Livewire\Entreprise;

use App\Livewire\Concerns\EntrepriseCourante;
use App\Livewire\Concerns\ImagesDuTexte;
use App\Livewire\Concerns\LogoEtDocuments;
use App\Livewire\Page;
use App\Models\RecoCompany;
use App\Support\TexteRiche;
use Illuminate\Support\Facades\DB;

/** Fiche de l'entreprise, remplie par son responsable : identité, offre, communication, pages et documents. */
class Fiche extends Page
{
    use EntrepriseCourante, ImagesDuTexte, LogoEtDocuments;

    private const CHAMPS = ['name', 'sector', 'city', 'address', 'website', 'hours', 'team_size', 'description', 'products', 'audience', 'tone', 'brand_colors', 'to_avoid', 'need', 'objectives', 'manager_name', 'manager_role', 'manager_phone'];

    public array $c = [];

    public array $pages = [];

    public function mount(): void
    {
        $this->charger();
    }

    private function charger(): void
    {
        $co = $this->company()->load('pages');
        $this->c = array_map(fn ($v) => (string) $v, $co->only(self::CHAMPS));
        $this->c = $co->textes() + $this->c;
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
        $data = $this->validate(RecoCompany::reglesFiche(), RecoCompany::MESSAGES, RecoCompany::LIBELLES);

        foreach (array_keys(RecoCompany::TEXTES) as $k) {
            $data['c'][$k] = $this->rangerImages(TexteRiche::nettoyer($data['c'][$k] ?? '', provisoires: true), TexteRiche::DOSSIER);
        }

        DB::transaction(function () use ($co, $data) {
            $co->fill(array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), array_intersect_key($data['c'], array_flip(self::CHAMPS))))->save();
            $co->enregistrerPages($this->pages);
        });
        $this->remplacerLogo($co);
        $this->charger();
        $this->dispatch('texte-enregistre');
        $this->toast('Fiche enregistrée. Votre étudiant voit ces informations.');
    }

    protected function autoriserTexte(): void
    {
        $this->company();
    }

    protected function entrepriseFichiers(): RecoCompany
    {
        return $this->company();
    }

    public function render()
    {
        $co = $this->company()->load('documents');

        return $this->page('livewire.entreprise.fiche', compact('co'), 'Mon entreprise', 'Espace entreprise <span class="sep">›</span> '.e($co->name));
    }
}
