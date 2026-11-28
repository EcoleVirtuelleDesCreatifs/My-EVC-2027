<?php

namespace App\Console\Commands;

use App\Models\News;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Reconstitue les articles importés pour un bon référencement :
 * titre propre (pas de MAJUSCULES ni d'entités), chapeau de 140–160 caractères
 * taillé à la phrase, corps nettoyé (entités décodées, paragraphes valides).
 */
class SeoNews extends Command
{
    protected $signature = 'evc:seo-news {--dry-run : Affiche les changements sans enregistrer}';

    protected $description = 'Normalise titres, chapeaux et corps des actualités pour le SEO';

    private const ACRONYMES = ['EVC', 'CX', 'MY', 'IA', 'SEO', 'CAP', 'ONP', 'BTP', 'ONI', 'CI', 'TV', 'DJ', 'G7', 'SA', 'SAS', 'SARL', 'AFD', 'BNETD', 'ADN', 'UX', 'UI', 'HTML', 'PDF', 'FAQ', 'TPE', 'PME', 'ONG', 'USA', 'CMS', 'ERP', 'B2B', 'B2C', 'ASBL'];

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $n = 0;

        foreach (News::orderBy('id')->get() as $news) {
            $new = [
                'title' => $this->cleanTitle($news->title),
                'excerpt' => $this->buildChapeau($news),
                'body' => $this->cleanBody($news->body),
            ];
            $changes = array_filter($new, fn ($v, $k) => $v !== $news->{$k}, ARRAY_FILTER_USE_BOTH);
            if (! $changes) {
                continue;
            }
            $n++;
            $this->line("<info>#{$news->id}</info> {$new['title']}");
            $this->line('  chapeau ('.mb_strlen($new['excerpt']).' car.) : '.Str::limit($new['excerpt'], 110));
            if (! $dry) {
                $news->update($new);
            }
        }

        $this->info(($dry ? '[Simulation] ' : '').$n.' article(s) reconstitué(s).');

        return self::SUCCESS;
    }

    /** Titre : décode les entités, repasse en casse de phrase si tout en majuscules. */
    private function cleanTitle(string $title): string
    {
        $t = trim(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $t = preg_replace('/\s+/', ' ', $t);
        // Titre entièrement en majuscules (≥60 % de lettres capitales) → casse de phrase
        $letters = preg_replace('/\P{L}/u', '', $t);
        $upper = preg_replace('/\P{Lu}/u', '', $t);
        if (mb_strlen($letters) > 8 && mb_strlen($upper) / mb_strlen($letters) > 0.6) {
            $t = collect(explode(' ', mb_strtolower($t)))->map(function ($w, $i) {
                $bare = trim($w, '«»()"\'’.,:!?');
                if (in_array(mb_strtoupper($bare), self::ACRONYMES, true)) {
                    return str_replace($bare, mb_strtoupper($bare), $w);
                }

                return $i === 0 || in_array($bare, ['à', 'de', 'du', 'des', 'en', 'et', 'la', 'le', 'les', 'un', 'une', 'au', 'aux', 'par', 'pour', 'sur', 'ou', 'd\'', 'l\''], true) === false
                    ? Str::ucfirst($w) : $w;
            })->implode(' ');
        }
        // Segments internes entièrement en majuscules (≥3 mots consécutifs) → casse normale
        $t = preg_replace_callback('/\b(?:[[:upper:]ÉÈÊÀÂÎÏÔÛÙ\'][[:upper:]ÉÈÊÀÂÎÏÔÛÙ\'-]*\s+){2,}[[:upper:]ÉÈÊÀÂÎÏÔÛÙ\'][[:upper:]ÉÈÊÀÂÎÏÔÛÙ\'-]*\b/u', function ($m) {
            $seg = mb_strtolower(trim($m[0]));

            return Str::ucfirst($seg);
        }, $t);
        // Style « casse de titre » (≥45 % de mots capitalisés) → casse de phrase complète
        $words = explode(' ', $t);
        $caps = count(array_filter($words, fn ($w) => preg_match('/^[[:upper:]É]/u', $w)));
        if (count($words) > 4 && $caps / count($words) > 0.45) {
            $t = Str::ucfirst(mb_strtolower($t));
            // Restaure noms propres et acronymes
            $propres = ['evc' => 'EVC', 'tiktok' => 'TikTok', 'livestream female anchor' => 'Livestream Female Anchor', 'photoshop' => 'Photoshop', 'adobe' => 'Adobe', 'facebook' => 'Facebook',
                'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'ia' => 'IA', 'l\'ia' => 'l\'IA',
                'abidjan' => 'Abidjan', 'côte d’ivoire' => 'Côte d’Ivoire', 'côte d\'ivoire' => 'Côte d\'Ivoire', 'saint-valentin' => 'Saint-Valentin',
                'onp' => 'ONP', 'cx meet up' => 'CX Meet Up', 'studio creative' => 'Studio Creative', 'caravane digitale' => 'Caravane Digitale',
                'illustrator' => 'Illustrator', 'figma' => 'Figma', 'canva' => 'Canva', 'google' => 'Google', 'chatgpt' => 'ChatGPT',
                'midjourney' => 'Midjourney', 'behance' => 'Behance', 'dribbble' => 'Dribbble', 'cap cut' => 'Cap Cut', 'capcut' => 'CapCut',
                'freepik' => 'Freepik', 'magnific' => 'Magnific', 'my evc' => 'My EVC', 'can 2025' => 'CAN 2025',
                'yamoussoukro' => 'Yamoussoukro', 'bouaké' => 'Bouaké', 'korhogo' => 'Korhogo', 'gabon' => 'Gabon', 'afrique' => 'Afrique',
                'bilé' => 'Bilé', 'bossombra' => 'Bossombra', 'smm' => 'SMM', 'cm/smm' => 'CM/SMM', 'seo' => 'SEO', 'ux' => 'UX'];
            foreach ($propres as $k => $v) {
                $t = preg_replace('/(?<![\p{L}\'])\b'.preg_quote($k, '/').'\b(?!\')/iu', $v, $t);
            }
            // Première lettre après « : » ou « ! » ou « ? » en majuscule
            $t = preg_replace_callback('/([:!?])\s*([a-zàâäéèêëîïôöùûü])/u', fn ($m) => $m[1].' '.Str::ucfirst($m[2]), $t);
        }
        // Ponctuation française : espace avant ; : ! ?
        $t = preg_replace('/\s*([;:!?])/u', ' $1', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));

        return Str::limit($t, 200, '');
    }

    /** Chapeau SEO : 140–160 caractères, terminé à la phrase, sans entités ni coupure. */
    private function buildChapeau(News $news): string
    {
        $html = html_entity_decode($news->body ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Les fins de titres/sous-titres font une phrase ; les autres blocs un espace
        $html = preg_replace('/<\/(h[1-6])>/i', '. ', $html);
        $html = preg_replace('/<\/(p|li|blockquote|div|ul|ol)>/i', ' ', $html);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
        $text = preg_replace('/([a-zéèêàâîïôûù)\]])([.!?…]*)\s*([A-ZÉÈÊÀÂÎÏÔÛÙ«])/u', '$1$2 $3', $text);
        // Retire un éventuel titre répété en tête et la ligne de lieu/date « Abidjan, … — »
        $text = preg_replace('/^'.preg_quote(trim(strip_tags($news->title)), '/').'[.:\s—-]*/ui', '', $text);
        $text = preg_replace('/^.{0,60}\b(Abidjan|Yamoussoukro|Bouaké|Côte d\'Ivoire)[^.\n]{0,20}[.—-]\s*/u', '', $text);

        // Découpe en phrases, on garde ce qui tient dans 160 caractères
        $sentences = preg_split('/(?<=[.!?…])\s+/u', $text) ?: [];
        $chapeau = '';
        foreach ($sentences as $s) {
            if (mb_strlen(trim($chapeau.' '.$s)) > 160) {
                break;
            }
            $chapeau = trim($chapeau.' '.$s);
            if (mb_strlen($chapeau) >= 120) {
                break;
            }
        }
        if (mb_strlen($chapeau) < 120) {
            // Coupe propre au mot le plus proche de 155 caractères
            $chapeau = Str::limit($text, 157, '');
            if (mb_strlen($chapeau) < mb_strlen($text)) {
                $chapeau = rtrim(Str::beforeLast($chapeau.' ', ' '), ' ,;:') . '…';
            }
        }

        return Str::limit($chapeau, 160, '');
    }

    /** Corps : entités décodées, paragraphes re-serrés, titres dupliqués retirés. */
    private function cleanBody(string $body): string
    {
        $b = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Supprime un titre <h1>/<h2> en tête qui répète le titre de l'article
        $b = preg_replace('/^\s*<h[12][^>]*>.*?<\/h[12]>\s*/is', '', trim($b), 1);
        // Balises vides et espaces multiples
        $b = preg_replace('/<(p|h\d|div|span|strong|em|blockquote)[^>]*>(\s|&nbsp;|<br\s*\/?>)*<\/\1>/i', '', $b);
        $b = preg_replace('/\n{3,}/', "\n\n", trim($b));

        return News::sanitizeBody($b);
    }
}
