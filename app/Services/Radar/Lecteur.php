<?php

namespace App\Services\Radar;

/**
 * Lit les pages publiques des sites d'emploi suivis par le Radar Job EVC.
 * Aucun accès réseau ici : du texte entre, des offres normalisées sortent.
 * LinkedIn, Facebook et emploi.ci refusent les robots : leurs annonces s'ajoutent à la main (« Coller une annonce »).
 */
class Lecteur
{
    /** clé => [nom, zone, adresse de la liste, format] */
    public const SOURCES = [
        'goafrica' => ['Go Africa Online', 'Côte d’Ivoire', 'https://www.goafricaonline.com/ci/emploi', 'html'],
        'educarriere' => ['Educarriere', 'Côte d’Ivoire', 'https://emploi.educarriere.ci/', 'html'],
        'novojob' => ['Novojob', 'Côte d’Ivoire', 'https://www.novojob.com/cote-d-ivoire/offres-d-emploi', 'html'],
        'remotive' => ['Remotive', 'Télétravail', 'https://remotive.com/api/remote-jobs?limit=100', 'json'],
        'himalayas' => ['Himalayas', 'Télétravail', 'https://himalayas.app/jobs/api?limit=100', 'json'],
        'wwr' => ['We Work Remotely', 'Télétravail', 'https://weworkremotely.com/categories/remote-design-jobs.rss', 'rss'],
    ];

    /** Rubriques des mêmes sites consacrées à nos métiers, lues en plus de la page principale. */
    public const RUBRIQUES = [
        'goafrica' => ['https://www.goafricaonline.com/ci/emploi?page=2', 'https://www.goafricaonline.com/ci/emploi?page=3'],
        'novojob' => ['https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offres-par-fonction/349-assistanat-secretariat', 'https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offres-par-fonction/362-marketing-communication'],
        'himalayas' => ['https://himalayas.app/jobs/api/search?q=graphic+designer&worldwide=true', 'https://himalayas.app/jobs/api/search?q=social+media+manager&worldwide=true', 'https://himalayas.app/jobs/api/search?q=executive+assistant&worldwide=true'],
        'wwr' => ['https://weworkremotely.com/categories/remote-sales-and-marketing-jobs.rss', 'https://weworkremotely.com/categories/all-other-remote-jobs.rss'],
    ];

    private const MOIS = ['janv' => 1, 'fevr' => 2, 'mars' => 3, 'avri' => 4, 'mai' => 5, 'juin' => 6, 'juil' => 7, 'aout' => 8, 'sept' => 9, 'octo' => 10, 'nove' => 11, 'dece' => 12];

    /** @return array<int, array<string, mixed>> */
    public static function liste(string $source, string $corps): array
    {
        $offres = match ($source) {
            'goafrica' => self::listeGoAfrica($corps),
            'educarriere' => self::listeEducarriere($corps),
            'novojob' => self::listeNovojob($corps),
            'remotive' => self::remotive($corps),
            'himalayas' => self::himalayas($corps),
            'wwr' => self::wwr($corps),
        };
        $uniques = [];
        foreach ($offres as $o) {
            if (($o['title'] ?? '') !== '' && str_starts_with($o['url'] ?? '', 'https://')) {
                $uniques[$o['url']] ??= $o;
            }
        }

        return array_values($uniques);
    }

    /** Complète une offre avec sa page de détail (sites en HTML). */
    public static function detail(string $source, string $html): array
    {
        $t = self::texte($html);

        return array_filter(match ($source) {
            'goafrica' => [
                'published_on' => self::date(self::entre($t, '/Posté le\s+/u', '/\n/u')),
                'expires_on' => self::date(self::entre($t, '/Limite de dépôt des candidatures\s*/u', '/\n|à 00/u')),
                'contract_type' => self::contrat(mb_substr($t, max(0, (int) mb_strpos($t, 'Posté le')), 400)),
                'location' => self::court(self::entre($t, '/Adresse du poste\s*:\s*/u', '/Description du poste/u')),
                'description' => self::entre($t, '/Description du poste\s*:?\s*/u', '/À propos de l.entreprise|Ces offres pourraient également|Limite de dépôt/u'),
            ],
            'educarriere' => [
                'published_on' => self::date(self::entre($t, '/Publiée le\s*/u', '/\n|vues/u')),
                'expires_on' => self::date(self::entre($t, '/Date limite\s*/u', '/\n|Publiée/u')),
                'location' => self::court(self::entre($t, '/\bLieu\s*:?\s*/u', '/Niveau|Date limite/u')),
                'description' => self::entre($t, '/Détails de l.offre\s*/u', '/Avis important aux candidats|Mots-clés\s*:|Offre publiée sur Educarriere/u'),
            ],
            'novojob' => [
                'expires_on' => self::date(self::entre($t, '/Date d.expiration\s*/u', '/Niveau|\n\n/u')),
                'location' => self::court(self::entre($t, '/Lieu de travail\s*/u', '/Date d.expiration/u')),
                'contract_type' => self::contrat(self::entre($t, '/Type de contrat\s*/u', '/\n\s*\n|\z/u') ?: ''),
                'description' => preg_replace('/\A[^\n]{0,40}\n/u', '', (string) self::entre($t, '/Type de contrat\s*/u', '/Postuler|Partager cette|Offres similaires|Annonces similaires/u')),
            ],
            default => [],
        });
    }

