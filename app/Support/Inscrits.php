<?php

namespace App\Support;

use App\Models\Candidature;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Candidatures de personnes déjà inscrites : compte rattaché, même e-mail, même téléphone, même nom, ou premier versement déjà fait.
 * Elles sortent des préinscriptions à traiter ; rien n'est supprimé ni modifié.
 */
class Inscrits
{
    /** @return array<int, string> candidature => raison lisible */
    public static function raisons(): array
    {
        $etat = fn ($q) => $q->toBase()->selectRaw('count(*) as n, max(id) as i, max(updated_at) as m')->first();
        $cle = 'inscrits:'.md5(json_encode([$etat(Candidature::query()), $etat(Student::query()), $etat(User::query()), $etat(Enrollment::query())]));

        return Cache::remember($cle, 600, fn () => self::calculer());
    }

    /** @return int[] */
    public static function ids(): array
    {
        return array_keys(self::raisons());
    }

    private static function calculer(): array
    {
        $etudiants = Student::with('user:id,name,email,phone', 'enrollments.formation:id,code')->get()->filter(fn ($s) => $s->user);
        $parMail = $etudiants->keyBy(fn ($s) => self::mail($s->user->email));
        $parTel = $etudiants->filter(fn ($s) => self::tel($s->user->phone))->keyBy(fn ($s) => self::tel($s->user->phone));
        $parNom = $etudiants->filter(fn ($s) => self::nom($s->user->name))->keyBy(fn ($s) => self::nom($s->user->name));
        $parId = $etudiants->keyBy('id');

        return Candidature::where('stage', '!=', 'refusee')->get(['id', 'first_name', 'last_name', 'email', 'phone', 'stage', 'student_id', 'first_payment', 'formations', 'created_at'])
            ->mapWithKeys(function ($c) use ($parMail, $parTel, $parNom, $parId) {
                if ($c->stage === 'activee') {
                    return [$c->id => 'Compte activé'];
                }
                foreach (['Compte rattaché' => $parId->get($c->student_id), 'Même e-mail' => $parMail->get(self::mail($c->email)),
                    'Même téléphone' => $parTel->get(self::tel($c->phone)), 'Même nom' => $parNom->get(self::nom($c->first_name.' '.$c->last_name))] as $raison => $s) {
                    if ($s && ! self::nouvelleDemande($c, $s)) {
                        return [$c->id => $raison.' que l’étudiant '.$s->user->name.' ('.$s->matricule.')'];
                    }
                }

                // Versement noté sur l'ancienne plateforme : déjà actif. Un versement saisi dans MY EVC attend, lui, l'activation du compte.
                return [$c->id => $c->stage === 'paiement' && ! $c->first_payment ? 'Premier versement fait sur l’ancienne plateforme' : null];
            })->filter()->map(fn ($r) => str_replace('Compte rattaché que l’étudiant', 'Compte rattaché à l’étudiant', $r))->all();
    }

    /** Un étudiant qui demande, après la création de son compte, une formation qu'il ne suit pas : la demande reste à traiter. */
    private static function nouvelleDemande(Candidature $c, Student $s): bool
    {
        return ! $c->student_id && $c->created_at?->gt($s->created_at) && array_diff((array) $c->formations, $s->enrollments->pluck('formation.code')->all()) !== [];
    }

    private static function mail(?string $x): string
    {
        return mb_strtolower(trim((string) $x)) ?: '-';
    }

    /** Huit derniers chiffres : l'indicatif et les espaces ne comptent pas. */
    private static function tel(?string $x): string
    {
        $n = preg_replace('/\D/', '', (string) $x);

        return strlen($n) >= 8 ? substr($n, -8) : '';
    }

    /** Mêmes mots, dans n'importe quel ordre, sans accent ; un seul mot ne suffit pas pour reconnaître quelqu'un. */
    private static function nom(?string $x): string
    {
        $mots = Collection::make(preg_split('/[^a-z]+/', Str::lower(Str::ascii((string) $x))))->filter(fn ($m) => strlen($m) > 1)->unique()->sort();

        return $mots->count() > 1 ? $mots->implode(' ') : '';
    }
}
