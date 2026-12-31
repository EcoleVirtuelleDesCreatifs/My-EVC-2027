<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\PaymentSchedule;
use App\Models\Seance;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use App\Services\WhatsappApi;
use Illuminate\Console\Command;

/**
 * Relances automatiques (planifiées chaque jour, voir routes/console.php) :
 *   - solde à payer, dès 3 jours avant une échéance puis tous les 7 jours ;
 *   - rappel des séances du lendemain.
 */
class Relances extends Command
{
    protected $signature = 'evc:relances {--dry-run : Afficher sans envoyer}';

    protected $description = 'Envoyer les rappels de paiement et de séances';

    public function handle(WhatsappApi $wa): int
    {
        $dry = $this->option('dry-run');
        $paiements = 0;
        $schedules = PaymentSchedule::with('student.user', 'student.schedules', 'student.payments', 'formation')
            ->whereHas('student', fn ($q) => $q->debiteurs()->where('status', 'actif'))
            ->where('due_on', '<=', now()->addDays(3)->toDateString())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(7)))->get();
        // Un seul e-mail par étudiant, avec tout son solde, même s'il a plusieurs échéances.
        foreach ($schedules->pluck('student')->unique('id') as $s) {
            $s->loadMissing('user', 'schedules', 'payments');
            if (! $s->scheduleRows()->whereIn('id', $schedules->pluck('id'))->contains(fn ($x) => $x->remaining() > 0) || ! $r = $s->relanceSolde()) {
                continue;
            }
            $this->line(($dry ? '[test] ' : '').$s->user->name.' — '.fcfa($r['total']).' — '.$r['intro']);
            if (! $dry) {
                try {
                    $s->envoyerRelanceSolde($r, true);
                } catch (\Throwable $e) {   // une adresse refusée ne bloque pas les suivantes
                    report($e);

                    continue;
                }
                if ($wa->automatique('solde', $s->user->phone, ['nom' => $s->firstName(), 'montant' => fcfa($r['total']), 'date' => $r['lignes']->min('due_on')->translatedFormat('j F Y'), 'lien' => route('etudiant.paiements')], $s->id.':'.now()->format('Y-m-d'), $s->country)) {
                    AuditLog::record(Student::RELANCE_SOLDE.'WhatsApp automatique', $s->matricule.' — '.fcfa($r['total']));
                }
            }
            $paiements++;
        }

        $cours = 0;
        foreach (Seance::with('formation')->where('cancelled', false)->whereBetween('starts_at', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])->get() as $se) {
            $users = User::whereIn('id', $se->expectedStudents()->pluck('user_id'))->get();
            if (! $dry) {
                $users->each->notify(new Avis('Cours demain', $se->title.' — '.$se->hours().' · '.$se->modeLabel().'.', route('etudiant.cours'), 'fa-calendar-days', 'info'));
                foreach ($se->expectedStudents()->get() as $s) {
                    $wa->automatique('seance', $s->user?->phone, ['nom' => $s->firstName(), 'cours' => $se->title, 'heure' => $se->hours(), 'lien' => route('etudiant.cours')], $se->id.':'.$s->id.':'.$se->starts_at->format('Y-m-d'), $s->country);
                }
            }
            $cours += $users->count();
        }
        $this->info("$paiements relance(s) de paiement, $cours rappel(s) de cours".($dry ? ' (test, rien envoyé)' : '').'.');

        return self::SUCCESS;
    }
}
