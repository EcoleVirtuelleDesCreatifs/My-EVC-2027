<?php

namespace App\Services\Radar;

use App\Support\TexteRiche;

/** Note une offre pour les étudiants de l'EVC : métier, lieu, niveau, fraîcheur, signes d'arnaque. Règles lisibles, sans service payant. */
class Analyste
{
    /** Les trois familles suivies par le radar, dans les mots de l'école. */
    public const FAMILLES = ['DG' => 'Design graphique et infographie', 'CM' => 'Community management et social media', 'GIA' => 'Assistanat de direction et secrétariat'];

    /**
     * Par famille : métier reconnu dans le titre, compétences citées dans le texte,
     * puis titres voisins acceptés seulement si le texte cite au moins une de ces compétences.
     */
    public const METIERS = [
        'DG' => ['/infograph|graphist|graphisme|graphic (design|artist)|design(er|euse)? graphique|(visual|brand|print|layout|packaging|presentation|creative) design|maquettist|\bpao\b|direct(eur|rice) artistique|art director|illustrat(eur|rice|or)\b/iu',
            '/photoshop|illustrator|indesign|figma|canva|adobe|identit[ée] visuelle|charte graphique|affiche|flyer/iu',
            '/^(designer|cr[ée]atif|cr[ée]ative)\b/iu'],
        'CM' => ['/communit(y|ies) manag|gestionnaire de communaut|social media|social content|r[ée]seaux sociaux|m[ée]dias sociaux|communication (digitale|num[ée]rique)|digital communication|cr[ée]at(eur|rice) de contenu/iu',
            '/facebook|instagram|tiktok|linkedin|r[ée]seaux sociaux|social media|calendrier [ée]ditorial|cr[ée]ation de contenu|community manag/iu',
            '/(charg|responsable|assistant|stagiaire|officer).{0,25}communication|communication officer|content (creator|manager)|marketing (digital|num[ée]rique)|digital marketing/iu'],
        'GIA' => ['/secr[ée]taire(?! g[ée]n[ée]ral)|secr[ée]tariat|assistan(t|te|t\(e\)|t[·.-]e)\s+(de |du |[àa] la )?(direct|dg\b|pdg\b|administrati|bureau)|attach[ée]e?(\(e\))? de direction|(executive|administrative|office|virtual|personal) assistant|office manager/iu',
            '/\bword\b|\bexcel\b|powerpoint|pack office|microsoft office|bureautique|google workspace|courrier|agenda|calendar management|prise de rendez-vous/iu',
            null],
    ];

