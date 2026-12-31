<?php

namespace App\Services\Radar;

/**
 * Lit les pages publiques des sites d'emploi suivis par le Radar Job EVC.
 * Aucun accès réseau ici : du texte entre, des offres normalisées sortent.
 * LinkedIn, Facebook et emploi.ci refusent les robots : leurs annonces s'ajoutent à la main (« Coller une annonce »).
 */
class Lecteur
{
    /** clé => [nom, pays ou secteur, adresse, format, lecteur, zone]. Que des sites qui acceptent la lecture automatique. */
    public const SOURCES = [
        'goafrica' => ['Go Africa Online', 'Côte d’Ivoire', 'https://www.goafricaonline.com/ci/emploi', 'html', 'goafrica', 'ci'],
        'educarriere' => ['Educarriere', 'Côte d’Ivoire', 'https://emploi.educarriere.ci/', 'html', 'educarriere', 'ci'],
        'novojob' => ['Novojob', 'Côte d’Ivoire', 'https://www.novojob.com/cote-d-ivoire/offres-d-emploi', 'html', 'novojob', 'ci'],
        'projobivoire' => ['Projobivoire', 'Côte d’Ivoire', 'https://projobivoire.com/feed/', 'rss', 'rss', 'ci'],
        'goafrica_bf' => ['Go Africa Burkina Faso', 'Burkina Faso', 'https://www.goafricaonline.com/bf/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_sn' => ['Go Africa Sénégal', 'Sénégal', 'https://www.goafricaonline.com/sn/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_ml' => ['Go Africa Mali', 'Mali', 'https://www.goafricaonline.com/ml/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_bj' => ['Go Africa Bénin', 'Bénin', 'https://www.goafricaonline.com/bj/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_tg' => ['Go Africa Togo', 'Togo', 'https://www.goafricaonline.com/tg/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_cm' => ['Go Africa Cameroun', 'Cameroun', 'https://www.goafricaonline.com/cm/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_gn' => ['Go Africa Guinée', 'Guinée', 'https://www.goafricaonline.com/gn/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_ga' => ['Go Africa Gabon', 'Gabon', 'https://www.goafricaonline.com/ga/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_cg' => ['Go Africa Congo', 'Congo', 'https://www.goafricaonline.com/cg/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_cd' => ['Go Africa RD Congo', 'RD Congo', 'https://www.goafricaonline.com/cd/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_ne' => ['Go Africa Niger', 'Niger', 'https://www.goafricaonline.com/ne/emploi', 'html', 'goafrica', 'afrique'],
        'goafrica_mg' => ['Go Africa Madagascar', 'Madagascar', 'https://www.goafricaonline.com/mg/emploi', 'html', 'goafrica', 'afrique'],
        'myjobmag_ng' => ['MyJobMag Nigeria', 'Nigeria', 'https://www.myjobmag.com/jobsxml.xml', 'rss', 'rss', 'anglophone'],
        'myjobmag_ke' => ['MyJobMag Kenya', 'Kenya', 'https://www.myjobmag.co.ke/jobsxml.xml', 'rss', 'rss', 'anglophone'],
        'myjobmag_za' => ['MyJobMag South Africa', 'Afrique du Sud', 'https://www.myjobmag.co.za/jobsxml.xml', 'rss', 'rss', 'anglophone'],
        'myjobmag_gh' => ['MyJobMag Ghana', 'Ghana', 'https://www.myjobmagghana.com/jobsxml.xml', 'rss', 'rss', 'anglophone'],
        'jobweb_ke' => ['JobWeb Kenya', 'Kenya', 'https://jobwebkenya.com/feed/', 'rss', 'rss', 'anglophone'],
        'jobweb_gh' => ['JobWeb Ghana', 'Ghana', 'https://jobwebghana.com/feed/', 'rss', 'rss', 'anglophone'],
        'jobweb_ug' => ['JobWeb Uganda', 'Ouganda', 'https://jobwebuganda.com/feed/', 'rss', 'rss', 'anglophone'],
        'jobweb_tz' => ['JobWeb Tanzania', 'Tanzanie', 'https://jobwebtanzania.com/feed/', 'rss', 'rss', 'anglophone'],
        'jobweb_zm' => ['JobWeb Zambia', 'Zambie', 'https://jobwebzambia.com/feed/', 'rss', 'rss', 'anglophone'],
        'jobweb_rw' => ['JobWeb Rwanda', 'Rwanda', 'https://jobwebrwanda.com/feed/', 'rss', 'rss', 'anglophone'],
        'ugandanjobline' => ['The Ugandan Jobline', 'Ouganda', 'https://theugandanjobline.com/feed', 'rss', 'rss', 'anglophone'],
        'ngojobs' => ['NGO Jobs in Africa', 'Afrique', 'https://www.ngojobsinafrica.com/feed/', 'rss', 'rss', 'anglophone'],
        'remotive' => ['Remotive', 'Télétravail', 'https://remotive.com/remote-jobs/feed', 'rss', 'rss', 'teletravail'],
        'himalayas' => ['Himalayas', 'Télétravail', 'https://himalayas.app/jobs/api?limit=100', 'json', 'himalayas', 'teletravail'],
        'wwr' => ['We Work Remotely', 'Télétravail', 'https://weworkremotely.com/categories/remote-design-jobs.rss', 'rss', 'wwr', 'teletravail'],
        'remoteok' => ['Remote OK', 'Télétravail', 'https://remoteok.com/api', 'json', 'remoteok', 'teletravail'],
        'jobicy' => ['Jobicy', 'Télétravail', 'https://jobicy.com/api/v2/remote-jobs?count=50&industry=design-multimedia', 'json', 'jobicy', 'teletravail'],
        'workingnomads' => ['Working Nomads', 'Télétravail', 'https://www.workingnomads.com/api/exposed_jobs/', 'json', 'workingnomads', 'teletravail'],
        'rwfa' => ['Real Work From Anywhere', 'Télétravail', 'https://www.realworkfromanywhere.com/rss.xml', 'rss', 'rss', 'teletravail'],
        'nodesk' => ['NoDesk', 'Télétravail', 'https://nodesk.co/remote-jobs/index.xml', 'rss', 'rss', 'teletravail'],
        'workew' => ['Workew', 'Télétravail', 'https://workew.com/?feed=job_feed', 'rss', 'rss', 'teletravail'],
        'remotefirst' => ['Remote First Jobs', 'Télétravail', 'https://remotefirstjobs.com/rss/jobs.rss', 'rss', 'rss', 'teletravail'],
        'dribbble' => ['Dribbble Jobs', 'Design, monde', 'https://dribbble.com/jobs.rss', 'rss', 'rss', 'monde'],
        'authenticjobs' => ['Authentic Jobs', 'Design, monde', 'https://authenticjobs.com/?feed=job_feed', 'rss', 'rss', 'monde'],
        'coroflot' => ['Coroflot', 'Design, monde', 'https://www.coroflot.com/jobs/rss', 'rss', 'rss', 'monde'],
        'superside' => ['Superside', 'Design, monde', 'https://api.lever.co/v0/postings/superside?mode=json', 'json', 'lever', 'monde'],
        'arbeitnow' => ['Arbeitnow', 'Europe', 'https://www.arbeitnow.com/api/job-board-api', 'json', 'arbeitnow', 'monde'],
        'codeur' => ['Codeur.com', 'Missions freelance', 'https://www.codeur.com/projects.rss', 'rss', 'rss', 'freelance'],
        'freelancer' => ['Freelancer.com', 'Missions freelance', 'https://www.freelancer.com/rss.xml', 'rss', 'rss', 'freelance'],
    ];

    public const ZONES = ['ci' => 'Côte d’Ivoire', 'afrique' => 'Afrique francophone', 'anglophone' => 'Afrique anglophone', 'teletravail' => 'Télétravail', 'freelance' => 'Missions freelance', 'monde' => 'Reste du monde'];

    private const AFRIQUE = '/afri|b[ée]nin|burkina|s[ée]n[ée]gal|\bmali\b|togo|cam[ée]r|guin|gabon|congo|niger|madagascar|tchad|chad|maroc|morocco|tunis|alg[ée]ri|ghana|kenya|rwanda|ouganda|uganda|tanzan|zamb|ethiop|mauritan/iu';

    /** Rubriques des mêmes sites consacrées à nos métiers, lues en plus de la page principale. */
    public const RUBRIQUES = [
        'goafrica' => ['https://www.goafricaonline.com/ci/emploi?page=2', 'https://www.goafricaonline.com/ci/emploi?page=3'],
        'novojob' => ['https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offres-par-fonction/349-assistanat-secretariat', 'https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offres-par-fonction/362-marketing-communication'],
        'himalayas' => ['https://himalayas.app/jobs/api/search?q=graphic+designer&worldwide=true', 'https://himalayas.app/jobs/api/search?q=social+media+manager&worldwide=true', 'https://himalayas.app/jobs/api/search?q=executive+assistant&worldwide=true'],
        'jobicy' => ['https://jobicy.com/api/v2/remote-jobs?count=50&industry=smm', 'https://jobicy.com/api/v2/remote-jobs?count=50&industry=admin-support'],
        'wwr' => ['https://weworkremotely.com/categories/remote-sales-and-marketing-jobs.rss', 'https://weworkremotely.com/categories/all-other-remote-jobs.rss'],
    ];

    private const MOIS = ['janv' => 1, 'fevr' => 2, 'mars' => 3, 'avri' => 4, 'mai' => 5, 'juin' => 6, 'juil' => 7, 'aout' => 8, 'sept' => 9, 'octo' => 10, 'nove' => 11, 'dece' => 12];

    /** @return array<int, array<string, mixed>> */
    public static function liste(string $source, string $corps): array
    {
        [, $pays, $adresse, , $lecteur, $zone] = self::SOURCES[$source] ?? Reglages::sources()[$source];
        if ($lecteur === 'page' || ! isset(self::SOURCES[$source])) {
            return self::brut($lecteur, $adresse, $corps, $zone);
        }
        $offres = match ($lecteur) {
            'goafrica' => self::listeGoAfrica($corps, $pays),
            'educarriere' => self::listeEducarriere($corps),
            'novojob' => self::listeNovojob($corps),
            'rss' => self::rss($corps, $zone, $pays),
            default => self::{$lecteur}($corps),
        };
        $uniques = [];
        foreach ($offres as $o) {
            if (($o['title'] ?? '') !== '' && str_starts_with($o['url'] ?? '', 'https://')) {
                $uniques[$o['url']] ??= $o + ['zone' => self::zone($source, $o['location'] ?? null)];
            }
        }

        return array_values($uniques);
    }

    /** Site ajouté dans les réglages : flux RSS, ou page dont on relève les liens qui ressemblent à des annonces. */
    public static function brut(string $type, string $url, string $corps, string $zone): array
    {
        $pays = ['ci' => 'Côte d’Ivoire', 'freelance' => 'Monde entier'][$zone] ?? '';
        $offres = $type === 'rss' ? self::rss($corps, $zone, $pays) : self::page($corps, $url, $zone, $pays);
        $uniques = [];
        foreach ($offres as $o) {
            if (($o['title'] ?? '') !== '' && str_starts_with($o['url'] ?? '', 'https://')) {
                $uniques[$o['url']] ??= $o + ['zone' => $zone];
            }
        }

        return array_values($uniques);
    }

    private static function page(string $html, string $url, string $zone, string $pays): array
    {
        $html = preg_replace('#<(script|style|nav|header|footer|svg)\b.*?</\1>#si', ' ', $html) ?? '';
        preg_match_all('#<a\b[^>]*href=["\']([^"\'\#][^"\']*)["\'][^>]*>(.*?)</a>#si', $html, $m, PREG_SET_ORDER);
        $hote = parse_url($url, PHP_URL_HOST);
        $loin = in_array($zone, ['teletravail', 'freelance'], true);
        $r = [];
        foreach (array_slice($m, 0, 1500) as $x) {
            $lien = self::adresse(html_entity_decode($x[1]), $url);
            $titre = self::titre(self::lignes($x[2])[0] ?? '');
            // Une annonce a sa propre page, sur le même site, avec un titre de plusieurs mots ou un numéro dans l'adresse
            if (parse_url($lien, PHP_URL_HOST) !== $hote || strlen(trim((string) parse_url($lien, PHP_URL_PATH), '/')) < 8 || mb_strlen($titre) < 8 || mb_strlen($titre) > 160
                || (! preg_match('/\d{3,}/', $lien) && substr_count(basename((string) parse_url($lien, PHP_URL_PATH)), '-') < 2)) {
                continue;
            }
            $r[] = ['url' => $lien, 'title' => $titre, 'remote' => $loin || self::distance($titre), 'location' => $pays ?: null, 'contract_type' => $zone === 'freelance' ? 'Freelance' : self::contrat($titre)];
        }

        return $r;
    }

    /** Adresse complète d'un lien trouvé dans une page. */
    public static function adresse(string $lien, string $page): string
    {
        $u = parse_url($page);
        $site = $u['scheme'].'://'.$u['host'];

        return match (true) {
            (bool) preg_match('#^https?://#i', $lien) => $lien,
            str_starts_with($lien, '//') => 'https:'.$lien,
            str_starts_with($lien, '/') => $site.$lien,
            str_starts_with($lien, '?') => $site.($u['path'] ?? '/').$lien,
            default => $site.rtrim(preg_replace('#[^/]*$#', '', $u['path'] ?? '/'), '/').'/'.$lien,
        };
    }

    /** Où se passe le travail : zone du site, ou Afrique et Côte d'Ivoire quand un site mondial le précise. */
    public static function zone(string $source, ?string $lieu): string
    {
        $zone = (self::SOURCES[$source] ?? Reglages::sources()[$source] ?? [])[5] ?? 'ci';
        if ($zone === 'monde' && $lieu) {
            return preg_match('/ivoir|ivory/iu', $lieu) ? 'ci' : (preg_match(self::AFRIQUE, $lieu) ? 'afrique' : 'monde');
        }

        return $zone;
    }

    /** Complète une offre avec sa page de détail (sites en HTML). */
    public static function detail(string $source, string $html): array
    {
        $t = self::texte($html);

        return array_filter(match (self::SOURCES[$source][4] ?? '') {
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
            // Site ajouté : le texte de la page, sans découpage fin
            '' => ['description' => mb_substr((string) self::entre($t, '/\A/u', '/Offres similaires|Annonces similaires|Partager (?:cette|sur)|Laisser un commentaire/u'), 0, 6000), 'contract_type' => self::contrat(mb_substr($t, 0, 3000)), 'expires_on' => self::date(self::entre($t, '/(?:date limite|limite de dépôt|avant le|expire le)[^\d\n]{0,40}/iu', '/\n/u'))],
            default => [],
        });
    }

    private static function listeGoAfrica(string $html, string $pays): array
    {
        preg_match_all('#<a[^>]+href="([^"]*/[a-z]{2}/emploi/job-[^"]+)"[^>]*>(.*?)</a>(.*?)(?=<a[^>]+href="[^"]*/[a-z]{2}/emploi/job-|\z)#si', $html, $m, PREG_SET_ORDER);

        return array_map(function ($x) use ($pays) {
            $lignes = self::lignes(mb_strcut($x[3], 0, 6000));
            $i = array_find_key($lignes, fn ($l) => str_starts_with($l, 'Posté le')) ?? -1;
            $suite = array_values(array_filter(array_slice($lignes, $i + 1), fn ($l) => ! preg_match('/^(placeholder gao|premium)$/i', $l)));

            return ['url' => self::absolu($x[1], 'https://www.goafricaonline.com'), 'title' => self::titre($x[2]), 'company' => self::court($suite[0] ?? null),
                'location' => $pays, 'published_on' => $i >= 0 ? self::date($lignes[$i]) : null];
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

    private static function remoteok(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['url'] ?? '', 'title' => self::titre($j['position'] ?? ''), 'company' => self::court($j['company'] ?? null), 'remote' => true, 'location' => self::court($j['location'] ?? null),
            'salary' => ! empty($j['salary_min']) ? number_format((int) $j['salary_min'], 0, ',', ' ').' à '.number_format((int) ($j['salary_max'] ?? $j['salary_min']), 0, ',', ' ').' USD par an' : null,
            'contract_type' => self::contrat(implode(' ', (array) ($j['tags'] ?? []))), 'published_on' => self::instant($j['epoch'] ?? $j['date'] ?? null), 'description' => self::texte($j['description'] ?? '')], self::lignesJson($json));
    }

    private static function jobicy(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['url'] ?? '', 'title' => self::titre($j['jobTitle'] ?? ''), 'company' => self::court(self::texte($j['companyName'] ?? '')), 'remote' => true, 'location' => self::court($j['jobGeo'] ?? null),
            'contract_type' => self::contrat(implode(' ', (array) ($j['jobType'] ?? []))), 'published_on' => self::instant($j['pubDate'] ?? null), 'description' => self::texte($j['jobDescription'] ?? $j['jobExcerpt'] ?? '')], self::lignesJson($json, 'jobs'));
    }

    private static function workingnomads(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['url'] ?? '', 'title' => self::titre($j['title'] ?? ''), 'company' => self::court($j['company_name'] ?? null), 'remote' => true, 'location' => self::court($j['location'] ?? null),
            'published_on' => self::instant($j['pub_date'] ?? null), 'description' => self::texte($j['description'] ?? '')], self::lignesJson($json));
    }

    private static function arbeitnow(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['url'] ?? '', 'title' => self::titre($j['title'] ?? ''), 'company' => self::court($j['company_name'] ?? null), 'remote' => (bool) ($j['remote'] ?? false), 'location' => self::court(($j['location'] ?? '').', Allemagne'),
            'contract_type' => self::contrat(implode(' ', (array) ($j['job_types'] ?? []))), 'published_on' => self::instant($j['created_at'] ?? null), 'description' => self::texte($j['description'] ?? '')], self::lignesJson($json, 'data'));
    }

    private static function lever(string $json): array
    {
        return array_map(fn ($j) => ['url' => $j['hostedUrl'] ?? '', 'title' => self::titre($j['text'] ?? ''), 'company' => 'Superside', 'remote' => ($j['workplaceType'] ?? '') === 'remote' || self::distance($j['categories']['location'] ?? ''),
            'location' => self::court($j['categories']['location'] ?? null), 'contract_type' => self::contrat($j['categories']['commitment'] ?? ''), 'published_on' => self::instant($j['createdAt'] ?? null),
            'description' => trim(($j['descriptionPlain'] ?? '')."\n".implode("\n", array_map(fn ($l) => ($l['text'] ?? '')."\n".self::texte($l['content'] ?? ''), $j['lists'] ?? [])))], self::lignesJson($json));
    }

    /** @return array<int, array<string, mixed>> */
    private static function lignesJson(string $json, ?string $cle = null): array
    {
        $j = json_decode($json, true);

        return array_values(array_filter((array) ($cle ? $j[$cle] ?? [] : $j), 'is_array'));
    }

    private static function distance(string $t): bool
    {
        return (bool) preg_match('/remote|anywhere|t[ée]l[ée]travail|[àa] distance|worldwide/iu', $t);
    }

    /** Flux RSS courant : « Poste at Entreprise », balises job_listing de WordPress, ou simple titre. */
    private static function rss(string $xml, string $zone, string $pays): array
    {
        $rss = @simplexml_load_string(trim($xml), options: LIBXML_NOCDATA | LIBXML_NONET)
            ?: @simplexml_load_string(preg_replace('/&(?!#?\w+;)/', '&amp;', trim($xml)), options: LIBXML_NOCDATA | LIBXML_NONET);   // « & » oubliés par certains sites
        $offres = [];
        foreach ($rss->channel->item ?? [] as $i) {
            $jl = @$i->children('job_listing', true);
            $corps = self::texte(html_entity_decode((string) ($i->children('content', true)->encoded ?? '') ?: (string) $i->description, ENT_QUOTES | ENT_HTML5));
            $titre = self::titre(html_entity_decode((string) $i->title, ENT_QUOTES | ENT_HTML5));
            $entreprise = self::court((string) ($jl->company ?? '')) ?? self::court((string) $i->company);
            if (! $entreprise && preg_match('/^(.{2,80}?) is (?:hiring for a position of|seeking an?)\s+(.{3,})$/iu', $titre, $m)) {
                [$titre, $entreprise] = [trim($m[2]), self::court($m[1])];
            }
            if (! $entreprise && $zone !== 'freelance' && preg_match('/^(.{3,}?)(?:\s+(?:at|chez)\s+(?:the\s+)?|\s+Jobs?\s+[–-]\s+)(.{2,})$/iu', $titre, $m)) {
                [$titre, $entreprise] = [trim($m[1]), self::court($m[2])];
            }
            $lieu = self::court((string) ($jl->location ?? '')) ?? self::court((string) $i->location) ?? (preg_match('/(?:Countr(?:y|ies)|Location|Lieu)\s*:\s*([^\n]{2,80})/iu', $corps, $m) ? self::court($m[1]) : null);
            $loin = in_array($zone, ['teletravail', 'freelance'], true) || self::distance($titre.' '.$lieu);
            $offres[] = ['url' => trim((string) $i->link), 'title' => $titre, 'company' => $entreprise, 'remote' => $loin,
                'location' => $zone === 'freelance' ? 'Monde entier' : ($lieu ?? ($loin || $zone === 'monde' ? null : $pays)),
                'contract_type' => $zone === 'freelance' ? 'Freelance' : self::contrat((string) ($jl->job_type ?? '').' '.$titre), 'published_on' => self::instant((string) $i->pubDate), 'description' => $corps];
        }

        return $offres;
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
