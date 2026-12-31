<?php

namespace App\Support;

use App\Models\Candidature;
use App\Models\Contact;
use App\Models\NewsletterSubscriber;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/** Groupes de personnes à qui l'EVC peut écrire. Les désabonnés et les étudiants déjà en cours de formation sont toujours écartés. */
class Publics
{
    public const LISTE = [
        'programme' => ['Demandes de programme', 'Ont demandé la plaquette d’une formation'],
        'newsletter' => ['Abonnés à la newsletter', 'Reçoivent déjà les actualités'],
        'candidats' => ['Préinscrits sans compte', 'Ont fait une préinscription sans aller jusqu’au bout'],
        'anciens' => ['Anciens étudiants', 'Formés sur l’ancienne plateforme'],
        'import' => ['Contacts importés', 'Ajoutés avec un fichier'],
    ];

    /** @return Collection<int, array{email: string, name: ?string, phone: ?string}> */
    public static function groupe(string $cle): Collection
    {
        $l = match ($cle) {
            'programme' => Contact::origine('programme')->get(),
            'anciens' => Contact::origine('ancien_etudiant')->get(),
            'import' => Contact::origine('import')->get(),
            'newsletter' => NewsletterSubscriber::actifs()->get(),
            'candidats' => Candidature::sansCompte()->get(['first_name', 'last_name', 'email', 'phone']),
            default => collect(),
        };

        return $l->map(fn ($x) => ['email' => mb_strtolower(trim((string) $x->email)), 'name' => trim((string) ($x->name ?? ($x->first_name ? $x->first_name.' '.$x->last_name : ''))) ?: null, 'phone' => $x->phone ?? null])
            ->filter(fn ($x) => filter_var($x['email'], FILTER_VALIDATE_EMAIL))->toBase();
    }

    /** Personnes à contacter, chacune une seule fois. @param string[] $cles */
    public static function personnes(array $cles): Collection
    {
        $exclus = array_flip(self::exclus());

        return collect(array_intersect(array_keys(self::LISTE), $cles))->flatMap(fn ($c) => self::groupe($c))
            ->groupBy('email')->map(fn ($g, $mail) => ['email' => $mail, 'name' => $g->pluck('name')->filter()->first(), 'phone' => $g->pluck('phone')->first(fn ($p) => Whatsapp::lien($p))])->values()->reject(fn ($x) => isset($exclus[$x['email']]))->values();
    }

    /** Celles qui ont un numéro WhatsApp utilisable, un seul message par numéro. @param string[] $cles */
    public static function whatsapp(array $cles): Collection
    {
        $refus = \Illuminate\Support\Facades\DB::table('whatsapp_refus')->pluck('numero')->flip();

        return self::personnes($cles)->filter(fn ($x) => $x['phone'] && ! $refus->has(\App\Services\WhatsappApi::numero($x['phone'])))->unique(fn ($x) => Whatsapp::lien($x['phone']))->values();
    }

    /** @return string[] */
    private static function exclus(): array
    {
        return NewsletterSubscriber::whereNotNull('unsubscribed_at')->pluck('email')
            ->concat(User::whereIn('id', Student::where('status', 'actif')->select('user_id'))->pluck('email'))->map(fn ($e) => mb_strtolower(trim((string) $e)))->unique()->values()->all();
    }

    /** Photos connues, par e-mail : celle du compte étudiant, sinon celle de la préinscription. @param iterable<string> $mails @return array<string, string> */
    public static function photos(iterable $mails): array
    {
        $mails = collect($mails)->filter()->unique()->values();
        $photos = Candidature::with('files')->whereIn('email', $mails)->oldest('id')->get()->mapWithKeys(fn ($c) => [mb_strtolower($c->email) => $c->photoUrl()])->filter()->all();
        foreach (Student::with('user')->whereHas('user', fn ($q) => $q->whereIn('email', $mails))->get() as $s) {
            if ($url = $s->photoUrl()) {
                $photos[mb_strtolower($s->user->email)] = $url;
            }
        }

        return $photos;
    }

    /** Parmi ces adresses, celles à qui l'on peut encore écrire. @param string[] $mails @return string[] */
    public static function autorises(array $mails): array
    {
        return array_values(array_diff($mails, self::exclus()));
    }

    /** Vérifié juste avant chaque envoi. */
    public static function refuse(string $email): bool
    {
        return NewsletterSubscriber::where('email', $email)->whereNotNull('unsubscribed_at')->exists();
    }
}
