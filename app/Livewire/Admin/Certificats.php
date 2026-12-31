<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Formation;
use App\Models\Student;
use App\Models\CertificateRequest;
use App\Services\RegistreService;
use App\Notifications\BilanEligibilite;
use App\Support\Whatsapp;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

class Certificats extends Page
{
    use WithFileUploads;

    /** Fenêtres « Écarter » et « Image » : « studentId-formationId ». */
    public ?string $ecarter = null;

    public string $motif = '';

    public ?string $bilan = null;

    public $imageBilan;

    #[Url(except: 'eligibles')]
    public string $onglet = 'eligibles';

    #[Url(except: '')]
    public string $formation = '';

    /** Filtre du suivi : eligible, encours, transmis, certifie ou tous. */
    #[Url(except: '')]
    public string $etat = '';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $annee = '';

    public ?string $delivrer = null;   // « studentId-formationId »

    public string $appreciation = 'Très bien';

    public array $delivrerChecks = [];

    public bool $confirmerManquants = false;

    public function ouvrir(int $studentId, int $formationId): void
    {
        $s = Student::with('formations')->findOrFail($studentId);
        abort_unless($s->formations->contains('id', $formationId), 422);
        $this->resetErrorBag();
        $this->delivrer = $studentId.'-'.$formationId;
        $this->appreciation = 'Très bien';
        $this->confirmerManquants = false;
        $this->delivrerChecks = $s->certificationChecks($s->formations->firstWhere('id', $formationId));
    }

