<?php

namespace App\Livewire\Gestion;

use App\Livewire\Concerns\PorteeFormations;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\ExcellenceDossier;
use App\Models\Formation;
use App\Models\JuryMembre;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\StudioEvaluation;
use App\Models\StudioGroupe;
use App\Models\StudioIntensif;
use App\Models\StudioMembre;
use App\Services\ExcellenceService;
use App\Services\JuryService;
use App\Support\Excellence as Regles;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** EVC Excellence : suivi des dossiers, groupes du Studio Creative, passages du Studio Intensif. */
class Excellence extends Page
{
    use PorteeFormations;

    #[Url(except: 'studio')]
    public string $vue = 'studio';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: '')]
    public string $promotion = '';

    /** Fenêtre ouverte : groupe, repartir, jure, controle, jury, programmer, date, noter, dossier. */
    public ?string $fenetre = null;

    public ?int $cible = null;

    public array $f = [];

    public array $notes = [];

    public array $perso = [];

    public array $controles = [];

    public function mount(): void
    {
        abort_unless($this->estFormateur() || auth()->user()->can('admin.projets'), 403);
        $formations = $this->listeFormations();
        $this->formation = (string) ($formations->firstWhere('id', (int) $this->formation)?->id ?? $formations->first()?->id);
        $this->promotion = (string) (Promotion::find((int) $this->promotion)?->id ?? Promotion::current()?->id ?? Promotion::latest('starts_on')->value('id'));
    }

    public function voir(string $vue): void
    {
        $this->vue = in_array($vue, ['studio', 'jury', 'intensif', 'suivi'], true) && ($vue !== 'jury' || ! $this->estFormateur()) ? $vue : 'studio';
    }

    private function contexte(): array
    {
        $this->verifierFormation((int) $this->formation);

        return [Formation::findOrFail((int) $this->formation), Promotion::findOrFail((int) $this->promotion)];
    }

    private function groupe(?int $id): StudioGroupe
    {
        $g = StudioGroupe::with('membres.student.user', 'formation')->findOrFail($id);
        $this->verifierFormation($g->formation_id);

        return $g;
    }

    private function passage(?int $id): StudioIntensif
    {
        $p = StudioIntensif::with('student.user', 'formation')->findOrFail($id);
        $this->verifierFormation($p->formation_id);

        return $p;
    }

    public function closeModal(): void
    {
        $this->reset('fenetre', 'cible', 'f', 'notes', 'perso', 'controles');
        $this->resetErrorBag();
    }

    private function ouvrir(string $fenetre, ?int $cible = null, array $f = []): void
    {
        $this->closeModal();
        [$this->fenetre, $this->cible, $this->f] = [$fenetre, $cible, $f];
    }

    /* ---------- Studio Creative ---------- */

    public function ouvrirGroupe(?int $id = null): void
    {
        $g = $id ? $this->groupe($id) : null;
        $this->ouvrir('groupe', $id, ['nom' => (string) $g?->nom, 'projet' => (string) $g?->projet, 'brief' => (string) $g?->brief, 'due_on' => (string) $g?->due_on?->toDateString()]);
    }

    public function ouvrirRepartition(): void
    {
        $this->ouvrir('repartir', null, ['taille' => 4, 'projet' => '', 'brief' => '', 'due_on' => '']);
    }

    private function reglesProjet(): array
    {
        return ['f.projet' => 'nullable|string|max:160', 'f.brief' => 'nullable|string|max:8000', 'f.due_on' => 'nullable|date'];
    }

    public function enregistrerGroupe(ExcellenceService $svc): void
    {
        $this->validate($this->reglesProjet() + ['f.nom' => 'nullable|string|max:80'], [], ['f.nom' => 'nom', 'f.projet' => 'projet', 'f.due_on' => 'date de dépôt']);
        if ($this->cible) {
            $g = $this->groupe($this->cible);
            $g->update(['nom' => trim($this->f['nom']) ?: $g->nom, 'projet' => $this->f['projet'] ?: null, 'brief' => $this->f['brief'] ?: null, 'due_on' => $this->f['due_on'] ?: null]);
        } else {
            $svc->creerGroupe(...[...$this->contexte(), trim($this->f['nom']), $this->f['projet'], $this->f['brief'], $this->f['due_on']]);
        }
        $this->closeModal();
        $this->toast('Groupe enregistré.');
    }

    public function repartir(ExcellenceService $svc): void
    {
        $this->validate($this->reglesProjet() + ['f.taille' => 'required|integer|min:2|max:12'], [], ['f.taille' => 'taille des groupes', 'f.projet' => 'projet', 'f.due_on' => 'date de dépôt']);
        $groupes = $svc->repartir(...[...$this->contexte(), (int) $this->f['taille'], $this->f['projet'], $this->f['brief'], $this->f['due_on']]);
        $this->closeModal();
        $this->toast($groupes->count().' groupe(s) créé(s). Les étudiants sont prévenus.');
    }

    /** Menu « Placer dans… » : 0 = retirer du groupe. */
    public function placer(int $studentId, $groupeId, ExcellenceService $svc): void
    {
        $this->resetErrorBag();
        $s = Student::with('user')->findOrFail($studentId);
        if ((int) $groupeId > 0) {
            $svc->placer($this->groupe((int) $groupeId), $s);
            $this->toast($s->user->name.' est dans le groupe.');
        }
    }

    public function retirer(int $membreId, ExcellenceService $svc): void
    {
        $this->resetErrorBag();
        $m = StudioMembre::with('groupe', 'student.user')->findOrFail($membreId);
        $this->verifierFormation($m->groupe->formation_id);
        $svc->retirer($m);
        $this->toast($m->student->user->name.' est retiré du groupe.', 'info');
    }

    public function supprimerGroupe(int $id): void
    {
        $g = $this->groupe($id);
        if ($g->membres->isNotEmpty() || $g->status !== 'ouvert') {
            $this->toast('Retirez d’abord les étudiants : un groupe utilisé ne se supprime pas.', 'warn');

            return;
        }
        $g->delete();
        AuditLog::record('Studio Creative : groupe supprimé', $g->nom);
        $this->toast('Groupe supprimé.', 'info');
    }

    public function ouvrirControle(int $id): void
    {
        $g = $this->groupe($id);
        $this->ouvrir('controle', $g->id, ['retour' => '', 'jures' => JuryMembre::pour($g->formation_id)->pluck('id')->map(fn ($i) => (string) $i)->all()]);
    }

    public function controler(bool $conforme, ExcellenceService $svc, JuryService $jury): void
    {
        $this->validate(['f.retour' => $conforme ? 'nullable|string|max:2000' : 'required|string|max:2000'], ['f.retour.required' => 'Dites au groupe ce qu’il doit corriger.']);
        $g = $this->groupe($this->cible);
        $jures = JuryMembre::pour($g->formation_id)->whereIn('id', array_map('intval', (array) ($this->f['jures'] ?? [])))->get();
        $svc->controler($g, $conforme, $this->f['retour'] ?: null);
        [$ok, $ko] = $conforme && $jures->isNotEmpty() ? $jury->envoyer($g, $jures) : [0, 0];
        $this->closeModal();
        $this->toast(match (true) { ! $conforme => 'Le groupe est prévenu des corrections à faire.', $ko > 0 => $ok.' e-mail(s) envoyé(s), '.$ko.' échec(s) : vérifiez les adresses puis renvoyez.', $ok > 0 => 'Projet envoyé à '.$ok.' membre(s) du jury : 72 heures pour l’évaluer.', default => 'Projet au jury : 72 heures pour l’évaluer ici.' }, $ko ? 'warn' : 'ok');
    }

    /** Confie un projet déjà au jury à un membre supplémentaire. */
    public function ajouterJure(int $groupeId, $jureId, JuryService $jury): void
    {
        $g = $this->groupe($groupeId);
        if ($j = JuryMembre::pour($g->formation_id)->find((int) $jureId)) {
            [$ok] = $jury->envoyer($g, collect([$j]));
            $this->toast($ok ? 'E-mail envoyé à '.$j->nom.'.' : 'L’e-mail n’est pas parti. Vérifiez l’adresse.', $ok ? 'ok' : 'warn');
        }
    }

    public function relancerJure(int $evaluationId, JuryService $jury): void
    {
        $e = StudioEvaluation::with('groupe', 'membre')->findOrFail($evaluationId);
        $this->verifierFormation($e->groupe->formation_id);
        abort_unless($e->ouverte(), 422);
        $ok = $jury->ecrire($e, (bool) $e->envoye_at);
        $this->toast($ok ? 'E-mail envoyé à '.$e->membre->nom.'.' : 'L’e-mail n’est pas parti. Vérifiez l’adresse.', $ok ? 'ok' : 'warn');
    }

    public function ouvrirJure(?int $id = null): void
    {
        abort_if($this->estFormateur(), 403);
        $j = $id ? JuryMembre::findOrFail($id) : null;
        $this->ouvrir('jure', $id, ['nom' => (string) $j?->nom, 'email' => (string) $j?->email, 'fonction' => (string) $j?->fonction, 'formation_id' => (string) $j?->formation_id, 'actif' => $j->actif ?? true]);
    }

    public function enregistrerJure(): void
    {
        abort_if($this->estFormateur(), 403);
        $this->f['email'] = strtolower(trim((string) ($this->f['email'] ?? '')));
        $d = $this->validate(['f.nom' => 'required|string|max:120', 'f.email' => ['required', 'email', 'max:150', \Illuminate\Validation\Rule::unique('jury_membres', 'email')->ignore($this->cible)], 'f.fonction' => 'nullable|string|max:160', 'f.formation_id' => 'nullable|exists:formations,id', 'f.actif' => 'boolean'],
            ['f.email.unique' => 'Cette adresse est déjà enregistrée.'], ['f.nom' => 'nom', 'f.email' => 'e-mail'])['f'];
        $d['formation_id'] = $d['formation_id'] ?: null;
        $d['fonction'] = $d['fonction'] ?: null;
        $j = JuryMembre::updateOrCreate(['id' => $this->cible], $d);
        AuditLog::record($this->cible ? 'Jury : membre modifié' : 'Jury : membre ajouté', $j->nom);
        $this->closeModal();
        $this->toast('Membre du jury enregistré.');
    }

    public function supprimerJure(int $id): void
    {
        abort_if($this->estFormateur(), 403);
        $j = JuryMembre::withCount('evaluations')->findOrFail($id);
        if ($j->evaluations_count) {
            $j->update(['actif' => false]);   // ses évaluations restent au dossier
            $this->toast($j->nom.' a déjà reçu des projets : il est désactivé, ses évaluations sont conservées.', 'info');

            return;
        }
        $j->delete();
        AuditLog::record('Jury : membre supprimé', $j->nom);
        $this->toast('Membre supprimé.', 'info');
    }

    public function ouvrirJury(int $id): void
    {
        $g = $this->groupe($id);
        abort_unless($g->status === 'jury', 422);
        $this->ouvrir('jury', $g->id, ['avis' => '']);
        $this->notes = array_fill_keys(array_keys(Regles::STUDIO), null);
        $this->perso = $g->membres->mapWithKeys(fn ($m) => [$m->id => null])->all();
        $this->controles = array_fill_keys(array_keys(Regles::CONTROLES), false);
        if ($m = app(JuryService::class)->moyenne($g->load('evaluations'))) {
            [$this->notes, $this->perso, $this->controles, $this->f['avis']] = [$m['notes'], $m['perso'], $m['controles'], $m['avis']];
        }
    }

    public function evaluer(ExcellenceService $svc): void
    {
        $g = $this->groupe($this->cible);
        $this->validate(Regles::regles('notes', Regles::STUDIO) + $g->membres->mapWithKeys(fn ($m) => ['perso.'.$m->id => 'required|integer|min:0|max:100'])->all() + ['f.avis' => 'nullable|string|max:4000', 'controles.*' => 'boolean'],
            [], Regles::libelles('notes', Regles::STUDIO) + $g->membres->mapWithKeys(fn ($m) => ['perso.'.$m->id => 'part personnelle de '.$m->student->user->name])->all());
        $svc->evaluer($g, $this->notes, $this->perso, array_intersect_key($this->controles, Regles::CONTROLES), $this->f['avis'] ?: null);
        $this->closeModal();
        $this->toast('Évaluation enregistrée. Les étudiants reçoivent leur note.');
    }

    /* ---------- Studio Intensif ---------- */

    public function ouvrirProgrammation(): void
    {
        $this->ouvrir('programmer', null, ['etudiant' => '', 'premier' => today()->addDays(Regles::PREAVIS_J)->toDateString(), 'heures' => '09:00, 14:00', 'lieu' => '', 'briefs' => '']);
    }

    public function programmer(ExcellenceService $svc): void
    {
        $this->validate(['f.premier' => 'required|date', 'f.heures' => ['required', 'regex:/^\s*([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*\s*$/'], 'f.lieu' => 'nullable|string|max:300', 'f.briefs' => 'nullable|string|max:20000'],
            ['f.heures.regex' => 'Écrivez les heures ainsi : 09:00, 14:00.'], ['f.premier' => 'premier jour', 'f.heures' => 'heures']);
        [$f, $p] = $this->contexte();
        $liste = $svc->aConvoquer($f->id, $p->id);
        $liste = $this->f['etudiant'] ? $liste->where('id', (int) $this->f['etudiant'])->values() : $liste;
        $briefs = array_values(array_filter(array_map('trim', preg_split('/^\s*-{3,}\s*$/m', $this->f['briefs']))));
        $n = $svc->programmer($f, $liste, Carbon::parse($this->f['premier']), array_values(array_unique(array_map('trim', explode(',', $this->f['heures'])))), $briefs, trim($this->f['lieu']) ?: null)->count();
        $this->closeModal();
        $this->toast($n.' passage(s) programmé(s). Les convocations sont parties.');
    }

    public function ouvrirDate(int $id): void
    {
        $p = $this->passage($id);
        $this->ouvrir('date', $p->id, ['quand' => max($p->starts_at, today()->addDays(Regles::PREAVIS_J)->setTimeFrom($p->starts_at))->format('Y-m-d\TH:i'), 'decompte' => $p->status === 'report_demande']);
    }

    public function reporter(ExcellenceService $svc): void
    {
        $this->validate(['f.quand' => 'required|date', 'f.decompte' => 'boolean'], [], ['f.quand' => 'nouvelle date']);
        try {
            $svc->reporter($this->passage($this->cible), Carbon::parse($this->f['quand']), (bool) $this->f['decompte']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('f.quand', $e->getMessage());

            return;
        }
        $this->closeModal();
        $this->toast('Nouvelle date enregistrée. L’étudiant est prévenu.');
    }

    public function refuserReport(ExcellenceService $svc): void
    {
        $svc->refuserReport($this->passage($this->cible));
        $this->closeModal();
        $this->toast('Report refusé : la date est maintenue.', 'info');
    }

    public function absent(int $id): void
    {
        $p = $this->passage($id);
        abort_unless($p->status === 'convoque' && $p->starts_at->isPast(), 422);
        $p->update(['status' => 'absent']);
        AuditLog::record('Studio Intensif : absence', $p->student->matricule);
        $this->toast('Absence enregistrée.', 'warn');
    }

    public function annulerPassage(int $id): void
    {
        $p = $this->passage($id);
        abort_unless(in_array($p->status, StudioIntensif::OUVERTS, true), 422);
        $p->delete();
        $p->student->user->notify(new \App\Notifications\Avis('Studio Intensif : passage annulé', 'Votre passage du '.$p->starts_at->translatedFormat('j F Y à H\hi').' est annulé. Une nouvelle date vous sera communiquée.', route('etudiant.excellence'), 'fa-calendar-xmark', 'info', true));
        AuditLog::record('Studio Intensif : passage annulé', $p->student->matricule);
        $this->toast('Passage annulé. L’étudiant est prévenu.', 'info');
    }

    public function ouvrirNotation(int $id): void
    {
        $this->ouvrir('noter', $this->passage($id)->id, ['avis' => '', 'retour' => '']);
        $this->notes = array_fill_keys(array_keys(Regles::INTENSIF), null);
    }

    public function noter(ExcellenceService $svc): void
    {
        $this->validate(Regles::regles('notes', Regles::INTENSIF) + ['f.avis' => 'nullable|string|max:4000', 'f.retour' => 'nullable|string|max:4000'], [], Regles::libelles('notes', Regles::INTENSIF));
        $svc->noterIntensif($this->passage($this->cible), $this->notes, $this->f['avis'] ?: null, $this->f['retour'] ?: null);
        $this->closeModal();
        $this->toast('Note enregistrée. L’étudiant est prévenu.');
    }

    /* ---------- Dossiers ---------- */

    private function dossierDe(int $studentId): array
    {
        [$f, $p] = $this->contexte();
        $s = Student::with('user', 'enrollments.promotion', 'promotion', 'formations', 'schedules', 'payments')->findOrFail($studentId);
        abort_unless($s->formations->contains('id', $f->id), 404);

        return [$s, $f];
    }

    public function ouvrirDossier(int $studentId, ExcellenceService $svc): void
    {
        [$s, $f] = $this->dossierDe($studentId);
        $d = ExcellenceDossier::where(['student_id' => $s->id, 'formation_id' => $f->id])->first();
        $this->ouvrir('dossier', $s->id, ['note_tp' => $d?->note_tp, 'plan' => (string) $d?->plan, 'decision' => (string) $d?->decision, 'motif' => (string) $d?->motif]);
        $this->notes = ($d?->professionnalisme ?? $svc->propositionProfessionnalisme($s, $f)) + array_fill_keys(array_keys(Regles::PROFESSIONNALISME), null);
        $this->perso = ($d?->portfolio ?? []) + array_fill_keys(array_keys(Regles::PORTFOLIO), null);
    }

    public function enregistrerDossier(ExcellenceService $svc): void
    {
        [$s, $f] = $this->dossierDe($this->cible);
        // Une grille se remplit en entier ou reste vide
        $grille = fn (array $n) => array_filter($n, fn ($v) => $v !== null && $v !== '') !== [];
        $regles = ['f.note_tp' => 'nullable|integer|min:0|max:100', 'f.plan' => 'nullable|string|max:4000'];
        $noms = ['f.note_tp' => 'note des TP'];
        $pro = $grille($this->notes);
        $port = $grille($this->perso);
        if ($pro) {
            $regles += Regles::regles('notes', Regles::PROFESSIONNALISME);
            $noms += Regles::libelles('notes', Regles::PROFESSIONNALISME);
        }
        if ($port) {
            $regles += Regles::regles('perso', Regles::PORTFOLIO);
            $noms += Regles::libelles('perso', Regles::PORTFOLIO);
        }
        $this->validate($regles, [], $noms);
        $entiers = fn (array $n, array $b) => array_map('intval', array_intersect_key($n, $b));
        $svc->noterDossier($s, $f, ['note_tp' => ($this->f['note_tp'] ?? '') === '' ? null : (int) $this->f['note_tp'], 'plan' => $this->f['plan'] ?: null,
            'professionnalisme' => $pro ? $entiers($this->notes, Regles::PROFESSIONNALISME) : null, 'portfolio' => $port ? $entiers($this->perso, Regles::PORTFOLIO) : null]);
        $this->toast('Dossier enregistré.');
    }

    public function decider(ExcellenceService $svc): void
    {
        [$s, $f] = $this->dossierDe($this->cible);
        $this->validate(['f.decision' => 'required|in:'.implode(',', array_keys(Regles::DECISIONS)), 'f.motif' => 'nullable|string|max:4000'], ['f.decision.required' => 'Choisissez une décision.']);
        $svc->decider($s, $f, $this->f['decision'], trim($this->f['motif']) ?: null);
        $this->closeModal();
        $this->toast('Décision enregistrée. L’étudiant est prévenu.');
    }

    public function render(ExcellenceService $svc)
    {
        [$fid, $pid] = [(int) $this->formation, (int) $this->promotion];
        $this->verifierFormation($fid);
        $formation = Formation::find($fid);
        $promotion = Promotion::find($pid);
        $data = ['formations' => $this->listeFormations(), 'promotions' => Promotion::orderByDesc('starts_on')->get(), 'fm' => $formation, 'pm' => $promotion,
            'groupes' => collect(), 'libres' => collect(), 'passages' => collect(), 'aConvoquer' => collect(), 'dossiers' => collect(), 'cibleGroupe' => null, 'ciblePassage' => null, 'cibleDossier' => null, 'jures' => collect()];
        if ($this->vue === 'jury') {
            abort_if($this->estFormateur(), 403);
            $data['jures'] = JuryMembre::with('formation')->withCount(['evaluations', 'evaluations as rendues_count' => fn ($q) => $q->whereNotNull('rendu_at')])->orderByDesc('actif')->orderBy('nom')->get();
        }
        if ($formation && $promotion) {
            if ($this->vue === 'studio') {
                $data['groupes'] = StudioGroupe::with('membres.student.user', 'evaluations.membre')->where(['formation_id' => $fid, 'promotion_id' => $pid])->get()->sortBy('nom', SORT_NATURAL)->sortBy(fn ($g) => array_search($g->status, ['depose', 'jury', 'a_corriger', 'ouvert', 'evalue'], true))->values();
                $data['libres'] = $svc->aPlacer($fid, $pid);
                $data['jures'] = JuryMembre::pour($fid)->get();
                $data['cibleGroupe'] = $this->cible && in_array($this->fenetre, ['controle', 'jury', 'groupe'], true) ? $this->groupe($this->cible) : null;
            } elseif ($this->vue === 'intensif') {
                $ids = $svc->inscrits($fid, $pid)->pluck('id');
                $data['passages'] = StudioIntensif::with('student.user')->where('formation_id', $fid)->whereIn('student_id', $ids)->orderByDesc('status')->orderBy('starts_at')->get()
                    ->sortBy(fn ($p) => [array_search($p->status, ['report_demande', 'convoque', 'absent', 'evalue'], true), $p->starts_at->timestamp])->values();
                $data['aConvoquer'] = $svc->aConvoquer($fid, $pid);
                $data['ciblePassage'] = $this->cible && in_array($this->fenetre, ['date', 'noter'], true) ? $this->passage($this->cible) : null;
            } elseif ($this->vue === 'suivi' && $promotion->excellence) {
                $data['dossiers'] = $svc->inscrits($fid, $pid)->load('enrollments.promotion', 'promotion', 'schedules', 'payments')->map(fn ($s) => ['s' => $s] + $svc->bilan($s, $formation))
                    ->sortBy(fn ($d) => [array_search($d['couleur'], ['rouge', 'orange', 'vert'], true), $d['s']->user->name])->values();
                $data['cibleDossier'] = $this->fenetre === 'dossier' ? $data['dossiers']->first(fn ($d) => $d['s']->id === $this->cible) : null;
            }
        }

        return $this->page('livewire.gestion.excellence', $data, 'EVC Excellence', $this->filAriane('EVC Excellence'));
    }
}
