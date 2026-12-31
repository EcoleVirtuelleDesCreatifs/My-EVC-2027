<?php

namespace App\Services\Radar;

/** Sites qui refusent la lecture automatique : on les ouvre en un clic, métier déjà rempli quand le site le permet. */
class Annuaire
{
    private const MOTS = ['DG' => ['infographiste', 'graphic designer'], 'CM' => ['community manager', 'social media manager'], 'GIA' => ['assistante de direction', 'executive assistant']];

    /** {fr} et {en} : mot recherché ; {ent} : mot anglais avec des tirets. */
    public const SITES = [
        'Côte d’Ivoire' => [
            'Emploi.ci' => 'https://www.emploi.ci/recherche-jobs-cote-ivoire/{fr}',
            'LinkedIn Côte d’Ivoire' => 'https://www.linkedin.com/jobs/search/?location=C%C3%B4te%20d%27Ivoire&f_TPR=r86400&keywords={fr}',
            'Facebook' => 'https://www.facebook.com/search/posts/?q=recrutement%20abidjan%20{fr}',
            'Agence Emploi Jeunes' => 'https://www.agenceemploijeunes.ci',
            'RMO Jobcenter' => 'https://www.rmo-jobcenter.com',
            'Option Carrière' => 'https://www.optioncarriere.ci/emploi?s={fr}',
            'Jooble' => 'https://ci.jooble.org/SearchResult?ukw={fr}',
        ],
        'Afrique' => [
            'EmploiSenegal' => 'https://www.emploisenegal.com/recherche-jobs-senegal/{fr}',
            'Emploi.cm' => 'https://www.emploi.cm/recherche-jobs-cameroun/{fr}',
            'Emploi.ma' => 'https://www.emploi.ma/recherche-jobs-maroc/{fr}',
            'EmploiBenin' => 'https://www.emploibenin.com',
            'EmploiTogo' => 'https://www.emploitogo.com',
            'EmploiMali' => 'https://www.emploimali.com',
            'EmploiBurkina' => 'https://www.emploiburkina.com',
            'Emploidakar' => 'https://www.emploidakar.com',
            'Senjob' => 'https://senjob.com',
            'ReKrute' => 'https://www.rekrute.com/offres.html?keyword={fr}',
            'Tanitjobs' => 'https://www.tanitjobs.com',
            'Keejob' => 'https://www.keejob.com/offres-emploi/?keywords={fr}',
            'Emploitic' => 'https://emploitic.com/offres-d-emploi?q={fr}',
            'Jobberman' => 'https://www.jobberman.com/jobs?q={en}',
            'BrighterMonday' => 'https://www.brightermonday.co.ke/jobs?q={en}',
            'Fuzu' => 'https://www.fuzu.com/job',
            'Hot Nigerian Jobs' => 'https://www.hotnigerianjobs.com',
            'PNet' => 'https://www.pnet.co.za/jobs/{ent}',
            'Careers24' => 'https://www.careers24.com/jobs/kw-{ent}/',
            'Wuzzuf' => 'https://wuzzuf.net/search/jobs/?q={en}',
            'Bayt' => 'https://www.bayt.com/en/international/jobs/{ent}-jobs/',
            'Africawork' => 'https://www.africawork.com',
            'Talent2Africa' => 'https://talent2africa.com',
        ],
        'Grands sites mondiaux' => [
            'LinkedIn télétravail' => 'https://www.linkedin.com/jobs/search/?f_WT=2&f_TPR=r86400&location=Worldwide&keywords={en}',
            'Google Jobs' => 'https://www.google.com/search?udm=8&q={fr}%20abidjan',
            'Indeed France' => 'https://fr.indeed.com/jobs?q={fr}',
            'Indeed' => 'https://www.indeed.com/jobs?q={en}&l=Remote',
            'Glassdoor' => 'https://www.glassdoor.com/Job/index.htm',
            'Monster' => 'https://www.monster.com/jobs/search?q={en}',
            'ZipRecruiter' => 'https://www.ziprecruiter.com/jobs-search?search={en}&location=Remote',
            'SimplyHired' => 'https://www.simplyhired.com/search?q={en}',
            'Adzuna' => 'https://www.adzuna.fr/search?q={fr}',
            'Welcome to the Jungle' => 'https://www.welcometothejungle.com/fr/jobs?query={fr}',
            'HelloWork' => 'https://www.hellowork.com/fr-fr/emploi/recherche.html?k={fr}',
            'France Travail' => 'https://candidat.francetravail.fr/offres/recherche?motsCles={fr}',
            'Cadremploi' => 'https://www.cadremploi.fr',
            'Guichet-Emplois Canada' => 'https://www.guichetemplois.gc.ca/jobsearch/rechercheemplois?searchstring={fr}',
            'Jobillico' => 'https://www.jobillico.com/recherche-emploi?skwd={fr}',
            'Jobboom' => 'https://www.jobboom.com',
            'EURES (Union européenne)' => 'https://europa.eu/eures/portal/jv-se/home',
            'jobs.ch' => 'https://www.jobs.ch/fr/offres-emplois/?term={fr}',
            'StepStone' => 'https://www.stepstone.be',
            'Reed' => 'https://www.reed.co.uk/jobs/{ent}-jobs',
            'Totaljobs' => 'https://www.totaljobs.com/jobs/{ent}',
            'SEEK' => 'https://www.seek.com.au/{ent}-jobs',
        ],
        'Télétravail' => [
            'FlexJobs' => 'https://www.flexjobs.com/search?searchkeyword={en}',
            'Remote.co' => 'https://remote.co/remote-jobs/',
            'JustRemote' => 'https://justremote.co',
            'Wellfound' => 'https://wellfound.com/remote',
            'DailyRemote' => 'https://dailyremote.com/?search={en}',
            'Dynamite Jobs' => 'https://dynamitejobs.com',
            'Jobgether' => 'https://jobgether.com',
            'Jobspresso' => 'https://jobspresso.co',
            'Skip The Drive' => 'https://www.skipthedrive.com',
            'Startup.jobs' => 'https://startup.jobs/?q={en}',
            'Hiring Cafe' => 'https://hiring.cafe',
        ],
        'Design et création' => [
            'Behance' => 'https://www.behance.net/joblist?search={en}',
            'Creativepool' => 'https://creativepool.com/jobs',
            'The Dots' => 'https://the-dots.com/jobs',
            'AIGA Design Jobs' => 'https://designjobs.aiga.org',
            'If You Could' => 'https://ifyoucouldjobs.com',
            'Krop' => 'https://www.krop.com/creative-jobs/',
            'ArtStation' => 'https://www.artstation.com/jobs',
            'Profilculture' => 'https://www.profilculture.com',
            'ProBlogger' => 'https://problogger.com/jobs/',
        ],
        'Missions freelance' => [
            'Upwork' => 'https://www.upwork.com/nx/search/jobs/?q={en}',
            'Fiverr' => 'https://www.fiverr.com',
            'Malt' => 'https://www.malt.fr',
            'ComeUp' => 'https://comeup.com',
            'PeoplePerHour' => 'https://www.peopleperhour.com/freelance-jobs',
            'Guru' => 'https://www.guru.com/d/jobs/',
            '99designs' => 'https://99designs.com',
            'DesignCrowd' => 'https://www.designcrowd.com/jobs',
            'Contra' => 'https://contra.com',
            'Toptal' => 'https://www.toptal.com',
            '404Works' => 'https://www.404works.com/fr/projects',
            'Freelance.com' => 'https://www.freelance.com',
            'OnlineJobs.ph' => 'https://www.onlinejobs.ph/jobseekers/jobsearch',
            'Truelancer' => 'https://www.truelancer.com/freelance-jobs',
        ],
        'ONG et organisations internationales' => [
            'Carrières des Nations unies' => 'https://careers.un.org',
            'ReliefWeb' => 'https://reliefweb.int/jobs?search={en}',
            'UNjobs' => 'https://unjobs.org',
            'UNICEF' => 'https://jobs.unicef.org',
            'Impactpool' => 'https://www.impactpool.org',
            'Devex' => 'https://www.devex.com/jobs',
            'Idealist' => 'https://www.idealist.org/en/jobs?q={en}',
            'Coordination SUD' => 'https://www.coordinationsud.org/espace-emploi/',
            'Banque africaine de développement' => 'https://www.afdb.org/en/about-us/careers',
        ],
    ];

    /** @return array<string, array<string, string>> */
    public static function liens(string $metier): array
    {
        $mot = Reglages::metiers()[$metier]['mots'][0] ?? null;
        [$fr, $en] = self::MOTS[$metier] ?? ($mot ? [$mot, $mot] : self::MOTS['DG']);
        $miens = collect(Reglages::get('sites'))->where('type', 'lien')->pluck('url', 'nom')->all();
        $mots = ['{fr}' => rawurlencode($fr), '{en}' => rawurlencode($en), '{ent}' => str_replace(' ', '-', $en)];

        return array_map(fn ($sites) => array_map(fn ($u) => strtr($u, $mots), $sites), ($miens ? ['Sites ajoutés par l’équipe' => $miens] : []) + self::SITES);
    }
}
