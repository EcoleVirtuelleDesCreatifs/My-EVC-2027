<?php

namespace App\Services\Radar;

use App\Models\JobLead;
use App\Models\JobRadarSource;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Passe sur les sites d'emploi, garde les nouveautés, les note et prévient l'équipe. */
class RadarJob
{
    private const DETAILS_MAX = 8;     // pages d'annonce ouvertes par passage : on reste discret

    /** Sites à relire maintenant, du plus ancien passage au plus récent. */
    public function dues(int $max = 4): array
    {
        $etats = JobRadarSource::all()->keyBy('cle');
        $reglages = Reglages::tout();
        $sources = Reglages::sources();
        $minutes = fn (string $k) => $sources[$k][5] === 'ci' ? $reglages['minutes_ci'] : $reglages['heures_monde'] * 60;

        return collect(array_keys($sources))
            ->filter(fn ($k) => in_array($sources[$k][5], $reglages['zones'], true) || $sources[$k][5] === 'monde' && in_array('teletravail', $reglages['zones'], true))
            ->filter(function ($k) use ($etats, $minutes) {
                $s = $etats->get($k);

                return ! $s || ($s->active && ! $s->pause_jusqua?->isFuture() && (! $s->passage_at || $s->passage_at->lte(now()->subMinutes($minutes($k)))));
            })
            ->sortBy(fn ($k) => [$sources[$k][5] === 'ci' ? 0 : 1, $etats->get($k)?->passage_at?->getTimestamp() ?? 0])->take($max)->values()->all();
    }

    /** @return array{etat:string, message:string, lues:int, nouvelles:int, utiles:int} */
    public function scanner(string $cle): array
    {
        [$nom, , $adresse, $format] = Reglages::sources()[$cle];
        $ajoute = ! isset(Lecteur::SOURCES[$cle]);
        $etat = JobRadarSource::firstOrNew(['cle' => $cle]);
        $r = ['etat' => 'ok', 'message' => '', 'lues' => 0, 'nouvelles' => 0, 'utiles' => 0];
        $pause = null;
        try {
            $rep = $ajoute ? app(SiteAjoute::class)->lire($adresse) : $this->lire($adresse);
            if ($ajoute && $rep && ! app(SiteAjoute::class)->autorise($adresse)) {
                $r = ['etat' => 'refus', 'message' => $nom.' n’autorise plus la lecture automatique.'] + $r;
                $pause = now()->addDay();
            } elseif (! $rep) {
                $r = ['etat' => 'erreur', 'message' => $nom.' ne répond pas. Nouvel essai au prochain passage.'] + $r;
            } elseif (! $rep->successful()) {
                $refus = in_array($rep->status(), [401, 403, 429], true);
                $r = ['etat' => $refus ? 'refus' : 'erreur', 'message' => $refus ? $nom.' refuse la lecture automatique pour le moment. Nouvel essai demain.' : $nom.' ne répond pas (code '.$rep->status().').'] + $r;
                $pause = $refus ? now()->addDay() : null;
            } else {
                $offres = Lecteur::liste($cle, $rep->body());
                foreach ($offres ? Lecteur::RUBRIQUES[$cle] ?? [] : [] as $rubrique) {
                    $this->souffler();
                    $page = rescue(fn () => $this->lire($rubrique), null, false);   // une rubrique absente n'arrête pas le passage
                    $offres = array_merge($offres, $page?->successful() ? Lecteur::liste($cle, $page->body()) : []);
                }
                $offres = array_values(collect($offres)->unique('url')->all());
                $r['lues'] = count($offres);
                if (! $offres) {
                    $r = ['etat' => 'erreur', 'message' => 'Aucune annonce reconnue : la page de '.$nom.' a peut-être changé.'] + $r;
                }
                [$r['nouvelles'], $r['utiles']] = $this->retenir($cle, $offres, in_array($format, ['html', 'page'], true));
            }
        } catch (\Throwable $e) {
            report($e);
            $r = ['etat' => 'erreur', 'message' => $nom.' n’a pas pu être lu. Nouvel essai au prochain passage.'] + $r;
        }
        $etat->fill(['etat' => $r['etat'], 'message' => $r['message'] ?: null, 'lues' => $r['lues'], 'nouvelles' => $r['nouvelles'], 'passage_at' => now(), 'pause_jusqua' => $pause])->save();

        return $r;
    }

