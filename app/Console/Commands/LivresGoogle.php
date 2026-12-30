<?php

namespace App\Console\Commands;

use App\Models\Resource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Référencement des livres en vente. Ne remplace jamais ce qui est déjà saisi dans l'administration. */
class LivresGoogle extends Command
{
    protected $signature = 'evc:livres-google {--signaler : prévenir Bing et les moteurs IndexNow}';

    protected $description = 'Compléter les titres et descriptions Google des livres, puis signaler les pages aux moteurs.';

    /** Clé publique IndexNow : le fichier public/{clé}.txt prouve que le site nous appartient. */
    public const CLE = 'e7c1a94f25b84d0f9b3e6a7d1c52f8a0';

    /** Titre du livre → [titre Google, description, nombre de pages]. Chiffres repris des présentations publiées. */
    public const LIVRES = [
        'lame-du-logo' => ['L’Âme du Logo : livre pour créer un logo professionnel', 'Du brief à la charte graphique : 296 pages pour concevoir, vectoriser, présenter et facturer un logo. E-book PDF de Bilé Bossombra.', 296],
        'le-bureau-du-monstre' => ['Le Bureau du Monstre : livre Word, Excel, PowerPoint', 'Windows, Word, Excel, PowerPoint, Google Workspace et cybersécurité : 211 pages avec exercices et corrigés. E-book PDF.', 211],
        'savoir-facturer-ses-creas-en-tant-quinfographiste' => ['Savoir facturer ses créas : livre pour infographistes', 'Fixer ses tarifs, construire ses packs et négocier avec ses clients : le guide de 84 pages pour infographistes et freelances. E-book PDF.', 84],
        'le-monstre-derriere-une-campagne-creative' => ['Livre campagne publicitaire : de 4 idées à 13 visuels', 'Les coulisses de deux vraies campagnes, du brief aux supports, avec l’IA générative et des prompts commentés. E-book PDF de 40 pages.', 40],
        'le-monstre-derriere-mon-whatsapp' => ['Livre WhatsApp Business : vendre sur WhatsApp', 'Catalogue, statuts, publicités et 50 modèles de messages : 116 pages pour vendre avec WhatsApp Business. E-book PDF.', 116],
        'le-monstre-derriere-les-marques' => ['Le Monstre derrière les marques : livre social media', 'Planning stratégique, psychologie du consommateur, audit social media et KPI : 206 pages et des études de cas africaines. E-book PDF.', 206],
        'le-monstre-de-lintelligence-artificielle' => ['Livre IA : apprendre ChatGPT, Gemini, Claude et Gamma', 'Apprendre l’IA avec 5 outils, plus de 30 prompts prêts à l’emploi et un plan de 30 jours. E-book PDF de 34 pages.', 34],
        'la-porte-dapres' => ['La Porte d’Après : guide d’orientation après le BAC', 'BTS réformé, métiers d’avenir et tests d’orientation : le guide de 484 pages pour choisir sa filière en Côte d’Ivoire. E-book PDF.', 484],
    ];

    public function handle(): int
    {
        foreach (Resource::enVente()->get() as $r) {
            [$titre, $description, $pages] = self::LIVRES[str($r->title)->slug()->value()] ?? [null, null, null];
            $auteur = preg_match('/Auteur\s*:\s*Bilé Bossombra/u', strip_tags((string) $r->details)) ? 'Bilé Bossombra' : null;
            $x = array_filter(['seo_title' => $r->seo_title ? null : $titre, 'seo_description' => $r->seo_description ? null : $description,
                'author' => $r->author ? null : $auteur, 'pages' => $r->pages ? null : $pages]);
            if ($x) {
                $r->update($x);
            }
            $this->line($r->id.' '.$r->title.' : '.($x ? implode(', ', array_keys($x)) : 'déjà complet').($r->seo_title ? '' : ' — titre Google à saisir'));
        }

        return $this->option('signaler') ? $this->signaler() : self::SUCCESS;
    }

    private function signaler(): int
    {
        $base = rtrim((string) config('app.url'), '/');
        $urls = Resource::enVente()->get()->map(fn ($r) => \App\Support\SiteSeo::absolute($r->lienPublic()))->prepend($base.'/livres')->values()->all();
        $r = rescue(fn () => Http::timeout(20)->post('https://api.indexnow.org/indexnow', ['host' => parse_url($base, PHP_URL_HOST), 'key' => self::CLE,
            'keyLocation' => $base.'/'.self::CLE.'.txt', 'urlList' => $urls]), null, false);
        $ok = $r && in_array($r->status(), [200, 202], true);
        $this->line('IndexNow : '.($ok ? count($urls).' adresses transmises' : 'refusé').' ('.($r?->status() ?? 'injoignable').')');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
