<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Convention as Modele;
use App\Models\Formation;
use App\Services\ConventionService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/**
 * E-convention de l'étudiant : demander la convention, remplir le formulaire (inscrit au fur et à mesure dans le PDF officiel), télécharger, faire signer,
 * déposer, suivre la validation, puis déposer le rapport de stage.
 */
class Convention extends Page
{
    use WithFileUploads;

    #[Url(as: 'formation', except: null)]
    public ?int $formationId = null;

    public array $infos = [];

    public $fichier = null;

    public bool $approuve = false;

    public $rapport = null;

    public $notation = null;

    public $attestation = null;

    public string $message = '';

    public ?string $enregistre = null;   // heure du dernier enregistrement automatique

    public string $panneau = '';         // remplir | deposer | rapport ; vide : seulement les actions

    public function mount(): void
    {
        $f = $this->formationsConcernees();
        if (! $f->contains('id', $this->formationId)) {
            $this->formationId = $f->first()?->id;
        }
        $this->remplir();
    }

    public function updatedFormationId(): void
    {
        $this->formation();
        $this->reset('fichier', 'approuve', 'rapport', 'notation', 'attestation', 'message', 'enregistre', 'panneau');
        $this->resetErrorBag();
        $this->remplir();
    }

    /** Demande de convention : l'administration reçoit une notification. */
    public function demander(ConventionService $svc): void
    {
        $svc->demander($this->student(), $this->formation());
        $this->toast('Demande envoyée. L’EVC est prévenue, vous pouvez remplir votre convention.');
    }

