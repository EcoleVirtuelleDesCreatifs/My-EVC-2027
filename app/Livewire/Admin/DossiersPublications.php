<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Formation;
use App\Models\Student;
use Livewire\Attributes\Url;

/**
 * Suivi des dossiers pro et publications des étudiants, regroupé par formation :
 * CV, lettre de motivation, biographie et réalisations publiées.
 */
class DossiersPublications extends Page
{
    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: true)]
    public bool $actifsSeulement = false;

    public function render()
    {
        $formations = Formation::active()
            ->when($this->formation, fn ($q) => $q->where('id', $this->formation))
            ->with(['enrollments' => fn ($e) => $e->where('status', '!=', 'abandon')
                ->with(['student.user', 'student.assignments' => fn ($a) => $a->whereHas('project', fn ($p) => $p->where('type', 'Personnel'))->with(['project', 'submissions.files'])])])
            ->orderBy('position')->get();

        $term = trim($this->q);
        $sections = $formations->map(function ($f) use ($term) {
            $students = $f->enrollments->pluck('student')->filter()
                ->when($this->actifsSeulement, fn ($c) => $c->where('status', 'actif'))
                ->when($term, fn ($c) => $c->filter(fn ($s) => str($s->user->name.' '.$s->matricule)->lower()->contains(mb_strtolower($term))))
                ->unique('id')->sortBy('user.name')->values();

            return ['f' => $f, 'students' => $students];
        })->filter(fn ($s) => $s['students']->isNotEmpty())->values();

        return $this->page('livewire.admin.dossiers-publications', [
            'sections' => $sections,
            'catalogue' => Formation::active()->orderBy('position')->get(),
        ], 'Dossiers et publications', 'Administration <span class="sep">›</span> Dossiers et publications');
    }
}
