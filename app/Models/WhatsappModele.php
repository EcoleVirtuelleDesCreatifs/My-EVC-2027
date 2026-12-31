<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Message type, à faire accepter par Meta avant tout envoi. Les mots entre accolades sont remplacés pour chaque personne. */
class WhatsappModele extends Model
{
    protected $table = 'whatsapp_modeles';

    protected $guarded = ['id'];

    protected $casts = ['actif' => 'boolean'];

    public const STATUTS = ['brouillon' => ['À soumettre', 'mute'], 'attente' => ['En examen chez Meta', 'info'], 'approuve' => ['Accepté', 'ok'], 'refuse' => ['Refusé', 'bad'], 'pause' => ['Suspendu par Meta', 'warn']];

    public const CATEGORIES = ['MARKETING' => 'Promotion', 'UTILITY' => 'Suivi'];

    /** Relances automatiques : [titre, moment, mots utilisables]. */
    public const USAGES = [
        'test' => ['Test d’éligibilité sans réponse', '48 h après l’envoi du test, une seule fois, entre 8 h et 19 h.', ['nom', 'reference', 'lien']],
        'solde' => ['Solde à payer', 'Dès 3 jours avant l’échéance, puis tous les 7 jours, avec l’e-mail de 8 h 30.', ['nom', 'montant', 'date', 'lien']],
        'seance' => ['Séance du lendemain', 'La veille de chaque séance, à 8 h 30.', ['nom', 'cours', 'heure', 'lien']],
    ];

    public const EXEMPLES = ['nom' => 'Awa Koné', 'reference' => 'PRE-2026-0001', 'montant' => '50 000 FCFA', 'date' => '15 janvier 2027', 'cours' => 'Design graphique', 'heure' => '18h00 – 20h00', 'lien' => 'https://www.ecolevirtuelledescreatifs.com/myevc'];

    /** @return string[] mots permis dans ce modèle */
    public function permis(): array
    {
        return $this->usage ? self::USAGES[$this->usage][2] : ['nom'];
    }

    /** @return string[] mots présents, dans l'ordre d'apparition, sans répétition */
    public function mots(): array
    {
        preg_match_all('/\{([a-z]+)\}/', (string) $this->corps, $m);

        return array_values(array_unique($m[1]));
    }

    public function pret(): bool
    {
        return $this->statut === 'approuve';
    }

    /** Une valeur vide ferait refuser l'envoi ; WhatsApp interdit aussi les retours à la ligne dans une valeur. */
    public static function valeur(string $mot, ?string $v): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
        if ($mot === 'nom') {
            $v = $v !== '' && $v === mb_strtoupper($v) ? mb_convert_case($v, MB_CASE_TITLE) : $v;

            return $v !== '' ? $v : 'et bienvenue';
        }

        return $v !== '' ? $v : '-';
    }

    public function texte(array $valeurs): string
    {
        return preg_replace_callback('/\{([a-z]+)\}/', fn ($m) => self::valeur($m[1], $valeurs[$m[1]] ?? null), (string) $this->corps);
    }

    /** « {nom} » devient « {{1}} », comme Meta le demande. */
    public function corpsMeta(): string
    {
        $rang = array_flip($this->mots());

        return preg_replace_callback('/\{([a-z]+)\}/', fn ($m) => '{{'.($rang[$m[1]] + 1).'}}', (string) $this->corps);
    }
}