    public function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = in_array($panneau, ['remplir', 'deposer', 'rapport'], true) && $panneau !== $this->panneau ? $panneau : '';
    }

    public function envoyer(ConventionService $svc): void
    {
        abort_unless($c = $this->convention(), 422);
        $svc->envoyer($c);
        $this->toast(($c->validated_at ? 'Fiche de notation envoyée à ' : 'Convention et fiche de notation envoyées à ').$c->infos['ent_mail'].'. La réponse arrivera dans votre boîte e-mail.');
    }

    /** Chaque champ quitté est enregistré : le PDF reprend toujours la dernière saisie. */
    public function updatedInfos(mixed $value, ?string $key, ConventionService $svc): void
    {
        // Un mois après le début, sauf si le dernier jour est déjà choisi
        if ($key === 'du' && ($this->infos['au'] ?? '') === '' && preg_match('/^20\d{2}-\d{2}-\d{2}$/', (string) $value)) {
            $this->infos['au'] = Carbon::parse($value)->addMonthNoOverflow()->subDay()->toDateString();
        }
        if ($key) {
            $this->resetErrorBag('infos.'.$key);
        }
        $this->validate(collect(Modele::CHAMPS)->mapWithKeys(fn ($c, $k) => ['infos.'.$k => 'nullable|string|max:'.$c[1]])->all(), ['max' => 'Texte trop long : :max caractères au maximum.']);
        $svc->enregistrer($this->student(), $this->formation(), $this->infos);
        $this->enregistre = now()->format('H\hi');
    }

    /** Valide le remplissage : la première fois, l'administration reçoit une notification. */
    public function enregistrer(ConventionService $svc): void
    {
        $premiere = $this->convention()?->filled_at === null;
        $this->finaliser($svc);
        $this->panneau = '';
        $this->toast($premiere ? 'Convention enregistrée. L’EVC est prévenue.' : 'Convention enregistrée.');
    }

    /** Vérifie que tout est rempli, puis lance le téléchargement du PDF. */
    public function telecharger(ConventionService $svc): void
    {
        $c = $this->finaliser($svc);
        $this->panneau = '';
        $this->redirect(route('pdf.convention.remplie', $c));
    }

    public function deposer(ConventionService $svc): void
    {
        $this->validate(['fichier' => 'required|file|max:20480|mimes:pdf,jpg,jpeg,png', 'approuve' => 'accepted'],
            ['fichier.required' => 'Joignez la convention signée.', 'fichier.mimes' => 'Formats acceptés : PDF, JPG ou PNG.', 'fichier.max' => 'Le fichier ne doit pas dépasser 20 Mo.',
                'approuve.accepted' => 'Confirmez que vous avez lu et approuvé la convention.']);
        $c = $this->convention();
        abort_unless($c && $c->filled_at, 422);
        if ($c->status !== 'deposee') {   // après une correction, les réponses doivent rester complètes
            $c = $this->finaliser($svc);
        }
        $svc->deposer($c, $this->fichier);
        $this->reset('fichier', 'approuve', 'panneau');
        $this->toast('Convention déposée. L’EVC est prévenue et va la vérifier.');
    }

    public function deposerRapport(ConventionService $svc): void
    {
        $c = $this->convention();
        abort_unless($c, 422);
        $this->validate(['rapport' => 'required|file|max:20480|mimes:pdf,doc,docx,odt', 'notation' => 'nullable|file|max:20480|mimes:pdf,jpg,jpeg,png', 'attestation' => 'nullable|file|max:20480|mimes:pdf,jpg,jpeg,png', 'message' => 'nullable|string|max:2000'],
            ['rapport.required' => 'Joignez votre rapport de stage.', 'rapport.mimes' => 'Formats acceptés : PDF, Word ou OpenDocument.', 'notation.mimes' => 'Formats acceptés : PDF, JPG ou PNG.', 'notation.max' => 'La fiche ne doit pas dépasser 20 Mo.', 'attestation.mimes' => 'Formats acceptés : PDF, JPG ou PNG.',
                'rapport.max' => 'Le rapport ne doit pas dépasser 20 Mo.', 'attestation.max' => 'L’attestation ne doit pas dépasser 20 Mo.']);
        $svc->deposerRapport($c, $this->rapport, $this->notation, $this->attestation, trim($this->message) ?: null);
        $this->reset('rapport', 'notation', 'attestation', 'message', 'panneau');
        $this->toast('Rapport et fiche de notation déposés. L’EVC est prévenue.');
    }

    public function render()
    {
        $s = $this->student();
        $formations = $this->formationsConcernees();
        $f = $formations->firstWhere('id', $this->formationId);
        $c = $this->convention()?->load('files', 'events.user');
        $requis = array_keys(array_filter(Modele::CHAMPS, fn ($x) => $x[2]));
        $remplis = count(array_filter($requis, fn ($k) => trim((string) ($this->infos[$k] ?? '')) !== ''));

        return $this->page('livewire.etudiant.convention', compact('s', 'formations', 'f', 'c') + ['remplis' => $remplis, 'total' => count($requis)],
            'E-convention de stage', 'Espace étudiant <span class="sep">›</span> E-convention');
    }

    private function finaliser(ConventionService $svc): Modele
    {
        $presentiel = in_array($this->infos['mode'] ?? '', ['presentiel', 'mixte'], true);
        $rules = collect(Modele::CHAMPS)->mapWithKeys(fn ($c, $k) => ['infos.'.$k => [$c[2] ? 'required' : 'nullable', 'string', 'max:'.$c[1]]])->all();
        $rules['infos.st_mail'][] = $rules['infos.ent_mail'][] = 'email';
        $rules['infos.mode'][] = 'in:'.implode(',', array_keys(Modele::MODES));
        $rules['infos.lieu'][0] = $rules['infos.transport'][0] = $presentiel ? 'required' : 'nullable';
        $rules['infos.transport'][] = $rules['infos.indemnite'][] = 'regex:/^\d+$/';
        $rules['infos.du'][] = $rules['infos.au'][] = 'date_format:Y-m-d';
        $rules['infos.au'][] = function ($a, $v, $fail) {
            $du = \DateTime::createFromFormat('!Y-m-d', (string) ($this->infos['du'] ?? ''));
            $au = \DateTime::createFromFormat('!Y-m-d', (string) $v);
            if ($du && $au && (int) $du->diff($au)->format('%r%a') + 1 < Modele::MIN_DAYS) {
                $fail('Le stage dure un mois : choisissez un dernier jour plus éloigné.');
            }
        };
        try {
            $this->validate($rules, ['required' => 'À remplir.', 'email' => 'Adresse e-mail invalide.', 'max' => 'Texte trop long : :max caractères au maximum.', 'regex' => 'Un nombre, sans espace ni point.',
                'in' => 'Choisissez une option.', 'date_format' => 'Date invalide.']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->panneau = 'remplir';
            $n = count($e->errors());
            $this->toast('Brouillon enregistré. '.$n.' champ'.($n > 1 ? 's sont' : ' est').' à compléter ou à corriger.', 'warn');
            throw $e;
        }

        return $svc->finaliser($svc->enregistrer($this->student(), $this->formation(), $this->infos));
    }

    private function formationsConcernees()
    {
        $s = $this->student();

        return $s->formations->filter(fn ($f) => $s->stageRequis($f))->values();
    }

    private function formation(): Formation
    {
        return $this->formationsConcernees()->firstWhere('id', $this->formationId) ?? abort(403);
    }

    private function convention(): ?Modele
    {
        return $this->student()->conventions()->firstWhere('formation_id', $this->formationId);
    }

    private function remplir(): void
    {
        $s = $this->student();
        $infos = $this->convention()?->infos;
        $defaut = $infos ? [] : ['st_naissance' => $s->birth_date ? $s->birth_date->format('d/m/Y').' à ' : '', 'st_tel' => (string) $s->user->phone, 'st_mail' => $s->user->email];
        $this->infos = collect(Modele::CHAMPS)->map(fn ($c, $k) => (string) ($infos[$k] ?? $defaut[$k] ?? ''))->all();
    }
}
