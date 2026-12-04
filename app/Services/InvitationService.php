<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\User;
use App\Notifications\CompteActive;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Invitation d'un étudiant depuis l'administration (ex. : apprenants de l'ancien site) :
 * le compte est créé avec ses inscriptions, son tarif convenu et sa situation financière,
 * puis l'étudiant reçoit un e-mail pour choisir son mot de passe et compléter son dossier.
 */
class InvitationService
{
    /**
     * @param  array  $data
     *        email, first_name, last_name, phone?, promotion_id, mode,
     *        formations : [{id, prix}] — « prix » = tarif convenu (remise enregistrée si < catalogue) ;
     *        ligne « custom » : ['custom' => nom, 'prix'] — crée une formation personnalisée hors catalogue,
     *        ajustement : null | ['type' => 'versement'|'reduction', 'montant', 'methode'?, 'date'?, 'note'?],
     *        envoyer : bool — e-mail d'activation (lien 7 jours)
     */
    public function invite(array $data, ?User $by): Student
    {
        $promotion = Promotion::findOrFail($data['promotion_id']);
        $catalogue = Formation::whereIn('id', collect($data['formations'])->pluck('id'))->get()->keyBy('id');

        $student = DB::transaction(function () use ($data, $promotion, $catalogue, $by) {
            $lignes = collect($data['formations'])->map(fn ($l) => isset($l['custom'])
                ? ['f' => $this->creerFormationPerso($l['custom'], (int) $l['prix']), 'prix' => (int) $l['prix']]
                : ['f' => $catalogue[(int) $l['id']], 'prix' => (int) ($l['prix'] ?? 0)]);
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null,
                'password' => Str::random(40),
            ]);
            $user->syncRoles(['etudiant']);

            $student = Student::create([
                'user_id' => $user->id, 'matricule' => Student::nextMatricule(), 'promotion_id' => $promotion->id,
            ]);

            foreach ($lignes as ['f' => $f, 'prix' => $prix]) {
                app(EnrollmentService::class)->enroll($student, $f, $promotion, $data['mode'] ?? 'En ligne');
                $ecart = $f->price - $prix;
                if ($ecart > 0) {
                    $student->load('schedules');
                    app(DiscountService::class)->apply($student, $f, 'fixed', $ecart, 'Tarif convenu à l’invitation', $by);
                }
            }

            $ajust = $data['ajustement'] ?? null;
            if ($ajust && ($ajust['montant'] ?? 0) > 0) {
                $student->load('schedules', 'payments');
                if ($ajust['type'] === 'versement') {
                    app(PaymentService::class)->record($student, (int) $ajust['montant'], $ajust['methode'] ?? 'Virement bancaire',
                        $ajust['note'] ?? null, Carbon::parse($ajust['date'] ?? now()), 'Solde reporté de l’ancienne plateforme');
                } else {
                    // Réduction non comptable du reste dû : retranchée des échéances, la plus tardive d'abord.
                    $reste = (int) $ajust['montant'];
                    foreach ($lignes->pluck('f') as $f) {
                        if ($reste <= 0) {
                            break;
                        }
                        $du = (int) $student->fresh('schedules')->schedules->where('formation_id', $f->id)->sum('amount');
                        if ($du > 0) {
                            $d = app(DiscountService::class)->apply($student, $f, 'fixed', min($reste, $du), $ajust['note'] ?? 'Solde déjà réglé (ancienne plateforme)', $by);
                            $reste -= $d->amount;
                        }
                    }
                }
            }

            AuditLog::record('Étudiant invité', $student->matricule.' — '.$user->email.' — '.implode(' + ', $lignes->pluck('f.code')->all()));
            foreach ($student->fresh('formations')->formations as $f) {
                app(ProjectService::class)->assignNextAuto($student, $f->id);
            }

            return $student;
        });

        if ($data['envoyer'] ?? true) {
            $student->user->notify(new CompteActive(Password::broker('activations')->createToken($student->user), $student->matricule));
        }

        return $student;
    }

    /** Formation hors catalogue saisie à l'invitation : prix libre, inactive (hors des listes publiques). */
    private function creerFormationPerso(string $nom, int $prix): Formation
    {
        $code = 'PERSO';
        for ($n = 2; Formation::where('code', $code)->exists(); $n++) {
            $code = 'PERSO'.$n;
        }

        return Formation::create([
            'code' => $code, 'name' => trim($nom), 'short_name' => Str::limit(trim($nom), 60, ''),
            'price' => $prix, 'deposit' => 0, 'months' => 1, 'balance_after_days' => 30,
            'active' => false, 'position' => 999,
        ]);
    }
}
