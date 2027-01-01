<?php

namespace App\Support;

use App\Models\Trainer;
use App\Models\User;
use Illuminate\Support\Collection;

/** Départements auxquels un étudiant écrit directement depuis la messagerie : ses formateurs, puis les services de l'école. */
class Departements
{
    /** clé => [libellé, à quoi il sert, icône, rôle] */
    public const SERVICES = [
        'pedagogie' => ['Pédagogie', 'Programme, séances, absences, projets', 'fa-chalkboard-user', 'Responsable pédagogique'],
        'scolarite' => ['Scolarité', 'Inscription, dossier, attestations', 'fa-folder-open', 'Responsable administratif'],
        'finances' => ['Finances', 'Versements, reçus, échéances', 'fa-wallet', 'Responsable financier'],
        'certification' => ['Certification', 'Certificat, rapport de fin, éligibilité', 'fa-award', 'Responsable certification'],
        'communication' => ['Communication', 'Publications, événements, visibilité', 'fa-bullhorn', 'Responsable communication'],
        'technique' => ['Support technique', 'Connexion, fichiers, problème sur le site', 'fa-screwdriver-wrench', 'Support technique'],
        'direction' => ['Direction', 'Réclamation ou demande particulière', 'fa-building-columns', 'Direction Générale'],
    ];

    /** Un service sans responsable actif est relevé par la direction, à défaut par l'administrateur : aucun message sans lecteur. */
    private const RELAIS = ['Direction Générale', 'Super Administrateur'];

    /** @return Collection<string, object{cle: string, nom: string, aide: string, icone: string, membres: Collection}> */
    public static function pour(User $etudiant): Collection
    {
        $liste = collect();
        $formations = $etudiant->student?->formations ?? collect();
        $profils = Trainer::with('user')->whereIn('formation_id', $formations->pluck('id'))->get();
        foreach ($formations as $f) {
            $membres = $profils->where('formation_id', $f->id)->pluck('user')->filter(fn ($x) => $x?->status === 'actif')->unique('id')->values();
            $liste['formation-'.$f->id] = self::fiche('formation-'.$f->id, 'Formateurs '.$f->short_name, 'Cours, exercices et corrections', 'fa-pen-ruler', $membres);
        }
        $equipe = User::with('roles')->where('status', 'actif')->whereHas('roles', fn ($q) => $q->whereIn('name', [...array_column(self::SERVICES, 3), ...self::RELAIS]))->orderBy('name')->get();
        $ayant = fn (string $role) => $equipe->filter(fn ($x) => $x->roles->contains('name', $role))->values();
        $relais = collect(self::RELAIS)->map($ayant)->first(fn ($m) => $m->isNotEmpty()) ?? collect();
        foreach (self::SERVICES as $cle => [$nom, $aide, $icone, $role]) {
            $membres = $ayant($role);
            $liste[$cle] = self::fiche($cle, $nom, $aide, $icone, $membres->isNotEmpty() ? $membres : $relais);
        }

        return $liste->filter(fn ($d) => $d->membres->isNotEmpty());
    }

    private static function fiche(string $cle, string $nom, string $aide, string $icone, Collection $membres): object
    {
        return (object) compact('cle', 'nom', 'aide', 'icone', 'membres');
    }

    public static function icone(string $cle): string
    {
        return self::SERVICES[$cle][2] ?? 'fa-pen-ruler';
    }
}
