<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Candidature;
use App\Models\Contact;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Pays;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute des contacts depuis un fichier : export de l'ancienne plateforme (.json) ou tableau (.csv avec une colonne « email »).
 * Rejouable sans doublon. N'envoie aucun message, ne réabonne jamais une personne désabonnée, ne modifie aucune préinscription existante.
 */
class ImportContacts
{
    /** @return array{contacts: int, completes: int, abonnes: int, preinscriptions: int, ignores: int} */
    public function depuis(string $contenu, string $extension): array
    {
        $d = strtolower($extension) === 'json' ? json_decode($contenu, true) : ['contacts' => $this->csv($contenu)];
        if (! is_array($d) || ! array_filter(Arr::only($d, ['contacts', 'abonnes', 'preinscriptions']))) {
            throw ValidationException::withMessages(['fichier' => 'Ce fichier ne contient aucun contact lisible. Il faut une colonne « email ».']);
        }

        return DB::transaction(function () use ($d) {
            $n = ['contacts' => 0, 'completes' => 0, 'abonnes' => 0, 'preinscriptions' => 0, 'ignores' => 0];
            foreach ((array) ($d['contacts'] ?? []) as $x) {
                if (! $mail = $this->mail($x['email'] ?? '')) {
                    $n['ignores']++;

                    continue;
                }
                $origines = array_values(array_intersect((array) ($x['origines'] ?? ['import']), array_keys(Contact::ORIGINES))) ?: ['import'];
                $c = Contact::firstOrNew(['email' => $mail]);
                $n[$c->exists ? 'completes' : 'contacts']++;
                $c->fill(['name' => $c->name ?: $this->texte($x['nom'] ?? null, 160), 'phone' => $c->phone ?: $this->texte($x['telephone'] ?? null, 40), 'country' => $c->country ?: Pays::nom($x['pays'] ?? null),
                    'city' => $c->city ?: $this->texte($x['ville'] ?? null, 120), 'note' => $c->note ?: $this->texte($x['note'] ?? null, 2000),
                    'formations' => array_values(array_unique(array_merge((array) $c->formations, array_intersect((array) ($x['formations'] ?? []), ['DG', 'CM', 'GIA'])))),
                    'origines' => array_values(array_unique(array_merge((array) $c->origines, $origines))), 'contacted_at' => $c->contacted_at ?? $this->date($x['date'] ?? null)])->save();
                if ($x['newsletter'] ?? false) {
                    $n['abonnes'] += $this->abonner($mail, $c->name, 'programme', $x['date'] ?? null);
                }
            }
            foreach ((array) ($d['abonnes'] ?? []) as $x) {
                ($mail = $this->mail($x['email'] ?? '')) ? $n['abonnes'] += $this->abonner($mail, $this->texte($x['nom'] ?? null, 160), 'ancien_site', $x['date'] ?? null) : $n['ignores']++;
            }
            foreach ((array) ($d['preinscriptions'] ?? []) as $x) {
                $mail = $this->mail($x['email'] ?? '');
                if (! $mail || Candidature::where('email', $mail)->exists() || User::where('email', $mail)->exists()) {
                    $n['ignores']++;

                    continue;
                }
                $c = Candidature::create(['reference' => Candidature::nextReference(), 'first_name' => $this->texte($x['prenom'] ?? null, 100) ?? 'Candidat', 'last_name' => $this->texte($x['nom'] ?? null, 100) ?? $mail, 'email' => $mail,
                    'phone' => $this->texte($x['telephone'] ?? null, 30) ?? '-', 'country' => $this->texte($x['pays'] ?? null, 80), 'city' => $this->texte($x['ville'] ?? null, 80),
                    'formations' => array_values(array_intersect((array) ($x['formations'] ?? []), ['DG', 'CM', 'GIA'])) ?: ['DG'], 'mode' => 'En ligne', 'stage' => 'recue', 'answers' => array_filter((array) ($x['reponses'] ?? [])),
                    'notes' => 'Import ancienne plateforme — préinscription #'.(int) ($x['id'] ?? 0)]);
                if ($date = $this->date($x['date'] ?? null)) {
                    $c->forceFill(['created_at' => $date])->save();
                }
                $n['preinscriptions']++;
            }
            AuditLog::record('Contacts importés', collect($n)->map(fn ($v, $k) => $k.' : '.$v)->implode(', '));
            \Illuminate\Support\Facades\Cache::forget(\App\Support\StatsGlobales::CACHE);

            return $n;
        });
    }

    private function abonner(string $mail, ?string $nom, string $source, ?string $date): int
    {
        $a = NewsletterSubscriber::firstOrCreate(['email' => $mail], ['name' => $nom, 'source' => $source]);
        if ($a->wasRecentlyCreated && $d = $this->date($date)) {
            $a->forceFill(['created_at' => $d])->save();
        } elseif (! $a->name && $nom) {
            $a->update(['name' => $nom]);
        }

        return (int) $a->wasRecentlyCreated;
    }

    /** Colonnes reconnues : email, nom, prenom, telephone (ou whatsapp), pays, ville, formation. Séparateur « ; » ou « , ». */
    private function csv(string $s): array
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        $s = mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        $f = fopen('php://temp', 'r+');
        fwrite($f, $s);
        rewind($f);
        $sep = substr_count(strtok($s, "\n") ?: '', ';') >= 1 ? ';' : ',';
        $cle = fn ($c) => match (true) {
            str_contains($c, 'mail') => 'email', str_contains($c, 'prenom') => 'prenom', str_starts_with($c, 'nom') || $c === 'name' => 'nom', str_contains($c, 'tel') || str_contains($c, 'whatsapp') || str_contains($c, 'phone') => 'telephone',
            str_contains($c, 'pays') || $c === 'country' => 'pays', str_contains($c, 'ville') || $c === 'city' => 'ville', str_contains($c, 'formation') => 'formation', default => $c,
        };
        $tetes = array_map(fn ($c) => $cle(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(trim((string) $c)))), fgetcsv($f, 0, $sep, '"', '') ?: []);
        $lignes = [];
        while (in_array('email', $tetes, true) && ($l = fgetcsv($f, 0, $sep, '"', '')) !== false && count($lignes) < 5000) {
            $x = array_combine($tetes, array_pad(array_slice($l, 0, count($tetes)), count($tetes), null));
            $x['nom'] = trim(($x['prenom'] ?? '').' '.($x['nom'] ?? ''));
            $fo = \Illuminate\Support\Str::lower((string) ($x['formation'] ?? ''));
            $x['formations'] = array_keys(array_filter(['DG' => preg_match('/design|graphi|\bdg\b/', $fo), 'CM' => preg_match('/community|social|\bcm\b/', $fo), 'GIA' => preg_match('/bureau|informati|\bgia\b/', $fo)]));
            $lignes[] = $x;
        }

        return $lignes;
    }

    private function mail(mixed $x): ?string
    {
        $m = mb_strtolower(trim((string) $x));

        return filter_var($m, FILTER_VALIDATE_EMAIL) ? $m : null;
    }

    private function texte(mixed $x, int $max): ?string
    {
        return mb_substr(trim(strip_tags((string) $x)), 0, $max) ?: null;
    }

    private function date(mixed $x): ?\Illuminate\Support\Carbon
    {
        return $x ? rescue(fn () => \Illuminate\Support\Carbon::parse((string) $x), null, false) : null;
    }
}