    public function confirmer(): void
    {
        $this->validate([
            'delivrer' => ['required', 'regex:/^[1-9][0-9]*-[1-9][0-9]*$/'],
            'appreciation' => 'required|in:Excellent,Très bien,Bien,Acquis',
        ], ['delivrer.required' => 'Sélectionnez un dossier avec « Décision du jury » ou « Délivrer » avant de confirmer.',
            'delivrer.regex' => 'La sélection du dossier est invalide. Veuillez sélectionner à nouveau l’étudiant.']);
        [$sid, $fid] = array_map('intval', explode('-', (string) $this->delivrer));
        $s = Student::with('user', 'formations', 'certificates')->findOrFail($sid);
        $f = Formation::findOrFail($fid);
        abort_unless($s->formations->contains('id', $fid) && $s->eligibilite($f)['etat'] !== 'ecarte', 422);
        $manquants = collect($s->certificationChecks($f))->filter(fn ($ok) => ! $ok)->keys();
        if ($manquants->isNotEmpty() && ! $this->confirmerManquants) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'confirmerManquants' => 'Des conditions manquent ('.$manquants->implode(', ').') : cochez la confirmation pour transmettre quand même le dossier au jury.',
            ]);
        }
        $request = app(RegistreService::class)->transmettre($s, $f, $this->appreciation);
        AuditLog::record('Dossier transmis au registre', $s->matricule.' — '.$f->code.' — dossier '.$request->registry_document_id);
        $this->delivrer = null;
        $this->toast('Dossier transmis au registre. La délivrance et la publication restent soumises aux validations officielles.');
    }

    /** @return array{0: Student, 1: Formation} l'étudiant et la formation suivie, d'après « studentId-formationId » */
    private function dossier(?string $cle): array
    {
        abort_unless(preg_match('/^[1-9]\d*-[1-9]\d*$/', (string) $cle), 422);
        [$sid, $fid] = array_map('intval', explode('-', $cle));
        $s = Student::with('user', 'formations', 'certificates')->findOrFail($sid);
        $f = $s->formations->firstWhere('id', $fid);
        abort_unless((bool) $f, 422);

        return [$s, $f];
    }

    public function ouvrirEcart(string $cle): void
    {
        $this->dossier($cle);
        $this->resetErrorBag();
        $this->motif = '';
        $this->ecarter = $cle;
    }

    /** Retire l'étudiant du suivi pour cette formation. Rien n'est effacé : « Remettre dans le suivi » annule. */
    public function confirmerEcart(): void
    {
        $this->validate(['motif' => 'nullable|string|max:250']);
        [$s, $f] = $this->dossier($this->ecarter);
        $s->formations()->updateExistingPivot($f->id, ['certificat_ecarte_at' => now(), 'certificat_ecarte_motif' => trim($this->motif) ?: null]);
        \Illuminate\Support\Facades\Cache::forget('repere-elig:'.$s->id);
        AuditLog::record('Écarté du suivi du certificat', $s->matricule.' — '.$f->code.(trim($this->motif) ? ' — '.trim($this->motif) : ''));
        $this->ecarter = null;
        $this->toast($s->user->name.' ne figure plus dans le suivi du certificat.');
    }

    public function reintegrer(string $cle): void
    {
        [$s, $f] = $this->dossier($cle);
        $s->formations()->updateExistingPivot($f->id, ['certificat_ecarte_at' => null, 'certificat_ecarte_motif' => null]);
        \Illuminate\Support\Facades\Cache::forget('repere-elig:'.$s->id);
        AuditLog::record('Remis dans le suivi du certificat', $s->matricule.' — '.$f->code);
        $this->toast($s->user->name.' est de nouveau dans le suivi du certificat.');
    }

    /** Inscriptions des étudiants en cours de formation : celles sur lesquelles porte la validation d'assiduité. */
    private function inscriptionsEnCours(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Enrollment::whereIn('student_id', Student::where('status', 'actif')->select('id'))
            ->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation));
    }

    /** Valide ou annule la condition d'assiduité pour tous, par décision de l'administration. Les présences relevées ne changent pas. */
    public function validerAssiduite(bool $valider = true): void
    {
        $q = $this->inscriptionsEnCours()->whereNull('assiduite_validee_at', not: ! $valider);
        $ids = (clone $q)->pluck('student_id')->unique();
        $q->update(['assiduite_validee_at' => $valider ? now() : null]);
        $ids->each(fn ($id) => \Illuminate\Support\Facades\Cache::forget('repere-elig:'.$id));
        AuditLog::record($valider ? 'Assiduité validée par l’administration' : 'Validation de l’assiduité annulée', $ids->count().' étudiant(s)'.($this->formation ? ' — '.Formation::find($this->formation)?->code : ''));
        $this->toast($valider ? 'Assiduité validée pour '.$ids->count().' étudiant'.($ids->count() > 1 ? 's' : '').'.' : 'La condition d’assiduité dépend de nouveau des présences relevées.');
    }

    public function ouvrirBilan(string $cle): void
    {
        $this->dossier($cle);
        $this->resetErrorBag();
        $this->imageBilan = null;
        $this->bilan = $cle;
    }

    /** L'image est dessinée dans le navigateur, puis jointe à l'e-mail envoyé à l'étudiant. */
    public function envoyerBilan(): void
    {
        [$s, $f] = $this->dossier($this->bilan);
        $this->validate(['imageBilan' => 'required|file|mimetypes:image/png|max:6144'], ['imageBilan.*' => 'L’image n’a pas pu être jointe. Réessayez.']);
        if (AuditLog::where('subject', $s->matricule.' — '.$f->code)->where('action', 'Bilan d’éligibilité : e-mail')->where('created_at', '>', now()->subMinutes(10))->exists()) {
            $this->toast('Ce bilan est déjà parti par e-mail il y a moins de 10 minutes.', 'warn');

            return;
        }
        $e = $s->eligibilite($f);
        $details = array_filter(['Formation' => $f->name, 'Conditions remplies' => $e['total'] ? $e['ok'].' sur '.$e['total'] : '', 'Il vous reste' => implode(', ', $e['manque'])]);
        try {
            $s->user->notify(new BilanEligibilite('Votre éligibilité au certificat', $this->phrase($e), route('etudiant.certificat'),
                ['categorie' => 'VOTRE PARCOURS À L’EVC', 'details' => $details, 'actionLabel' => 'Voir mon éligibilité', 'conseil' => 'Votre bilan est aussi joint en image. Une question ? Écrivez-nous, nous vous guiderons.'],
                (string) file_get_contents($this->imageBilan->getRealPath())));
        } catch (\Throwable $x) {
            report($x);
            $this->toast('L’e-mail n’est pas parti. Réessayez dans un instant ou envoyez l’image par WhatsApp.', 'warn');

            return;
        }
        AuditLog::record('Bilan d’éligibilité : e-mail', $s->matricule.' — '.$f->code);
        $this->imageBilan = null;
        $this->toast('Bilan envoyé à '.$s->user->email.'.');
    }

    private function phrase(array $e): string
    {
        return match ($e['etat']) {
            'certifie' => 'Félicitations, votre certificat est enregistré.',
            'eligible' => 'Bravo, vous remplissez toutes les conditions du certificat. Votre dossier attend maintenant la décision du jury.',
            default => 'Voici où vous en êtes pour votre certificat : '.$e['ok'].' condition'.($e['ok'] > 1 ? 's' : '').' remplie'.($e['ok'] > 1 ? 's' : '').' sur '.$e['total'].'.',
        };
    }

    /** Message de relance sur les conditions d'éligibilité, pour WhatsApp. */
    private function texteRelance(Student $s, array $e): string
    {
        return 'Bonjour '.$s->firstName().",\n\nIci l’École Virtuelle des Créatifs. ".$this->phrase($e).($e['manque'] ? "\n\nIl vous reste :\n• ".implode("\n• ", $e['manque'])."\n\nPlus tôt ces conditions sont remplies, plus tôt votre dossier passe devant le jury. Si quelque chose vous bloque, répondez à ce message : nous vous aidons." : '')."\n\nVotre espace : ".route('etudiant.certificat');
    }

    /** Relance par e-mail sur ce qu'il reste à remplir pour cette formation. */
    public function relancerEligibilite(string $cle): void
    {
        [$s, $f] = $this->dossier($cle);
        $e = $s->eligibilite($f);
        abort_unless($e['etat'] === 'encours', 422);
        if (AuditLog::where('subject', $s->matricule)->where('action', Student::RAPPEL.'e-mail')->where('created_at', '>', now()->subMinutes(10))->exists()) {
            $this->toast('Un e-mail de relance est parti il y a moins de 10 minutes.', 'warn');

            return;
        }
        try {
            $s->user->notify(new \App\Notifications\Avis('Ce qu’il vous reste pour votre certificat', $this->phrase($e).' Plus tôt les conditions restantes sont remplies, plus tôt votre dossier passe devant le jury.', route('etudiant.certificat'), 'fa-award', 'warn', true,
                ['categorie' => 'VOTRE PARCOURS À L’EVC', 'details' => ['Formation' => $f->name, 'Il vous reste' => implode(', ', $e['manque'])], 'conseil' => 'Si quelque chose vous bloque, écrivez-nous : nous vous aidons.', 'actionLabel' => 'Voir mon éligibilité']));
        } catch (\Throwable $x) {
            report($x);
            $this->toast('L’e-mail n’est pas parti. Réessayez dans un instant ou relancez par WhatsApp.', 'warn');

            return;
        }
        AuditLog::record(Student::RAPPEL.'e-mail', $s->matricule);
        $this->toast('Relance envoyée à '.$s->user->email.'.');
    }

    /** Le message s'ouvre dans WhatsApp ; on garde la trace du clic. */
    public function noterRelance(string $cle): void
    {
        AuditLog::record(Student::RAPPEL.'WhatsApp', $this->dossier($cle)[0]->matricule);
    }

    /** Données de l'image et du message WhatsApp pour l'étudiant choisi. */
    private function donneesBilan(): ?array
    {
        if (! $this->bilan) {
            return null;
        }
        [$s, $f] = $this->dossier($this->bilan);
        $e = $s->eligibilite($f);
        $texte = $this->texteRelance($s, $e);

        return ['nom' => $s->user->name, 'matricule' => $s->matricule, 'email' => $s->user->email, 'photo' => $s->photoUrl(), 'formation' => $f->name, 'code' => $f->code, 'etat' => $e['etat'], 'libelle' => $e['libelle'], 'ok' => $e['ok'], 'total' => $e['total'],
            'remplies' => array_keys(array_filter($e['checks'])), 'manque' => $e['manque'], 'texte' => $texte, 'wa' => Whatsapp::lien($s->user->phone, $s->country, $texte),
            'date' => now()->translatedFormat('j F Y'), 'jour' => now()->format('Y-m-d'), 'logo' => asset('assets/site/img/logo-white.png')];
    }

    /**
     * Le registre fait foi. Chaque certificat est rapproché de l'étudiant MY EVC par son matricule, sinon par un nom complet identique et unique.
     * Les anciens certificats faits ici et absents du registre sont ajoutés à la fin.
     */
    private function delivres(array $documents, $locaux): \Illuminate\Support\Collection
    {
        $norme = fn (?string $n) => collect(explode('-', \Illuminate\Support\Str::slug((string) $n)))->sort()->implode('-');
        $etudiants = Student::with('user', 'formations', 'certificates')->get();
        $parMatricule = $etudiants->keyBy('matricule');
        $parNom = $etudiants->groupBy(fn ($s) => $norme($s->user->name))->filter(fn ($g) => $g->count() === 1)->map->first();
        $parCode = $locaux->keyBy('code');
        $lignes = collect($documents)->map(function ($d) use ($parMatricule, $parNom, $parCode, $norme) {
            $s = $parMatricule->get($d['matricule'] ?? '') ?? $parNom->get($norme($d['nom']));

            return $d + ['etudiant' => $s, 'local' => $parCode->get($d['reference']), 'annee' => substr((string) $d['delivre_le'], 0, 4), 'registre' => true];
        });
        $connus = $lignes->pluck('reference')->flip();

        return $lignes->concat($locaux->reject(fn ($c) => isset($connus[$c->code]))->map(fn ($c) => ['reference' => $c->code, 'nom' => $c->student->user->name, 'matricule' => $c->student->matricule, 'code' => $c->formation->code,
            'formation' => $c->formation->name, 'promotion' => null, 'delivre_le' => $c->issued_on->toDateString(), 'mention' => $c->appreciation, 'statut' => $c->registryRequest?->status ?? 'local', 'url' => null,
            'etudiant' => $c->student, 'local' => $c, 'annee' => $c->issued_on->format('Y'), 'registre' => false]))->values();
    }

    public function synchroniser(): void
    {
        app(RegistreService::class)->delivres(true);
        $counts = app(RegistreService::class)->synchroniserTout();
        $this->toast($counts['ok'].' dossier(s) synchronisé(s).'.($counts['echecs'] ? ' '.$counts['echecs'].' échec(s), vérifiez la connexion au registre.' : ''), $counts['echecs'] ? 'warn' : 'ok');
    }

    public function closeModal(): void
    {
        $this->delivrer = $this->ecarter = $this->bilan = null;
        $this->imageBilan = null;
    }

    public function render()
    {
        $requests = CertificateRequest::with('formation', 'certificate')->get()->keyBy(fn ($r) => $r->student_id.'-'.$r->formation_id);
        $eligibles = collect();
        if ($this->onglet === 'eligibles') {
            $students = Student::with(['user', 'formations', 'certificates', 'schedules', 'payments'])->whereIn('status', ['actif', 'certifie'])
                ->when($this->formation, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('formation_id', $this->formation)))->get();
            foreach ($students as $s) {
                foreach ($s->formations as $f) {
                    if ($this->formation && $f->id != $this->formation) {
                        continue;
                    }
                    $cert = $s->certificates->firstWhere('formation_id', $f->id);
                    $e = $s->eligibilite($f);
                    $request = $requests->get($s->id.'-'.$f->id);
                    if (! $cert && $request?->registry_document_id) {
                        $e = ['etat' => 'transmis', 'libelle' => $request->statusLabel(), 'ton' => 'info', 'icone' => 'fa-paper-plane'] + $e;
                    }
                    $eligibles->push(['s' => $s, 'f' => $f, 'cert' => $cert, 'e' => $e, 'request' => $request]);
                }
            }
        }
        $compteurs = $eligibles->countBy(fn ($r) => $r['e']['etat']);
        $ordre = ['eligible' => 0, 'encours' => 1, 'transmis' => 2, 'certifie' => 3, 'ecarte' => 4];
        $cherche = mb_strtolower(trim($this->q));
        $eligibles = $eligibles
            ->when($this->etat, fn ($x) => $x->where('e.etat', $this->etat), fn ($x) => $x->where('e.etat', '!=', 'ecarte'))
            ->when($cherche !== '', fn ($x) => $x->filter(fn ($r) => str_contains(mb_strtolower($r['s']->user->name.' '.$r['s']->matricule), $cherche)))
            ->sortBy(fn ($r) => [$ordre[$r['e']['etat']], count($r['e']['manque']), $r['s']->user->name])
            ->map(fn ($r) => $r + ['wa' => $r['e']['etat'] === 'encours' ? Whatsapp::lien($r['s']->user->phone, $r['s']->country, $this->texteRelance($r['s'], $r['e'])) : null])->values();
        $relances = AuditLog::whereIn('subject', $eligibles->map(fn ($r) => $r['s']->matricule)->unique())->where('action', 'like', Student::RAPPEL.'%')->latest('created_at')->latest('id')->get()->groupBy('subject');
        $issued = Certificate::with('student.user', 'formation', 'registryRequest')->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation))->latest('issued_on')->get();

        $registre = app(RegistreService::class);
        $lecture = $this->onglet === 'delivres' ? $registre->delivres() : null;
        $delivres = $lecture ? $this->delivres($lecture['documents'], $issued) : collect();
        $nDelivres = $lecture ? $delivres->count() : (count(\Illuminate\Support\Facades\Cache::get(RegistreService::DELIVRES)['documents'] ?? []) ?: $issued->count());
        $annees = $delivres->pluck('annee')->filter()->unique()->sortDesc()->values();
        $terme = mb_strtolower(trim($this->q));
        $delivres = $delivres->when($this->formation, fn ($c) => $c->where('code', Formation::find($this->formation)?->code))
            ->when($this->annee, fn ($c) => $c->where('annee', $this->annee))
            ->when($terme !== '', fn ($c) => $c->filter(fn ($d) => str_contains(mb_strtolower($d['nom'].' '.$d['matricule'].' '.$d['reference']), $terme)))->values();

        return $this->page('livewire.admin.certificats', ['relances' => $relances, 'assiduite' => $this->onglet === 'eligibles' ? ['reste' => $this->inscriptionsEnCours()->whereNull('assiduite_validee_at')->distinct()->count('student_id'), 'faits' => $this->inscriptionsEnCours()->whereNotNull('assiduite_validee_at')->distinct()->count('student_id')] : null, 'lecture' => $lecture, 'delivres' => $delivres, 'nDelivres' => $nDelivres, 'annees' => $annees, 'eligibles' => $eligibles, 'donnees' => $this->donneesBilan(), 'cibleEcart' => $this->ecarter ? $this->dossier($this->ecarter) : null, 'compteurs' => $compteurs, 'issued' => $issued, 'formations' => Formation::active()->get()], 'Certificats', 'Administration <span class="sep">›</span> Scolarité <span class="sep">›</span> Certificats');
    }
}
