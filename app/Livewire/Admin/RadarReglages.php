<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\JobOffer;
use App\Models\JobRadarSource;
use App\Services\Radar\Lecteur;
use App\Services\Radar\RadarJob as Radar;
use App\Services\Radar\Reglages;
use App\Services\Radar\SiteAjoute;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Réglages du Radar Job : métiers, sites, zones, contrats, mots exclus, note minimale et fréquence. */
class RadarReglages extends Component
{
    /* Métier en cours de modification : null = fermé, '' = nouveau */
    public ?string $metier = null;

    public array $m = [];

    /* Ajout d'un site */
    public bool $site = false;

    public array $s = ['nom' => '', 'url' => '', 'zone' => 'ci'];

    public ?array $essai = null;

    /* Règles générales */
    public array $g = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('admin.etudiants'), 403);
    }

    public function mount(): void
    {
        $r = Reglages::tout();
        $this->g = ['note_min' => $r['note_min'], 'minutes_ci' => $r['minutes_ci'], 'heures_monde' => $r['heures_monde'], 'alertes' => $r['alertes'], 'zones' => $r['zones'], 'contrats' => $r['contrats'], 'exclus' => implode("\n", $r['exclus'])];
    }

    public function closeModal(): void
    {
        $this->reset('metier', 'site', 'essai', 's');
        $this->resetErrorBag();
    }

    public function ouvrirMetier(string $cle = ''): void
    {
        $this->resetErrorBag();
        $x = $cle === '' ? null : (Reglages::metiers(true)[$cle] ?? abort(404));
        $this->metier = $cle;
        $this->m = ['nom' => $x['nom'] ?? '', 'mots' => implode("\n", $x['mots'] ?? []), 'competences' => implode("\n", $x['competences'] ?? []), 'formation' => $x && ! $x['base'] ? (string) $x['formation'] : ''];
    }

    public function enregistrerMetier(Radar $radar): void
    {
        $base = $this->metier !== '' && (Reglages::metiers(true)[$this->metier] ?? abort(404))['base'];
        $mots = $this->lignes($this->m['mots'] ?? '');
        $competences = $this->lignes($this->m['competences'] ?? '');
        $this->validate(['m.nom' => $base ? 'nullable' : 'required|string|min:3|max:60', 'm.mots' => ($base ? 'nullable' : 'required').'|string|max:3000', 'm.competences' => 'nullable|string|max:3000',
            'm.formation' => ['nullable', Rule::exists('formations', 'code')]], ['m.mots.required' => 'Écrivez au moins un intitulé de poste.'], ['m.nom' => 'nom']);
        if (collect($mots)->contains(fn ($x) => mb_strlen($x) < 3)) {
            $this->addError('m.mots', 'Chaque intitulé doit compter au moins 3 lettres, sinon le radar retiendrait trop d’annonces.');

            return;
        }
        $tous = Reglages::get('metiers');
        $cle = $this->metier ?: 'M'.Str::lower(Str::random(6));
        $avant = $tous[$cle] ?? [];
        $tous[$cle] = ['actif' => $avant['actif'] ?? true, 'mots' => $mots, 'competences' => $competences] + ($base ? [] : ['nom' => trim($this->m['nom']), 'formation' => $this->m['formation'] ?: null]);
        $this->appliquer(['metiers' => $tous], $radar, 'métier '.($this->m['nom'] ?? $cle), true);
        $this->closeModal();
    }

    public function basculerMetier(string $cle, Radar $radar): void
    {
        $x = Reglages::metiers(true)[$cle] ?? abort(404);
        if ($x['actif'] && count(Reglages::metiers()) === 1) {
            $this->dispatch('toast', message: 'Gardez au moins un métier actif, sinon le radar ne trouvera rien.', kind: 'warn');

            return;
        }
        $tous = Reglages::get('metiers');
        $tous[$cle] = ['actif' => ! $x['actif']] + ($tous[$cle] ?? []);
        $this->appliquer(['metiers' => $tous], $radar, $x['nom'].($x['actif'] ? ' désactivé' : ' activé'), ! $x['actif']);
    }

    public function supprimerMetier(string $cle, Radar $radar): void
    {
        $tous = Reglages::get('metiers');
        abort_if(! isset($tous[$cle]) || (Reglages::metiers(true)[$cle]['base'] ?? true), 422);
        $nom = $tous[$cle]['nom'];
        unset($tous[$cle]);
        $this->appliquer(['metiers' => $tous], $radar, $nom.' supprimé');
    }

    /** Lit le site comme le fera le radar, sans rien enregistrer. */
    public function essayerSite(SiteAjoute $lecteur): void
    {
        $this->s['url'] = trim($this->s['url'] ?? '');
        if ($this->s['url'] !== '' && ! preg_match('#^https?://#i', $this->s['url'])) {
            $this->s['url'] = 'https://'.$this->s['url'];
        }
        $this->s['url'] = preg_replace('#^http://#i', 'https://', $this->s['url']);
        $this->essai = null;
        $this->verifierSite();
        $e = $lecteur->examiner($this->s['url'], $this->s['zone']);
        if ($e['type'] === 'refus') {
            $this->addError('s.url', $e['message']);

            return;
        }
        $this->essai = $e;
    }

    public function updatedS(): void
    {
        $this->essai = null;   // l'essai ne vaut que pour l'adresse essayée
    }

    public function ajouterSite(bool $lien = false): void
    {
        $lecteur = app(SiteAjoute::class);
        $this->verifierSite();
        $sites = Reglages::get('sites');
        if (count($sites) >= 100) {
            $this->addError('s.url', 'Vous avez atteint 100 sites ajoutés. Retirez-en un avant de continuer.');

            return;
        }
        $e = $lecteur->examiner($this->s['url'], $this->s['zone']);   // l'essai affiché n'est pas repris du navigateur
        if ($e['type'] === 'refus') {
            $this->addError('s.url', $e['message']);

            return;
        }
        $type = $lien ? 'lien' : $e['type'];
        $url = $type === 'lien' ? $this->s['url'] : $e['url'];
        $deja = collect(Reglages::sources())->pluck(2)->concat(collect($sites)->pluck('url'))->contains(fn ($u) => rtrim((string) $u, '/') === rtrim($url, '/'));
        if ($deja) {
            $this->addError('s.url', 'Ce site est déjà dans le radar.');

            return;
        }
        $sites['site_'.Str::lower(Str::random(8))] = ['nom' => trim($this->s['nom']), 'zone' => $this->s['zone'], 'url' => $url, 'type' => $type];
        Reglages::enregistrer(['sites' => $sites]);
        AuditLog::record('Radar Job : site ajouté', trim($this->s['nom']).' — '.$url);
        $this->dispatch('toast', message: $type === 'lien' ? 'Site ajouté à la liste « à ouvrir en un clic ».' : 'Site ajouté. Le radar le lira dans les prochaines minutes.');
        $this->closeModal();
    }

    public function retirerSite(string $cle): void
    {
        $sites = Reglages::get('sites');
        abort_unless(isset($sites[$cle]), 404);
        AuditLog::record('Radar Job : site retiré', $sites[$cle]['nom'].' — '.$sites[$cle]['url']);
        unset($sites[$cle]);
        Reglages::enregistrer(['sites' => $sites]);
        JobRadarSource::whereKey($cle)->delete();
        $this->dispatch('toast', message: 'Site retiré. Les annonces déjà trouvées restent dans le radar.');
    }

    public function basculerSite(string $cle): void
    {
        abort_unless(isset(Reglages::sources()[$cle]), 404);
        $x = JobRadarSource::firstOrNew(['cle' => $cle]);
        $x->fill(['active' => ! $x->active, 'pause_jusqua' => null])->save();
    }

    public function enregistrerRegles(Radar $radar): void
    {
        $this->validate(['g.note_min' => 'required|integer|min:20|max:95', 'g.minutes_ci' => 'required|integer|in:15,30,60,120,360', 'g.heures_monde' => 'required|integer|in:1,2,4,6,12,24', 'g.alertes' => 'boolean',
            'g.zones' => 'required|array|min:1', 'g.zones.*' => Rule::in(array_keys(Lecteur::ZONES)), 'g.contrats' => 'array', 'g.contrats.*' => Rule::in(JobOffer::CONTRATS), 'g.exclus' => 'nullable|string|max:3000'],
            ['g.zones.required' => 'Choisissez au moins une zone.', 'g.zones.min' => 'Choisissez au moins une zone.'], ['g.note_min' => 'note minimale']);
        $this->appliquer(['note_min' => (int) $this->g['note_min'], 'minutes_ci' => (int) $this->g['minutes_ci'], 'heures_monde' => (int) $this->g['heures_monde'], 'alertes' => (bool) $this->g['alertes'],
            'zones' => array_values($this->g['zones']), 'contrats' => array_values($this->g['contrats']), 'exclus' => $this->lignes($this->g['exclus'])], $radar, 'règles générales', true);
    }

    /** Enregistre, reclasse les annonces non triées et, si besoin, fait relire tous les sites. */
    private function appliquer(array $valeurs, Radar $radar, string $trace, bool $relire = false): void
    {
        Reglages::enregistrer($valeurs);
        $radar->renoter();
        if ($relire) {
            JobRadarSource::whereNull('pause_jusqua')->update(['passage_at' => null]);
        }
        AuditLog::record('Radar Job : réglages', $trace);
        $this->dispatch('toast', message: 'Réglages enregistrés.'.($relire ? ' Le radar relit les sites dans les prochaines minutes.' : ''));
    }

    private function verifierSite(): void
    {
        $this->validate(['s.nom' => 'required|string|min:2|max:60', 's.url' => 'required|url:https|max:500', 's.zone' => ['required', Rule::in(array_keys(Lecteur::ZONES))]],
            ['s.nom.required' => 'Donnez un nom au site.', 's.url.required' => 'Collez l’adresse de la page des offres.', 's.url.url' => 'Cette adresse n’est pas valable.'], ['s.nom' => 'nom']);
    }

    /** @return array<int, string> une entrée par ligne ou par virgule, sans doublon */
    private function lignes(?string $t): array
    {
        return collect(preg_split('/[\n,;]+/', (string) $t))->map(fn ($l) => mb_substr(trim(preg_replace('/\s+/', ' ', $l)), 0, 60))->filter()->unique(fn ($l) => Str::ascii(mb_strtolower($l)))->take(80)->values()->all();
    }

    public function render()
    {
        return view('livewire.admin.radar-reglages', ['metiers' => Reglages::metiers(true), 'sites' => Reglages::get('sites'), 'sources' => Reglages::sources(), 'etats' => JobRadarSource::all()->keyBy('cle'),
            'zones' => Lecteur::ZONES, 'contrats' => JobOffer::CONTRATS, 'formations' => Formation::active()->orderBy('position')->pluck('name', 'code'),
            'exemples' => ['DG' => 'infographiste, graphiste, graphic designer, directeur artistique, maquettiste, illustrateur', 'CM' => 'community manager, social media manager, réseaux sociaux, communication digitale, créateur de contenu', 'GIA' => 'assistante de direction, secrétaire, assistante administrative, executive assistant, office manager']]);
    }
}