    /** Annonce copiée depuis LinkedIn, Facebook, WhatsApp… par un membre de l'équipe. */
    public function ajouter(string $texte, ?string $url = null, ?string $titre = null): JobLead
    {
        $texte = Lecteur::texte(nl2br(e(trim($texte)), false));
        $lignes = array_values(array_filter(array_map('trim', explode("\n", $texte))));
        $url = trim((string) $url) ?: null;
        $hash = sha1($url ? $this->canonique($url) : 'texte:'.mb_strtolower($texte));
        if ($deja = JobLead::where('url_hash', $hash)->first()) {
            return $deja;
        }
        $cherche = fn (string $re) => preg_match($re, $texte, $m) ? Lecteur::court($m[1]) : null;
        $o = ['source' => $this->reseau((string) $url), 'url' => $url,
            'title' => mb_substr(trim((string) $titre) ?: ($cherche('/(?:poste|intitulé|recrut\w+|recherch\w+)\s*(?::|un\(?e?\)?)\s*([^\n.,]{4,90})/iu') ?? ltrim($lignes[0] ?? 'Offre à compléter', '•-– ')), 0, 190),
            'company' => $cherche('/(?:entreprise|société|structure|employeur)\s*:\s*([^\n]{2,90})/iu'),
            'location' => $cherche('/(?:lieu|localisation|ville|zone)\s*(?:du poste|de travail)?\s*:\s*([^\n]{2,90})/iu'),
            'salary' => $cherche('/(?:salaire|rémunération)\s*:\s*([^\n]{2,90})/iu'),
            'expires_on' => Lecteur::date($cherche('/(?:date limite|avant le|au plus tard|délai)[^\n\d]{0,40}([^\n]{6,30})/iu')),
            'contract_type' => Lecteur::contrat($texte), 'remote' => (bool) preg_match('/télétravail|remote|à distance/iu', $texte), 'description' => $texte];
        if ($o['remote'] && ! $o['location']) {
            $o['location'] = 'Monde entier';
        }
        $a = Analyste::analyser($o + ['manuel' => true]);

        return JobLead::create($this->colonnes($o, $a) + ['url_hash' => $hash, 'status' => 'gardee']);
    }

    /** @return array{0:int, 1:int} nouvelles annonces, dont utiles aux étudiants */
    private function retenir(string $cle, array $offres, bool $ouvrir): array
    {
        $hash = array_map(fn ($o) => sha1($this->canonique($o['url'])), $offres);
        $connues = JobLead::whereIn('url_hash', $hash)->pluck('url_hash')->flip();
        $nouvelles = $utiles = $ouvertes = 0;
        foreach ($offres as $i => $o) {
            if (isset($connues[$hash[$i]]) || (! empty($o['expires_on']) && $o['expires_on'] < now()->toDateString())) {
                continue;
            }
            $a = Analyste::analyser($o);
            if (! $a['score'] && ! ($ouvrir && Analyste::aVerifier($o['title']))) {
                continue;   // hors des métiers suivis : on ne garde rien
            }
            if ($this->dejaVue($this->empreinte($o))) {
                continue;   // même poste, même entreprise, déjà vu sur un autre site
            }
            if ($ouvrir) {
                if ($ouvertes >= self::DETAILS_MAX) {
                    continue;   // la suite au prochain passage
                }
                $ouvertes++;
                $page = rescue(fn () => isset(Lecteur::SOURCES[$cle]) ? $this->lire($o['url']) : app(SiteAjoute::class)->lire($o['url']), null, false);
                if ($page?->successful()) {
                    $o = Lecteur::detail($cle, $page->body()) + $o;   // la zone vient de la liste
                    $a = Analyste::analyser($o);
                }
                $this->souffler();
            }
            $double = $this->dejaVue($this->empreinte($o));   // l'entreprise n'est parfois connue qu'une fois la page ouverte
            JobLead::firstOrCreate(['url_hash' => $hash[$i]], $this->colonnes($o + ['source' => $cle], $a) + ['status' => $double ? 'doublon' : 'nouvelle']);
            if ($double || ! $a['score']) {
                continue;   // mémorisée pour ne pas la rouvrir, mais jamais montrée
            }
            $nouvelles++;
            $utiles += $a['score'] >= JobLead::seuil() ? 1 : 0;
        }

        return [$nouvelles, $utiles];
    }

