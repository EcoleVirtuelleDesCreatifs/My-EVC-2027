<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class ProjectBrief
{
    private const BLOCKS = ['p', 'div', 'h2', 'h3', 'ul', 'ol', 'blockquote', 'table', 'details'];

    /**
     * Met en page un texte libre pour la lecture : vrais paragraphes, intertitres (ligne entièrement en gras),
     * listes (« 1. », « - », « • » en début de ligne) et adresses web cliquables. Les fiches en tableau ne changent pas.
     */
    public static function article(string $html): string
    {
        if (trim($html) === '' || stripos($html, '<table') !== false) {
            return $html;
        }
        $doc = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body) {
            return $html;
        }
        self::linkify($doc, $body);

        // 1. Lignes de texte et blocs déjà mis en forme (null = ligne vide).
        $lines = [];
        $inline = '';
        $flush = function (bool $blank = false) use (&$lines, &$inline) {
            $line = trim(preg_replace('/^(?:\s|\x{00A0})+|(?:\s|\x{00A0})+$/u', '', $inline));
            $inline = '';
            if ($line !== '') {
                $lines[] = ['text', $line];
            }
            if ($line === '' || $blank) {
                $lines[] = null;
            }
        };
        $walk = function (\DOMNode $node) use (&$walk, &$lines, &$inline, $flush, $doc) {
            foreach (iterator_to_array($node->childNodes) as $child) {
                $tag = $child instanceof \DOMElement ? $child->tagName : '';
                if ($tag === 'br') {
                    $flush();
                } elseif (in_array($tag, ['p', 'div'], true)) {
                    if ($inline !== '') {
                        $flush();
                    }
                    $walk($child);
                    $flush($tag === 'p');
                } elseif (in_array($tag, self::BLOCKS, true)) {
                    if ($inline !== '') {
                        $flush();
                    }
                    if (trim($child->textContent) !== '' || $child->getElementsByTagName('img')->length) {
                        $lines[] = ['block', $doc->saveHTML($child)];
                    }
                } elseif ($tag !== '' && $child->getElementsByTagName('br')->length) {
                    // Mise en forme à cheval sur plusieurs lignes : chaque ligne garde la sienne.
                    $parts = preg_split('/<br\s*\/?>/i', self::inner($doc, $child));
                    foreach ($parts as $i => $part) {
                        $inline .= trim($part) === '' ? '' : '<'.$tag.($tag === 'a' ? ' href="'.e($child->getAttribute('href')).'"' : '').'>'.$part.'</'.$tag.'>';
                        if ($i < count($parts) - 1) {
                            $flush();
                        }
                    }
                } else {
                    $inline .= $doc->saveHTML($child);
                }
            }
        };
        $walk($body);
        if ($inline !== '') {
            $flush();
        }

        $titled = (bool) preg_match('/<h[23]\b/i', $html);   // l'auteur a utilisé de vrais titres : ses gras restent des gras

        // 2. Regroupement des lignes en paragraphes, intertitres et listes.
        $out = '';
        $paragraph = [];
        $close = function () use (&$out, &$paragraph) {
            if ($paragraph) {
                $out .= '<p>'.implode('<br>', $paragraph).'</p>';
                $paragraph = [];
            }
        };
        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            if ($lines[$i] === null) {
                $close();
                continue;
            }
            [$kind, $content] = $lines[$i];
            if ($kind === 'block') {
                $close();
                $out .= $content;
                continue;
            }
            [$items, $next, $list] = self::listAt($lines, $i);
            if ($items) {
                $close();
                $out .= '<'.$list.'><li>'.implode('</li><li>', $items).'</li></'.$list.'>';
                $i = $next - 1;
                continue;
            }
            // Tableau collé depuis Word : colonnes séparées par des tabulations.
            $rows = [];
            for ($j = $i; $j < $n && $lines[$j] !== null && $lines[$j][0] === 'text' && preg_match('/^([^\t<]{1,60})\t+(.+)$/su', $lines[$j][1], $m); $j++) {
                $rows[] = '<strong>'.trim($m[1]).'</strong> : '.trim(str_replace("\t", ' · ', $m[2]));
            }
            if (count($rows) > 1) {
                $close();
                $out .= '<ul><li>'.implode('</li><li>', $rows).'</li></ul>';
                $i = $j - 1;
                continue;
            }
            if (! $titled && preg_match('/^[^<>.!?]{4,60}$/u', $content) && preg_match('/\p{Lu}{4}/u', $content) && mb_strtoupper(html_entity_decode($content)) === html_entity_decode($content)) {
                $close();
                $out .= '<h3>'.preg_replace('/[\s:\x{00A0}]+$/u', '', $content).'</h3>';
                continue;
            }
            if (! $titled && preg_match('/^<(b|strong)>((?:(?!<\/?\1>).)+)<\/\1>\s*:?$/su', $content, $m) && stripos($content, '<img') === false && mb_strlen(strip_tags($content)) <= 90) {
                $close();
                $out .= '<h3>'.preg_replace('/[\s:\x{00A0}]+$/u', '', $m[2]).'</h3>';
                continue;
            }
            $paragraph[] = $content;
        }
        $close();

        return $out;
    }

    /** Liste commençant à la ligne $i : au moins deux puces, ou une numérotation suivie depuis 1. */
    private static function listAt(array $lines, int $i): array
    {
        foreach (['ol' => '/^((?:<(?:b|strong|em|i|u)>)*)(\d{1,2})\s?[.)]\s+/u', 'ul' => '/^((?:<(?:b|strong|em|i|u)>)*)([-–•▪●*])\s+/u'] as $list => $pattern) {
            $items = [];
            $next = $i;
            for ($j = $i; $j < count($lines); $j++) {
                if ($lines[$j] === null) {
                    continue;
                }
                if ($lines[$j][0] !== 'text' || ! preg_match($pattern, $lines[$j][1], $m) || ($list === 'ol' && (int) $m[2] !== count($items) + 1)) {
                    break;
                }
                $items[] = $m[1].substr($lines[$j][1], strlen($m[0]));
                $next = $j + 1;
            }
            if (count($items) > 1) {
                return [$items, $next, $list];
            }
        }

        return [[], $i, ''];
    }

    private static function linkify(\DOMDocument $doc, \DOMNode $root): void
    {
        foreach (iterator_to_array((new \DOMXPath($doc))->query('.//text()[not(ancestor::a)]', $root)) as $text) {
            $parts = preg_split('~(https?://[^\s<>"«»]+[^\s<>"«».,;:!?)\]])~iu', $text->data, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (! $parts || count($parts) < 2) {
                continue;
            }
            $fragment = $doc->createDocumentFragment();
            foreach ($parts as $k => $part) {
                if ($k % 2) {
                    $a = $doc->createElement('a');
                    $a->setAttribute('href', $part);
                    $a->appendChild($doc->createTextNode($part));
                    $fragment->appendChild($a);
                } elseif ($part !== '') {
                    $fragment->appendChild($doc->createTextNode($part));
                }
            }
            $text->parentNode->replaceChild($fragment, $text);
        }
    }

    private static function inner(\DOMDocument $doc, \DOMNode $node): string
    {
        return implode('', array_map(fn ($c) => $doc->saveHTML($c), iterator_to_array($node->childNodes)));
    }

    /** Adresse provisoire d'une image envoyée mais pas encore enregistrée avec le projet. */
    public const TEMP_IMAGE = '/image-temporaire/';

    private const SECTIONS = [
        'ANNONCEUR', 'PROBLÉMATIQUE', 'OBJECTIF', 'INDICATEURS DE RÉUSSITE', 'CIBLE', 'PLATEFORMES',
        'PROMESSE', 'TON', 'TEXTES FOURNIS', 'ACCROCHE', 'DONNÉES FOURNIES', 'CONTENU À INTÉGRER',
        'BRIEF CRÉATIF', 'CONTRAINTES', 'MISSION', 'LIVRABLES', 'OUTILS', 'RESSOURCES', 'COMPÉTENCES', 'VALIDATION',
    ];

    public static function sanitize(string $html, ?callable $images = null): string
    {
        $config = (new HtmlSanitizerConfig())->allowLinkSchemes(['https', 'http', 'mailto'])->withMaxInputLength(100000);
        foreach (['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'table', 'tbody', 'thead', 'td', 'details', 'summary', 'hr'] as $tag) {
            $config = $config->allowElement($tag);
        }
        $config = $config->allowRelativeMedias()->allowMediaSchemes([])->allowElement('img', ['src', 'alt']);
        $config = $config->allowElement('a', ['href', 'title'])->allowElement('tr', ['data-section'])->allowElement('th', ['scope']);
        // Balises sans intérêt ici mais porteuses de texte : on retire la balise, jamais ce qui est écrit dedans.
        foreach (['span', 'font', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'figure', 'figcaption', 'center', 'pre', 'code', 'small', 'big', 'sub', 'sup', 'mark', 's', 'strike', 'del', 'ins',
            'label', 'address', 'abbr', 'cite', 'q', 'time', 'kbd', 'samp', 'var', 'dfn', 'bdi', 'bdo', 'wbr', 'tfoot', 'caption', 'colgroup', 'dl', 'dt', 'dd', 'h1', 'h4', 'h5', 'h6'] as $tag) {
            $config = $config->blockElement($tag);
        }
        foreach (['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'] as $tag) {
            $config = $config->dropElement($tag);
        }

        // Seules les images envoyées depuis l'éditeur sont admises : aucune adresse externe.
        return self::mapImages((new HtmlSanitizer($config))->sanitize($html),
            $images ?? fn (string $src) => str_starts_with($src, self::TEMP_IMAGE) || self::imageId($src) ? $src : null);
    }

    /** Remplace l'adresse de chaque image du texte ; l'image est retirée si la fonction renvoie null. */
    public static function mapImages(string $html, callable $map): string
    {
        return preg_replace_callback('/<img\b[^>]*>/i', function ($m) use ($map) {
            $attribute = fn ($name) => preg_match('/\s'.$name.'="([^"]*)"/i', $m[0], $v) ? html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
            $src = $map($attribute('src'));

            return $src === null ? '' : '<img src="'.e($src).'" alt="'.e($attribute('alt')).'">';
        }, $html);
    }

    public static function imageUrl(int $id): string
    {
        return route('fichier.projet.image', $id, false);
    }

    /** Identifiant du fichier désigné par l'adresse d'une image du texte. */
    public static function imageId(string $src): ?int
    {
        return preg_match('#/(\d+)/image$#', $src, $m) && $src === self::imageUrl((int) $m[1]) ? (int) $m[1] : null;
    }

    /** Retire les rubriques laissées vides : la fiche remise à l'étudiant ne montre que ce qui est rédigé. */
    public static function withoutEmptyRows(string $html): string
    {
        return preg_replace_callback('/<tr\b[^>]*>.*?<\/tr>/is', fn ($m) => stripos($m[0], '<td') !== false && stripos($m[0], '<img') === false && self::text($m[0]) === '' ? '' : $m[0], $html);
    }

    public static function fromText(string $text): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        foreach (['INDICATEURS DE RÉUSSITE', 'CONTENU À INTÉGRER', 'DONNÉES FOURNIES'] as $label) {
            $pattern = str_replace(' ', '\s+', preg_quote($label, '/'));
            $normalized = preg_replace('/^'.$pattern.'/mu', $label, $normalized);
        }
        $parts = explode('RÈGLES DE PRODUCTION COMMUNES', $normalized, 2);
        $pattern = '/^('.implode('|', array_map(fn ($label) => preg_quote($label, '/'), self::SECTIONS)).')(?=\s|$)[\t ]*/mu';
        preg_match_all($pattern, $parts[0], $matches, PREG_OFFSET_CAPTURE);
        if (count($matches[0]) < 3 || $matches[1][0][0] !== 'ANNONCEUR') {
            return nl2br(e($text));
        }
        $rows = [];
        foreach ($matches[0] as $i => [$match, $offset]) {
            $start = $offset + strlen($match);
            $end = $matches[0][$i + 1][1] ?? strlen($parts[0]);
            $rows[] = self::row($matches[1][$i][0], nl2br(e(trim(substr($parts[0], $start, $end - $start)))));
        }
        $html = '<table><tbody>'.implode('', $rows).'</tbody></table>';
        if (isset($parts[1])) {
            $html .= '<details><summary>Règles de production et grille d’évaluation</summary><div>'.nl2br(e('RÈGLES DE PRODUCTION COMMUNES'.$parts[1])).'</div></details>';
        }
        $metadata = trim(substr($parts[0], 0, $matches[0][0][1]));
        if ($metadata !== '') {
            $html .= '<details><summary>Informations du catalogue</summary><div>'.nl2br(e($metadata)).'</div></details>';
        }

        return $html;
    }

    public static function fromHtml(string $html): string
    {
        $safe = self::sanitize($html);
        if (preg_match('/<(?:table|h2|h3|strong|b|em|i|u|ul|ol|li|a|blockquote|details|summary|img)\b/i', $safe)) {
            return $safe;
        }
        $text = preg_replace('/<br\s*\/?\s*>\r?\n?/i', "\n", $safe);
        $text = preg_replace('/<\/(?:p|div)>/i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $formatted = self::fromText($text);

        return str_starts_with($formatted, '<table>') ? $formatted : $safe;
    }

    /** Rubriques proposées par l'éditeur, avec l'aide à la rédaction affichée dans les cellules vides. */
    public static function hints(): array
    {
        return array_replace(array_fill_keys(self::SECTIONS, 'Rédigez cette rubrique…'), [
            'ANNONCEUR' => 'Qui est le client ? Activité, marché, positionnement…',
            'PROBLÉMATIQUE' => 'Quel problème de communication l’étudiant doit-il résoudre ?',
            'OBJECTIF' => 'Quel résultat l’annonceur attend-il ?',
            'INDICATEURS DE RÉUSSITE' => 'À quoi verra-t-on que l’objectif est atteint ?',
            'CIBLE' => 'À qui s’adresse-t-on ? Âge, habitudes, attentes…',
            'PLATEFORMES' => 'Supports et canaux de diffusion',
            'PROMESSE' => 'Le bénéfice à retenir, en une phrase',
            'TON' => 'Registre, personnalité, niveau de langage',
            'TEXTES FOURNIS' => 'Textes à reprendre tels quels',
            'ACCROCHE' => 'Accroche imposée ou à proposer',
            'DONNÉES FOURNIES' => 'Chiffres, études, informations utiles',
            'CONTENU À INTÉGRER' => 'Logo, coordonnées, mentions obligatoires…',
            'CONTRAINTES' => 'Formats, couleurs, délais, interdits…',
            'MISSION' => 'Ce que l’étudiant doit réaliser, étape par étape',
            'LIVRABLES' => 'Fichiers attendus : nombre, formats, dimensions',
            'OUTILS' => 'Logiciels à utiliser',
            'RESSOURCES' => 'Liens utiles ; joignez les fichiers sous l’éditeur',
            'COMPÉTENCES' => 'Compétences travaillées dans ce projet',
            'VALIDATION' => 'Critères d’évaluation et barème',
        ]);
    }

    private static function row(string $label, string $html): string
    {
        $section = match ($label) {
            'PROBLÉMATIQUE' => 'problematique', 'TEXTES FOURNIS' => 'textes-fournis', 'ACCROCHE' => 'accroche', default => 'rubrique',
        };

        return '<tr data-section="'.$section.'"><th scope="row">'.e($label).'</th><td>'.$html.'</td></tr>';
    }

    public static function heading(string $title): array
    {
        if (preg_match('/^((?:[A-Z]{2,5}-[0-9]{2,})|(?:PM-[A-C]))\s*(?:[—–-]\s*)?(.*)$/u', $title, $matches)) {
            return ['code' => $matches[1], 'title' => trim($matches[2])];
        }

        return ['code' => 'PROJET', 'title' => $title];
    }

    public static function text(string $html): string
    {
        $html = preg_replace('/<th\b[^>]*>.*?<\/th>/is', '', $html);
        $html = preg_replace('/<br\s*\/?\s*>|<\/(?:p|div|h2|h3|li|ul|ol|blockquote|td|tr|summary)>/i', ' ', $html);

        return trim(preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
