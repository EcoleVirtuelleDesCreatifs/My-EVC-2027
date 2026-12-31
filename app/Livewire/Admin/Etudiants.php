<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Formation;
use App\Models\Promotion;
use App\Models\Student;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class Etudiants extends Page
{
    use \App\Livewire\Concerns\ComptesEtudiants, \App\Livewire\Concerns\RappelleProjets, WithPagination;

    public const VUES = [
        'encours' => 'En cours de formation',
        'attente' => 'En attente d\'activation',
        'terminees' => 'Formations terminées',
    ];

    #[Url(except: 'encours')]
    public string $vue = 'encours';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: '')]
    public string $promotion = '';

    public function updated($prop): void
    {
        $this->resetPage();
    }

    /** Envoie le lien de connexion (activation) à tous les étudiants correspondant aux filtres en cours. */
    public function envoyerLiensConnexion(): void
    {
        $query = $this->query();
        $sent = 0;
        $query->with('user')->each(function ($s) use (&$sent) {
            if ($s->user?->email) {
                \Illuminate\Support\Facades\Password::broker('activations')->sendResetLink(['email' => $s->user->email]);
                $sent++;
            }
        });
        $this->toast($sent.' lien'.($sent > 1 ? 's' : '').' de connexion envoyé'.($sent > 1 ? 's' : '').' — filtres appliqués.');
    }

    private function query()
    {
        return Student::query()
            ->when($this->vue === 'terminees', fn ($q) => $q->formationTerminee(),
                fn ($q) => $q->where('status', 'actif')->formationEnCours()
                    ->whereHas('user', fn ($u) => $this->vue === 'attente' ? $u->whereNull('email_verified_at') : $u->whereNotNull('email_verified_at')))
            ->when($this->formation, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('formation_id', $this->formation)))
            ->when($this->promotion, fn ($q) => $q->where('promotion_id', $this->promotion))
            ->when($this->q, fn ($q) => $q->where(fn ($w) => $w->where('matricule', 'like', "%{$this->q}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->q}%")->orWhere('email', 'like', "%{$this->q}%")->orWhere('phone', 'like', "%{$this->q}%"))));
    }

    public function render()
    {
        $items = $this->query()->with(['user', 'formations', 'certificates', 'schedules', 'payments', 'promotion', 'assignments.project'])
            ->orderBy(\App\Models\User::select('name')->whereColumn('users.id', 'students.user_id'))
            ->paginate(20);
        $compteurs = [
            'encours' => Student::actifs()->count(),
            'attente' => Student::where('status', 'actif')->formationEnCours()->whereHas('user', fn ($u) => $u->whereNull('email_verified_at'))->count(),
            'terminees' => Student::formationTerminee()->count(),
        ];

        return $this->page('livewire.admin.etudiants', [
            'items' => $items, 'rappels' => \App\Models\AuditLog::whereIn('subject', $items->pluck('matricule'))->where('action', 'like', Student::RAPPEL.'%')->latest('created_at')->latest('id')->get()->groupBy('subject'), 'compteurs' => $compteurs,
            'formations' => Formation::manageable()->get(), 'promotions' => Promotion::orderByDesc('starts_on')->get()],
            'Étudiants', 'Administration <span class="sep">›</span> Étudiants');
    }
}