    private function colonnes(array $o, array $a): array
    {
        return ['source' => $o['source'], 'url' => $o['url'] ? mb_substr($o['url'], 0, 700) : null, 'empreinte' => $this->empreinte($o), 'title' => $o['title'],
            'company' => $o['company'] ?? null, 'location' => $o['location'] ?? null, 'remote' => $o['remote'] ?? false, 'contract_type' => $o['contract_type'] ?? null,
            'salary' => $o['salary'] ?? null, 'description' => isset($o['description']) ? mb_strcut($o['description'], 0, 12000) : null,
            'published_on' => $o['published_on'] ?? null, 'expires_on' => $o['expires_on'] ?? null,
            'score' => $a['score'], 'formations' => $a['formations'], 'raisons' => $a['raisons'], 'alerte' => $a['alerte'] ? mb_substr($a['alerte'], 0, 250) : null];
    }

    /** Remet les annonces non triées à la note des règles actuelles. Ce que l'équipe a gardé, écarté ou transféré ne bouge pas. */
    public function renoter(): int
    {
        $n = 0;
        foreach (JobLead::where('status', 'nouvelle')->lazyById() as $l) {
            $a = Analyste::analyser(['title' => $l->title, 'description' => $l->description, 'location' => $l->location, 'remote' => $l->remote, 'contract_type' => $l->contract_type, 'zone' => Lecteur::zone($l->source, $l->location), 'published_on' => $l->published_on?->toDateString()]);
            $l->update(['score' => $a['score'], 'formations' => $a['formations'], 'raisons' => $a['raisons']]);
            $n++;
        }

        return $n;
    }

    private function dejaVue(?string $empreinte): bool
    {
        return $empreinte && JobLead::where('empreinte', $empreinte)->where('created_at', '>=', now()->subDays(45))->exists();
    }

    /** Petite pause entre deux pages d'un même site. */
    private function souffler(): void
    {
        if (! app()->runningUnitTests()) {
            usleep(400000);
        }
    }

    private function empreinte(array $o): ?string
    {
        return empty($o['company']) ? null : mb_substr(str($o['title'].' '.$o['company'])->slug()->value(), 0, 190);
    }

    private function canonique(string $url): string
    {
        return rtrim(strtolower(preg_replace('/[?#].*$/', '', $url)), '/');
    }

    private function reseau(string $url): string
    {
        $hote = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (['linkedin' => 'linkedin.', 'facebook' => 'facebook.', 'indeed' => 'indeed.', 'emploici' => 'emploi.ci', 'whatsapp' => 'whatsapp.'] as $k => $h) {
            if (str_contains($hote, $h)) {
                return $k;
            }
        }

        return 'manuel';
    }

    private function lire(string $url): Response
    {
        return Http::withUserAgent('RadarJobEVC/1.0 (+https://www.ecolevirtuelledescreatifs.com)')
            ->withHeaders(['Accept-Language' => 'fr'])->timeout(20)->connectTimeout(8)->get($url);
    }

    /** Prévient l'équipe sans e-mail, au plus une fois toutes les trois heures : l'alerte compte tout ce qui est arrivé depuis la précédente. */
    public function prevenir(int $utiles): void
    {
        if ($utiles < 1 || ! Reglages::get('alertes') || ! Cache::add('radar-job-avis', 1, now()->addHours(3))) {
            return;
        }
        $neuves = JobLead::aTrier()->where('created_at', '>=', Cache::get('radar-job-depuis', now()->subDay()))->orderByDesc('score');
        $n = max($utiles, (clone $neuves)->count());
        $exemples = $neuves->take(2)->pluck('title')->implode(', ');
        Cache::forever('radar-job-depuis', now());
        foreach (User::permission('admin.etudiants')->get() as $u) {
            rescue(fn () => $u->notify(new Avis('Radar Job : '.$n.' nouvelle'.($n > 1 ? 's' : '').' offre'.($n > 1 ? 's' : '').' à trier',
                $exemples.($n > 2 ? '…' : ''), route('admin.offres'), 'fa-satellite-dish', 'info')));
        }
    }
}
