<?php

namespace App\Support;

use App\Models\Formation;
use App\Models\News;
use App\Models\Resource;
use App\Services\OnlinePaymentService;
use Illuminate\Support\Str;

class SiteSeo
{
    public const COURSES = ['formation-design' => 'DG', 'formation-community-management' => 'CM', 'formation-bureautique' => 'GIA'];

    public static function make(string $rawTitle, string $description, string $content, ?News $news = null, ?Formation $formation = null, ?Resource $livre = null): array
    {
        $page = trim(request()->path(), '/');
        $label = self::text(preg_replace('/ · EVC — École Virtuelle des Créatifs$/u', '', $rawTitle));
        $formation ??= isset(self::COURSES[$page]) ? Formation::where('code', self::COURSES[$page])->first() : null;
        $months = $formation ? ', '.$formation->months.' mois' : '';
        $pager = $page === 'actualites' ? max(1, request()->integer('page')) : 1;
        $title = match (true) {
            $news !== null => self::titre($news->seo_title ?: $news->title),
            $livre !== null => self::titre($livre->seo_title ?: $livre->title),
            $pager > 1 => 'Actualités de l’école, page '.$pager.' | EVC Abidjan',
            default => match ($page) {
                '' => 'École de design graphique à Abidjan et en ligne | EVC',
                'formation-design' => 'Formation design graphique à Abidjan'.$months.' | EVC',
                'formation-community-management' => 'Formation community manager à Abidjan'.$months.' | EVC',
                'formation-bureautique' => 'Formation bureautique et Excel à Abidjan | EVC',
                'ecole' => 'L’école de design graphique et du numérique | EVC Abidjan',
                'contact' => 'Contact : école de design et du numérique à Abidjan | EVC',
                'pedagogie' => 'Pédagogie par la pratique — école du numérique | EVC Abidjan',
                'actualites' => 'Actualités de l’école de design à Abidjan | EVC Abidjan',
                'formations' => 'Formations design graphique, CM, bureautique | EVC Abidjan',
                'preinscription' => 'Préinscription en ligne aux formations à Abidjan | EVC',
                'offres-emploi' => 'Offres d’emploi design et digital à Abidjan | EVC',
                'livres' => 'Livres PDF : design graphique, marketing, IA | EVC Abidjan',
                'conditions-generales-vente' => 'Conditions d’inscription et de vente | EVC Abidjan',
                default => $label.' | EVC Abidjan',
            },
        };
        $description = self::resume($livre?->seo_description ?: $description);
        $url = self::absolute(request()->path());
        $organization = self::absolute('/').'#organization';
        $graph = [[
            '@type' => ['EducationalOrganization', 'LocalBusiness'], '@id' => $organization,
            'name' => 'École Virtuelle des Créatifs', 'alternateName' => 'EVC', 'url' => self::absolute('/'),
            'logo' => self::absolute('/assets/site/img/logo.png'), 'email' => 'info@ecolevirtuelledescreatifs.com',
            'telephone' => '+2250747259507',
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => 'Bloom Square Akwaba, Palmeraie, Carrefour Guiraud', 'addressLocality' => 'Abidjan', 'addressRegion' => 'Abidjan', 'addressCountry' => 'CI'],
            'openingHoursSpecification' => ['@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'opens' => '08:00', 'closes' => '18:00'],
            'sameAs' => [
                'https://www.facebook.com/bilebossombraofficiel',
                'https://www.linkedin.com/company/82489374/',
                'https://www.youtube.com/@ecolevirtuelledescreatifs459',
                'https://www.tiktok.com/@ecolevirtuelledescreatif',
                'https://www.whatsapp.com/channel/0029Va9RABj2ER6dFnFLNp2Y',
                'https://t.me/c/1544085173/1',
                'https://fr.pinterest.com/cratifs/',
                'https://www.behance.net/ecolevirtuelle',
            ],
        ]];
        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => self::absolute('/')]];
        if ($news || $formation) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $news ? 'Actualités' : 'Formations', 'item' => self::absolute($news ? '/actualites' : '/formations')];
        }
        if ($livre) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => 'Librairie', 'item' => self::absolute('/livres')];
        }
        if ($page !== '') {
            $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => $news?->title ?? $livre?->title ?? $label, 'item' => $url];
        }
        $webPage = ['@type' => 'WebPage', '@id' => $url.'#webpage', 'url' => $url, 'name' => $title, 'description' => self::text($description), 'inLanguage' => 'fr', 'publisher' => ['@id' => $organization]];
        if (count($crumbs) > 1) {
            $graph[] = ['@type' => 'BreadcrumbList', '@id' => $url.'#breadcrumb', 'itemListElement' => $crumbs];
            $webPage['breadcrumb'] = ['@id' => $url.'#breadcrumb'];
        }
        $graph[] = $webPage;
        if ($formation) {
            $graph[] = ['@type' => 'Course', '@id' => $url.'#course', 'url' => $url, 'name' => $formation->name,
                'description' => $formation->pitch, 'provider' => ['@id' => $organization], 'inLanguage' => 'fr',
                'timeRequired' => 'P'.(int) $formation->months.'M',
                'offers' => ['@type' => 'Offer', 'price' => (int) $formation->price, 'priceCurrency' => 'XOF', 'url' => $url,
                    'category' => 'Formation professionnelle',
                    'availability' => 'https://schema.org/'.($formation->active ? 'InStock' : 'OutOfStock')],
                'hasCourseInstance' => [
                    ['@type' => 'CourseInstance', 'courseMode' => 'online'],
                    ['@type' => 'CourseInstance', 'courseMode' => 'onsite',
                        'location' => ['@type' => 'Place', 'name' => 'EVC — Bloom Square Akwaba, Palmeraie, Carrefour Guiraud, Abidjan']],
                ]];
        }
        if ($news) {
            $graph[] = ['@type' => 'NewsArticle', '@id' => $url.'#article', 'headline' => $news->title, 'description' => $news->excerpt,
                'image' => [self::absolute($news->cover)], 'datePublished' => $news->published_at->toAtomString(),
                'dateModified' => ($news->updated_at ?? $news->published_at)->max($news->published_at)->toAtomString(),
                'author' => ['@type' => 'Organization', 'name' => 'Rédaction EVC', 'url' => self::absolute('/ecole')],
                'publisher' => ['@id' => $organization], 'mainEntityOfPage' => ['@id' => $url.'#webpage'], 'inLanguage' => 'fr'];
        }
        if ($livre) {
            $graph[] = self::livre($livre, $url, $organization, self::text($description));
        }
        if ($page === 'livres' && ! request()->filled('rayon')) {
            $livres = Resource::enVente()->latest()->get()->values();
            if ($livres->isNotEmpty()) {
                $graph[] = ['@type' => 'ItemList', '@id' => $url.'#livres', 'name' => 'Livres de l’École Virtuelle des Créatifs', 'numberOfItems' => $livres->count(),
                    'itemListElement' => $livres->map(fn ($l, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $l->title, 'url' => self::absolute($l->lienPublic())])->all()];
            }
        }
        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$content.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        $questions = [];
        foreach ($xpath->query('//*[starts-with(@id,"faq")]//*[contains(concat(" ",normalize-space(@class)," ")," accordion-item ")]') as $item) {
            $question = $xpath->query('.//button[contains(@class,"accordion-button")]', $item)->item(0);
            $answer = $xpath->query('.//*[contains(concat(" ",normalize-space(@class)," ")," accordion-body ")]', $item)->item(0);
            if ($question && $answer && self::text($answer->textContent) !== '') {
                $questions[] = ['@type' => 'Question', 'name' => self::text($question->textContent), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => self::text($answer->textContent)]];
            }
        }
        if ($questions) {
            $graph[] = ['@type' => 'FAQPage', '@id' => $url.'#faq', 'mainEntity' => $questions];
        }

        return ['title' => $title, 'description' => self::text($description), 'graph' => ['@context' => 'https://schema.org', '@graph' => $graph]];
    }

    /** Livre vendu : le prix annoncé est celui réellement payé, frais compris, comme sur le bouton de la page. */
    private static function livre(Resource $r, string $url, string $organization, string $description): array
    {
        $images = array_values(array_filter([$r->cover_image ? self::absolute($r->cover_image) : null, self::absolute(route('livre.apercu', [$r->id, ApercuLivre::cle($r)], false))]));

        return ['@type' => ['Product', 'Book'], '@id' => $url.'#livre', 'url' => $url, 'name' => $r->title, 'description' => $description, 'image' => $images,
            'sku' => 'LIVRE-'.$r->id, 'category' => 'Livres', 'brand' => ['@type' => 'Brand', 'name' => 'École Virtuelle des Créatifs'],
            'inLanguage' => 'fr', 'bookFormat' => count($formats = array_keys(array_filter(['https://schema.org/EBook' => $r->numerique(), 'https://schema.org/Paperback' => $r->papier()]))) > 1 ? $formats : $formats[0], 'publisher' => ['@id' => $organization]]
            + ($r->author ? ['author' => ['@type' => 'Person', 'name' => $r->author]] : [])
            + ($r->pages ? ['numberOfPages' => (int) $r->pages] : [])
            + ['offers' => count($offres = self::offres($r, $url, $organization)) > 1 ? $offres : $offres[0]];
    }

    /** Une offre par format vendu ; pour le livre imprimé, hors frais de livraison, qui dépendent de la zone. */
    private static function offres(Resource $r, string $url, string $organization): array
    {
        $ouvert = app(OnlinePaymentService::class)->disponiblePublic();
        $offre = fn (string $nom, string $support, bool $dispo) => ['@type' => 'Offer', 'name' => $nom, 'url' => $url, 'price' => OnlinePaymentService::total($r->prix($support, true)), 'priceCurrency' => 'XOF',
            'availability' => 'https://schema.org/'.($ouvert && $dispo ? 'InStock' : 'OutOfStock'), 'itemCondition' => 'https://schema.org/NewCondition', 'seller' => ['@id' => $organization]];

        return array_values(array_filter([$r->numerique() ? $offre('Livre numérique', 'numerique', true) : null, $r->papier() ? $offre('Livre imprimé', 'papier', $r->papierDisponible()) : null]));
    }

    /** URL publique absolue, construite depuis APP_URL et non depuis l'hôte de la requête. */
    public static function absolute(?string $path = '/'): string
    {
        if (preg_match('#^https?://#i', (string) $path)) {
            return $path;
        }
        $path = '/'.ltrim((string) parse_url((string) $path, PHP_URL_PATH), '/');

        return rtrim((string) config('app.url'), '/').$path;
    }

    /** Titre d'article entier : la marque n'est ajoutée que si elle tient dans l'affichage de Google. */
    public static function titre(string $title): string
    {
        $title = self::text($title);

        return mb_strlen($title) <= 54 ? $title.' | EVC' : $title;
    }

    /** Description de 160 caractères au plus, coupée entre deux mots. */
    public static function resume(string $text): string
    {
        $text = self::text($text);
        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return rtrim(Str::beforeLast(mb_substr($text, 0, 160), ' '), " ,;:.–—-").'…';
    }

    private static function text(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