    /** @return array{score:int, formations:array<int,string>, raisons:array<int,string>, alerte:?string} */
    public static function analyser(array $o): array
    {
        $titre = (string) ($o['title'] ?? '');
        $texte = (string) ($o['description'] ?? '');
        $points = 0;
        $formations = $raisons = [];
        $r = Reglages::tout();
        $manuel = $o['manuel'] ?? false;   // annonce collée par l'équipe : jamais filtrée
        $ecart = fn (string $raison) => ['score' => 0, 'formations' => [], 'raisons' => [$raison], 'alerte' => self::alerte($texte)];
        if (! $manuel && $r['exclus'] && preg_match(Reglages::motif($r['exclus']), $titre, $x)) {
            return $ecart('Mot exclu dans les réglages : '.trim($x[0]));
        }
        if (! $manuel && $r['contrats'] && ($o['contract_type'] ?? null) && ! in_array($o['contract_type'], $r['contrats'], true)) {
            return $ecart('Type de contrat non retenu : '.$o['contract_type']);
        }
        $zoneLue = ($o['remote'] ?? false) && ($o['zone'] ?? '') !== 'freelance' ? 'teletravail' : ($o['zone'] ?? 'ci');
        if (! $manuel && ! in_array($zoneLue, $r['zones'], true)) {
            return $ecart('Zone non suivie : '.(Lecteur::ZONES[$zoneLue] ?? $zoneLue));
        }
        foreach (Reglages::metiers() as $code => ['metier' => $metier, 'outils' => $outils, 'voisin' => $voisin]) {
            $n = preg_match_all($outils, $texte, $m) ? count(array_unique(array_map('mb_strtolower', $m[0]))) : 0;
            if (preg_match($metier, $titre, $x)) {
                $formations[] = $code;
                $points = max($points, 55 + min(15, $n * 5));
                $raisons[] = 'Le titre correspond au métier ('.trim($x[0]).')';
            } elseif ($voisin && $n && preg_match($voisin, $titre, $x)) {
                $formations[] = $code;
                $points = max($points, 48 + min(15, $n * 5));
                $raisons[] = 'Poste proche du métier ('.trim($x[0]).'), confirmé par le texte';
            }
            if ($n && in_array($code, $formations, true)) {
                $raisons[] = 'Compétences enseignées : '.implode(', ', array_slice(array_unique(array_map('mb_strtolower', $m[0])), 0, 4));
            }
        }
        if (! $formations) {
            return ['score' => 0, 'formations' => [], 'raisons' => ['Hors des métiers suivis'], 'alerte' => self::alerte($texte)];
        }

        // Un métier ajouté peut être relié à une formation : ses étudiants sont proposés au transfert
        $formations = array_values(array_unique(array_filter([...$formations, ...array_map(fn ($c) => Reglages::metiers()[$c]['formation'], $formations)])));
        $lieu = (string) ($o['location'] ?? '');
        $zone = $o['zone'] ?? 'ci';
        if (! ($o['remote'] ?? false) && in_array($zone, ['afrique', 'anglophone'], true)) {
            $points -= $zone === 'anglophone' ? 5 : 0;
            $raisons[] = 'Poste sur place hors de Côte d’Ivoire'.($lieu ? ' : '.$lieu : '');
        } elseif (! ($o['remote'] ?? false) && $zone !== 'ci') {
            $points -= 45;
            $raisons[] = 'Poste sur place, loin d’ici'.($lieu ? ' : '.$lieu : '');
        } elseif (! ($o['remote'] ?? false)) {
            $points += 12;
            $raisons[] = 'Poste en Côte d’Ivoire';
        } elseif (preg_match('/^[\W\d]*(remote|full(y)? remote|flexible|distributed)?\W*$/iu', $lieu)) {
            $points += 2;
            $raisons[] = 'Télétravail : vérifiez les pays acceptés';
        } elseif (preg_match('/monde|world|anywhere|global|afri|emea|ivoir|ivory/iu', $lieu)) {
            $points += 10;
            $raisons[] = 'Télétravail ouvert depuis l’Afrique';
        } else {
            $points -= 45;
            $raisons[] = 'Télétravail réservé à : '.$lieu;
        }
        $tout = $titre.' '.$texte;
        if (preg_match('/\bstage\b|stagiaire|junior|d[ée]butant|entry.level|intern\b|sans exp[ée]rience|- de 2 ans/iu', $tout)) {
            $points += 10;
            $raisons[] = 'Accessible à un débutant';
        }
        if (preg_match('/\b(senior|lead|head of|principal|staff|director)\b|chef de service/iu', $titre)) {
            $points -= 20;
            $raisons[] = 'Poste de niveau confirmé';
        }
        if (preg_match('/(?:au moins|minimum(?: de)?|\+ de|at least)?\s*(\d{1,2})\s*\+?\s*(?:ans|ann[ée]es|years)(?:[^.\n]{0,20})(?:exp[ée]rience|experience)/iu', $texte, $e) && (int) $e[1] >= 4 && (int) $e[1] <= 25) {
            $points -= 15;
            $raisons[] = 'Demande '.$e[1].' ans d’expérience';
        }
        $age = ! empty($o['published_on']) ? (strtotime(gmdate('Y-m-d')) - strtotime($o['published_on'])) / 86400 : null;
        if ($age !== null && $age <= 2) {
            $points += 8;
            $raisons[] = 'Publiée il y a moins de 3 jours';
        } elseif ($age !== null && $age > 30) {
            $points -= 15;
            $raisons[] = 'Publiée il y a plus d’un mois';
        }
        $alerte = self::alerte($texte);

        return ['score' => (int) max(1, min(100, $points - ($alerte ? 30 : 0))), 'formations' => $formations, 'raisons' => array_values(array_unique($raisons)), 'alerte' => $alerte];
    }

    /** Titre voisin d'un de nos métiers : il faut lire l'annonce pour savoir. */
    public static function aVerifier(string $titre): bool
    {
        return (bool) array_filter(Reglages::metiers(), fn ($m) => $m['voisin'] && preg_match($m['voisin'], $titre));
    }

    /** Demande d'argent au candidat : signe classique d'une fausse offre. */
    private static function alerte(string $t): ?string
    {
        if (preg_match('/aucun paiement|sans frais|ne (?:doit|sera|peut)[^.]{0,30}(?:pay|frais|vers)/iu', $t)) {
            return null;
        }

        return preg_match('/frais de (?:dossier|formation|inscription|stage)|western union|moneygram|(?:versez|envoyez|payez)[^.\n]{0,40}(?:fcfa|cfa|mobile money|wave|orange money)|registration fee/iu', $t, $m)
            ? 'À vérifier : l’annonce parle d’argent demandé au candidat (« '.trim($m[0]).' »).' : null;
    }

    /** Texte brut vers une présentation propre : intertitres, puces, paragraphes, source. */
    public static function miseEnPage(string $texte, ?string $source = null): string
    {
        $html = '';
        $liste = false;
        foreach (preg_split('/\n+/', mb_strimwidth($texte, 0, 4500, '…')) as $l) {
            $l = trim($l);
            if ($l === '' || $l === '•') {
                continue;
            }
            $puce = preg_match('/^(?:[•\-–*▪➢✓✔·]|\d{1,2}[.)])\s*(.+)$/u', $l, $m);
            if ($liste && ! $puce) {
                $html .= '</ul>';
                $liste = false;
            }
            if ($puce) {
                $html .= ($liste ? '' : '<ul>').'<li>'.e($m[1]).'</li>';
                $liste = true;
            } elseif (mb_strlen($l) <= 70 && (str_ends_with($l, ':') || (mb_strtoupper($l) === $l && preg_match('/\p{L}{4}/u', $l)))) {
                $titre = rtrim($l, ' :');
                $html .= '<h3>'.e(mb_strtoupper($titre) === $titre ? mb_strtoupper(mb_substr($titre, 0, 1)).mb_strtolower(mb_substr($titre, 1)) : $titre).'</h3>';
            } else {
                $html .= '<p>'.e($l).'</p>';
            }
        }
        $html .= ($liste ? '</ul>' : '').($source ? '<p><em>Annonce repérée sur '.e($source).'.</em></p>' : '');

        return TexteRiche::nettoyer($html, false);
    }
}
