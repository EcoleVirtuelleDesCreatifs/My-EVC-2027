<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ComptesEtudiants;
use App\Livewire\Page;
use App\Models\Formation;
use App\Models\Promotion;
use App\Models\Student;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Archives : comptes suspendus et étudiants dont la formation est terminée (certifié, abandon). */
class EtudiantsArchives extends Page
{
    use ComptesEtudiants, WithPagination;

    public const VUES = ['suspendus' => 'Comptes suspendus', 'terminees' => 'Formations terminées'];

    #[Url(except: 'suspendus')]
    public string $vue = 'suspendus';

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

    private function query()
    {
        return Student::query()
            ->when($this->vue === 'suspendus', fn ($q) => $q->where('status', 'suspendu'),
                fn ($q) => $q->whereIn('status', ['certifie', 'abandon']))
            ->when($this->formation, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('formation_id', $this->formation)))
            ->when($this->promotion, fn ($q) => $q->where('promotion_id', $this->promotion))
            ->when($this->q, fn ($q) => $q->where(fn ($w) => $w->where('matricule', 'like', "%{$this->q}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->q}%")->orWhere('email', 'like', "%{$this->q}%")->orWhere('phone', 'like', "%{$this->q}%"))));
    }

    public function render()
    {
        $items = $this->query()->with(['user', 'formations', 'schedules', 'payments', 'promotion'])
            ->orderBy(\App\Models\User::select('name')->whereColumn('users.id', 'students.user_id'))
            ->paginate(20);
        $compteurs = ['suspendus' => Student::where('status', 'suspendu')->count(),
            'terminees' => Student::whereIn('status', ['certifie', 'abandon'])->count()];

        return $this->page('livewire.admin.etudiants-archives', [
            'items' => $items, 'compteurs' => $compteurs,
            'formations' => Formation::manageable()->get(), 'promotions' => Promotion::orderByDesc('starts_on')->get(),
        ], $this->vue === 'suspendus' ? 'Comptes suspendus' : 'Archives des étudiants', 'Administration <span class="sep">›</span> <a href="'.route('admin.etudiants').'" wire:navigate>Étudiants</a> <span class="sep">›</span> '.self::VUES[$this->vue === 'suspendus' ? 'suspendus' : 'terminees']);
    }
}
