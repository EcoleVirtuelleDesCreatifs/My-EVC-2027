<?php

namespace App\Console\Commands;

use App\Models\News;
use Illuminate\Console\Command;

/** Titres courts pour Google des articles au titre trop long (audit SEO de décembre 2026). Ne remplace jamais un titre déjà saisi. */
class TitresGoogle extends Command
{
    protected $signature = 'evc:titres-google';

    protected $description = 'Donner un titre court pour Google aux articles publiés dont le titre dépasse 54 caractères.';

    public const TITRES = [
        'une-institution-guineenne-choisit-levc-pour-former-son-charge-de-communication-a-abidjan' => 'Une institution guinéenne se forme à l’EVC d’Abidjan',
        'reco-60-a-levc-laccompagnement-des-entrepreneurs-compte-dans-lacces-a-la-certification' => 'RECO 60 : accompagner des entrepreneurs et se certifier',
        'cote-d-ivoire-l-evc-veut-proteger-la-valeur-des-parcours-avec-des-certificats-verifiables' => 'Certificats vérifiables : l’EVC protège les parcours',
        'cote-d-ivoire-a-l-evc-la-certification-ne-recompense-plus-seulement-un-parcours-elle-reconnait-des-competences' => 'Certification EVC : des compétences reconnues',
        'employabilite-evc-organise-une-masterclass-gratuite-sur-les-bonnes-pratiques-pour-se-demarquer-en-entreprise' => 'Masterclass gratuite : se démarquer en entreprise',
        'evc-lance-la-reco-30-30-jours-pour-transformer-la-formation-en-experience-professionnelle' => 'RECO 30 : de la formation à l’expérience en 30 jours',
        'my-evc-les-etudiants-peuvent-desormais-demander-un-rendez-vous-avec-l-equipe-evc' => 'MY EVC : prendre rendez-vous avec l’équipe',
        'formation-numerique-evc-lance-a-abidjan-sa-derniere-session-de-l-annee-2026' => 'Formation numérique à Abidjan : dernière session 2026',
        'competences-numeriques-evc-ouvre-sa-derniere-session-de-formation-de-l-annee-2026' => 'Compétences numériques : la dernière session 2026',
        'studio-creative-5-l-evc-revele-quatre-talents-prometteurs-de-la-creation-graphique' => 'Studio Creative 5 : quatre talents du graphisme',
        'l-ecole-virtuelle-des-creatifs-evc-annonce-sa-derniere-rentree-de-formation-de-l-annee-2026' => 'Rentrée EVC : la dernière de l’année 2026',
        'formation-academique-ou-operationnelle-comprendre-la-difference-avant-de-choisir' => 'Formation académique ou opérationnelle : que choisir ?',
        'education-numerique-pourquoi-la-derniere-session-2026-de-l-evc-constitue-une-opportunite-a-ne-pas-manquer' => 'Pourquoi rejoindre la dernière session 2026 de l’EVC',
        'bts-2026-en-cote-d-ivoire-le-grand-defi-a-commence-pour-des-milliers-d-etudiants' => 'BTS 2026 en Côte d’Ivoire : le grand défi commence',
        'voici-ce-que-tu-peux-faire-rapidement-avec-l-ia-pour-toujours-garder-l-originalite-de-tes-visuels' => 'IA et design : garder l’originalité de ses visuels',
        'du-studio-creative-1-au-studio-creative-5-une-aventure-creative-qui-grandit-d-edition-en-edition' => 'Studio Creative : l’aventure de l’édition 1 à la 5',
        'l-ecole-virtuelle-des-creatifs-celebre-une-nouvelle-promotion-de-certifies' => 'L’EVC célèbre une nouvelle promotion de certifiés',
        'passer-de-debutant-a-infographiste-professionnel-en-seulement-4-mois-un-defi-accessible-avec-la-bonne-formation' => 'Devenir infographiste professionnel en 4 mois',
        'evc-entre-dans-une-nouvelle-dimension-avec-my-evc-et-une-experience-etudiante-revolutionnee' => 'MY EVC : la nouvelle expérience étudiante',
        'studio-creative-5-l-evc-lance-une-nouvelle-edition-dediee-aux-talents-creatifs' => 'Studio Creative 5 : lancement de la nouvelle édition',
        'freepik-devient-magnific-une-nouvelle-ere-pour-la-creation-digitale' => 'Freepik devient Magnific : ce qui change',
        'evc-partenaire-exposant-au-cx-meet-up-cote-d-ivoire-2026-une-presence-marquee-au-service-de-l-innovation' => 'L’EVC exposante au CX Meet Up Côte d’Ivoire 2026',
        'l-ecole-virtuelle-des-creatifs-lance-pitch-pour-convaincre-quand-l-art-de-la-parole-devient-une-competence-metier' => 'Pitch pour convaincre : la parole, compétence métier',
        'pourquoi-l-evc-combine-le-online-et-le-presentiel-hybride' => 'Formation hybride : pourquoi en ligne et en présentiel',
        'quand-le-master-ne-suffit-plus-le-cri-silencieux-d-une-generation-diplomee' => 'Quand le master ne suffit plus pour trouver un emploi',
        'comment-devenir-infographiste-en-cote-d-ivoire-en-2026' => 'Comment devenir infographiste en Côte d’Ivoire',
        'cloture-de-la-6-session-du-programme-de-community-management-social-media-management' => 'Community management : clôture de la 6ᵉ session',
        'suspension-des-reseaux-sociaux-au-gabon-dispositif-exceptionnel-de-continuite-pedagogique' => 'Gabon : continuité des cours sans réseaux sociaux',
        'stages-professionnels-l-ecole-virtuelle-des-creatifs-reconnue-par-l-office-national-de-la-population' => 'Stages : l’EVC reconnue par l’ONP',
        '08-metiers-qui-paient-bien-en-2026-les-carrieres-digitales-les-plus-demandees-et-les-mieux-remunerees' => '8 métiers du digital qui paient bien en 2026',
        'packaging-goodies-personnalises-quand-l-objet-devient-un-puissant-levier-de-marque' => 'Packaging et goodies personnalisés : un levier de marque',
        'initiation-a-l-intelligence-artificielle-quand-la-creation-digitale-change-d-echelle' => 'Initiation à l’IA pour la création digitale',
        'le-mindset-du-createur-360-de-l-idee-a-l-impact-adoptez-la-posture-des-leaders-creatifs' => 'Créateur 360 : la posture des leaders créatifs',
        'evc-renforce-les-competences-video-de-ses-etudiants-avec-la-6-seance-du-programme-community-management-social-media-management' => 'Community management : une séance dédiée à la vidéo',
        'creation-de-logo-professionnel-quand-l-evc-forme-des-designers-prets-pour-le-marche' => 'Création de logo professionnel : se former à l’EVC',
        'ecole-virtuelle-des-creatifs-evc-quand-la-formation-mene-reellement-a-l-emploi' => 'Quand la formation mène réellement à l’emploi',
        'can-2025-l-ecole-virtuelle-des-creatifs-lance-un-jeu-concours-autour-du-match-cote-d-ivoire-egypte' => 'CAN 2025 : jeu-concours Côte d’Ivoire – Égypte',
        'former-pour-l-emploi-quand-la-formation-produit-des-resultats-concrets' => 'Former pour l’emploi : des résultats concrets',
        'une-ecole-sans-frontieres-l-ecole-virtuelle-des-creatifs-rassemble-des-etudiants-de-18-pays' => 'Une école sans frontières : des étudiants de 18 pays',
        '1-542-etudiants-formes-quand-les-chiffres-racontent-une-transformation-durable' => '1 542 étudiants formés : les chiffres de l’EVC',
        'former-autrement-pour-ouvrir-des-opportunites-reelles-l-evc-s-engage-pour-la-jeunesse' => 'Former autrement : l’EVC s’engage pour la jeunesse',
        'former-ou-transformer-a-l-evc-6-456-projets-racontent-une-autre-facon-d-apprendre' => '6 456 projets : une autre façon d’apprendre',
        'journee-de-retrouvailles-et-de-cloture-des-activites-2025-quand-l-equipe-evc-se-projette-vers-l-avenir' => 'Clôture 2025 : l’équipe EVC se projette vers l’avenir',
        'evc-devoile-une-plateforme-digitale-nouvelle-generation-pensee-pour-structurer-la-formation-creative' => 'Une nouvelle plateforme pour la formation créative',
        'la-retraite-creative-evc-une-reponse-concrete-aux-exigences-du-marche-creatif' => 'Retraite créative EVC : répondre au marché créatif',
        'quand-l-ecole-forme-les-leaders-et-inspire-les-rencontres-evc-l-ecole-virtuelle-des-creatifs-sponsor-visionnaire-du-cx-meet-up-cote-d-ivoire-2025' => 'L’EVC, sponsor du CX Meet Up Côte d’Ivoire 2025',
        'quand-l-ecole-forme-les-leaders-et-inspire-les-rencontres-evc-ecole-virtuelle-des-creatifs-sponsor-visionnaire-du-cx-meet-up-cote-d-ivoire-2025' => 'CX Meet Up 2025 : l’EVC forme et inspire les leaders',
        'strategie-digitale-360-l-evc-cloture-sa-4-session-en-beaute-et-annonce-deja-la-5' => 'Stratégie digitale 360° : clôture de la 4ᵉ session',
        'retraite-creative-evc-l-immersion-strategique-qui-transforme-les-creatifs-en-professionnels' => 'Retraite créative EVC : l’immersion des créatifs',
        'cloture-de-la-3-session-2024-de-la-formation-community-management-social-media-management-cm-smm' => 'Community management : clôture de la 3ᵉ session 2024',
        'saint-valentin-10-idees-de-cadeaux-pour-un-e-infographiste-amoureux-se' => '10 idées de cadeaux pour un(e) infographiste',
        'tiktok-livestream-female-anchor-le-metier-digital-qui-revele-les-femmes-audacieuses' => 'TikTok Livestream Anchor : le métier à découvrir',
        'bile-bossombra-le-visage-de-la-creativite-digitale-en-afrique' => 'Bilé Bossombra, la créativité digitale en Afrique',
        'de-l-allemand-au-digital-le-pari-gagnant-d-une-etudiante-ivoirienne' => 'De l’allemand au digital : le pari d’une étudiante',
        'evc-les-etudiants-de-la-5-session-en-community-management-officiellement-certifies-a-abidjan' => 'Community management : la 5ᵉ session certifiée',
        'photoshop-2025-adobe-ouvre-une-nouvelle-ere-de-collaboration-creative-avec-projets' => 'Photoshop 2025 : collaborer avec Projets d’Adobe',
        'evc-partenaire-strategique-de-la-2-edition-du-cx-meet-up-une-journee-dediee-a-l-innovation-et-a-l-experience-client' => 'L’EVC partenaire de la 2ᵉ édition du CX Meet Up',
        'voici-05-pages-facebook-sur-lesquelles-tu-peux-t-inspirer-pour-creer-des-visuels-social-media' => '5 pages Facebook pour inspirer vos visuels',
        'comment-savoir-si-votre-image-est-en-pixels-ou-vectorielle' => 'Image en pixels ou vectorielle : comment savoir ?',
        'formation-en-ligne-l-evc-lance-une-session-dediee-a-l-etude-et-l-analyse-d-idees-d-activite' => 'Formation en ligne : analyser une idée d’activité',
    ];

    public function handle(): int
    {
        $n = 0;
        foreach (News::whereNull('seo_title')->whereIn('slug', array_keys(self::TITRES))->get() as $news) {
            if (mb_strlen($news->title) > 54) {
                // Sans toucher à la date de mise à jour : le texte de l'article n'a pas changé.
                $n += News::whereKey($news->id)->toBase()->update(['seo_title' => self::TITRES[$news->slug]]);
            }
        }
        $this->info($n.' titre(s) ajouté(s).');
        foreach (News::published()->whereNull('seo_title')->get()->filter(fn ($x) => mb_strlen($x->title) > 54) as $x) {
            $this->line('Sans titre court : '.$x->slug);
        }

        return self::SUCCESS;
    }
}