    private static function listeGoAfrica(string $html): array
    {
        preg_match_all('#<a[^>]+href="([^"]*/ci/emploi/job-[^"]+)"[^>]*>(.*?)</a>(.*?)(?=<a[^>]+href="[^"]*/ci/emploi/job-|\z)#si', $html, $m, PREG_SET_ORDER);

        return array_map(function ($x) {
            $lignes = self::lignes(mb_strcut($x[3], 0, 6000));
            $i = array_find_key($lignes, fn ($l) => str_starts_with($l, 'Posté le')) ?? -1;
            $suite = array_values(array_filter(array_slice($lignes, $i + 1), fn ($l) => ! preg_match('/^(placeholder gao|premium)$/i', $l)));

            return ['url' => self::absolu($x[1], 'https://www.goafricaonline.com'), 'title' => self::titre($x[2]), 'company' => self::court($suite[0] ?? null),
                'location' => 'Côte d’Ivoire', 'published_on' => $i >= 0 ? self::date($lignes[$i]) : null];
        }, $m);
    }

    private static function listeEducarriere(string $html): array
    {
        preg_match_all('#<a[^>]+href="([^"]*/offre-\d+-[^"]+)"[^>]*>(.*?)</a>(.*?)(?=<a[^>]+href="[^"]*/offre-\d+-|\z)#si', $html, $m, PREG_SET_ORDER);

        return array_map(function ($x) {
            $dans = self::lignes($x[2]);
            $apres = self::lignes(mb_strcut($x[3], 0, 3000));
            $tout = implode("\n", [...$dans, ...array_slice($apres, 0, 8)]);

            return ['url' => self::absolu($x[1], 'https://emploi.educarriere.ci'), 'title' => self::titre($dans[0] ?? ''),
                'company' => self::court($dans[1] ?? $apres[0] ?? null), 'location' => 'Côte d’Ivoire',
                'contract_type' => self::contrat($tout, null),
                'published_on' => self::date(self::entre($tout, '/Publié le\s*/u', '/\n|Expire/u')),
                'expires_on' => self::date(self::entre($tout, '/(?:Expire le|Limite\s*:)\s*/u', '/\n|emploi|stage/iu'))];
        }, array_filter($m, fn ($x) => trim(strip_tags($x[2])) !== '' && ! preg_match('/^\s*(voir|postuler)/iu', strip_tags($x[2]))));
    }

    private static function listeNovojob(string $html): array
    {
        // L'adresse porte parfois la ville : …/cote-d-ivoire/abidjan/136934-poste. Titre et lien viennent du même bouton « envoyer ».
        preg_match_all('#Annonce consultée sur Novojob\.com - ([^"]+?)&(?:amp;)?body=[^"]*?(https://www\.novojob\.com/cote-d-ivoire/offres-d-emploi/offre-d-emploi/cote-d-ivoire/(?:([a-z][a-z-]*)/)?\d+-[a-z0-9-]+)#su', $html, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => ['url' => $x[2], 'title' => self::titre(rawurldecode($x[1])),
            'location' => ($x[3] ?? '') !== '' ? mb_convert_case(str_replace('-', ' ', $x[3]), MB_CASE_TITLE).', Côte d’Ivoire' : 'Côte d’Ivoire'], $m);
    }

    private static function remotive(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['url'] ?? '', 'title' => self::titre($j['title'] ?? ''), 'company' => self::court($j['company_name'] ?? null), 'remote' => true,
            'location' => self::court($j['candidate_required_location'] ?? null) ?: 'Monde entier', 'salary' => self::court($j['salary'] ?? null),
            'contract_type' => self::contrat($j['job_type'] ?? ''), 'published_on' => substr($j['publication_date'] ?? '', 0, 10) ?: null,
            'description' => self::texte($j['description'] ?? '')], json_decode($json, true)['jobs'] ?? []);
    }

    private static function himalayas(string $json): array
    {
        return array_map(function ($j) {
            $lieux = array_map(fn ($l) => is_array($l) ? ($l['name'] ?? '') : (string) $l, $j['locationRestrictions'] ?? []);

            return ['url' => $j['guid'] ?? $j['applicationLink'] ?? '', 'title' => self::titre($j['title'] ?? ''), 'company' => self::court($j['companyName'] ?? null), 'remote' => true,
                'location' => self::court(implode(', ', array_slice(array_filter($lieux), 0, 6))) ?: 'Monde entier',
                'salary' => ! empty($j['minSalary']) ? number_format($j['minSalary'], 0, ',', ' ').(! empty($j['maxSalary']) ? ' à '.number_format($j['maxSalary'], 0, ',', ' ') : '').' '.($j['currency'] ?? '') : null,
                'contract_type' => self::contrat($j['employmentType'] ?? ''), 'published_on' => self::instant($j['pubDate'] ?? null), 'expires_on' => self::instant($j['expiryDate'] ?? null),
                'description' => self::texte($j['description'] ?? $j['excerpt'] ?? '')];
        }, json_decode($json, true)['jobs'] ?? []);
    }

    private static function wwr(string $xml): array
    {
        $rss = @simplexml_load_string($xml, options: LIBXML_NOCDATA | LIBXML_NONET);
        $offres = [];
        foreach ($rss->channel->item ?? [] as $i) {
            [$entreprise, $titre] = array_pad(explode(': ', (string) $i->title, 2), 2, null);
            $offres[] = ['url' => trim((string) $i->link), 'title' => self::titre($titre ?? $entreprise), 'company' => $titre ? self::court($entreprise) : null, 'remote' => true,
                'location' => self::court((string) $i->region) ?: 'Monde entier', 'contract_type' => self::contrat((string) $i->type),
                'published_on' => self::instant((string) $i->pubDate), 'expires_on' => self::instant((string) $i->expires_at), 'description' => self::texte((string) $i->description)];
        }

        return $offres;
    }

    /** HTML vers texte, en gardant les paragraphes et les puces. */
    public static function texte(string $html): string
    {
        $h = preg_replace(['#<(script|style|svg|noscript)\b.*?</\1>#si', '#<li\b[^>]*>#i', '#<br\s*/?>|</?(?:p|div|h[1-6]|ul|ol|tr|section|article|dt|dd|table|a|button|label)\b[^>]*>|</(?:span|li|td|strong|b)>(?=\s*<)#i'], [' ', "\n• ", "\n"], $html) ?? '';
        $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace(['/[ \t\x{00A0}\x{200B}\r]+/u', '/ ?\n ?/u', '/\n{3,}/', '/\n•\s*\n+/u'], [' ', "\n", "\n\n", "\n• "], $t) ?? '';

        return trim($t);
    }

    /** @return array<int, string> */
    private static function lignes(string $html): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", self::texte($html))), fn ($l) => $l !== '' && $l !== '•'));
    }

    private static function entre(string $t, string $debut, string $fin): ?string
    {
        if (! preg_match($debut, $t, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $reste = substr($t, $m[0][1] + strlen($m[0][0]));
        $x = trim(preg_split($fin, $reste, 2)[0]);

        return $x === '' ? null : $x;
    }

    private static function titre(string $t): string
    {
        return (string) mb_substr((string) self::court(self::texte($t)), 0, 190);
    }

    public static function court(?string $t): ?string
    {
        $t = trim(preg_replace(['/\s+/u', '/^[\s•]+|[\s•]+$/u'], [' ', ''], stripslashes((string) $t)));

        return $t === '' ? null : mb_substr($t, 0, 180);
    }

    /** « 30 déc. 2026 », « 24 Février 2027 », « 06/01/2027 » vers AAAA-MM-JJ. */
    public static function date(?string $t): ?string
    {
        $t = strtr(mb_strtolower((string) $t), ['é' => 'e', 'û' => 'u', 'è' => 'e']);
        if (preg_match('#(\d{1,2})/(\d{1,2})/(20\d\d)#', $t, $m)) {
            [$j, $mo, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/(\d{1,2})(?:er)?\s+([a-z]{3,})\.?\s+(20\d\d)/', $t, $m)) {
            [$j, $mo, $a] = [(int) $m[1], self::MOIS[substr($m[2], 0, 4)] ?? 0, (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $j, $a) ? sprintf('%04d-%02d-%02d', $a, $mo, $j) : null;
    }

    private static function instant(mixed $v): ?string
    {
        $n = is_numeric($v) ? (int) $v : (strtotime((string) $v) ?: 0);

        return $n > 0 ? gmdate('Y-m-d', $n > 20000000000 ? intdiv($n, 1000) : $n) : null;
    }

    /** Type de contrat reconnu par MY EVC (JobOffer::CONTRATS). */
    public static function contrat(string $t, ?string $defaut = null): ?string
    {
        foreach (['Stage' => '/\bstage\b|\bstagiaire|intern(ship)?\b/iu', 'Alternance' => '/alternance|apprenti/iu', 'Freelance' => '/freelance|contract\b|prestat|contractor/iu', 'CDD' => '/\bcdd\b|int[ée]rim|temporary|dur[ée]e d[ée]termin/iu',
            'CDI' => '/\bcdi\b|full[_\s-]?time|dur[ée]e ind[ée]termin/iu', 'Temps partiel' => '/part[_\s-]?time|temps partiel/iu', 'Bénévolat' => '/b[ée]n[ée]vol|volunteer/iu'] as $type => $re) {
            if (preg_match($re, $t)) {
                return $type;
            }
        }

        return $defaut;
    }

    private static function absolu(string $url, string $site): string
    {
        $url = html_entity_decode($url);

        return str_starts_with($url, 'http') ? $url : $site.'/'.ltrim($url, '/');
    }
}
