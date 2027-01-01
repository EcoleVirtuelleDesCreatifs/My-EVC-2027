<?php

namespace App\Livewire\Shared;

use App\Livewire\Page;
use App\Models\Student;
use App\Models\User;
use App\Support\Liens;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class Profil extends Page
{
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    /* Champs du dossier étudiant, complétés par l'étudiant lui-même */
    public string $birthDate = '';

    public string $gender = '';

    public string $country = '';

    public string $city = '';

    public string $level = 'Débutant';

    public string $nationality = '';

    public string $district = '';

    public string $occupation = '';

    public string $educationLevel = '';

    public string $disponibilite = '';

    public string $logiciels = '';

    /** Liens vers les réseaux et le portfolio, et personne à prévenir en cas d'urgence. */
    public array $reseaux = [];

    public array $urgence = ['nom' => '', 'lien' => '', 'tel' => '', 'ville' => ''];

    public string $onglet = 'identite';

    private const ONGLETS = [
        'coordonnees' => ['phone', 'country', 'city', 'district', 'occupation', 'educationLevel', 'level', 'disponibilite'],
        'reseaux' => ['reseaux', 'logiciels'], 'urgence' => ['urgence'],
    ];

    public $photo;

    public string $actuel = '';

    public string $nouveau = '';

    public string $nouveau_confirmation = '';

    public function mount(): void
    {
        $u = auth()->user();
        $this->name = (string) $u->name;
        $this->email = (string) $u->email;
        $this->phone = (string) $u->phone;
        if ($s = $u->student) {
            $this->birthDate = (string) ($s->birth_date?->toDateString() ?? '');
            $this->gender = (string) $s->gender;
            $this->country = (string) $s->country;
            $this->city = (string) $s->city;
            $this->level = $s->level ?: 'Débutant';
            $this->nationality = (string) $s->nationality;
            $this->district = (string) $s->district;
            $this->occupation = (string) $s->occupation;
            $this->educationLevel = (string) $s->education_level;
            $this->disponibilite = (string) $s->disponibilite;
            $this->logiciels = (string) $s->logiciels;
            $this->urgence = $s->contactUrgence();
            $this->reseaux = array_merge(array_fill_keys(array_keys(Liens::RESEAUX), ''), $s->liensReseaux());
        }
    }

    public function enregistrer(): void
    {
        $u = auth()->user();
        try {
            $this->verifier($u);
        } catch (ValidationException $e) {
            // Ouvre l'onglet qui contient la première erreur : elle ne reste jamais cachée
            $champ = explode('.', array_key_first($e->errors()))[0];
            $this->onglet = collect(self::ONGLETS)->search(fn ($champs) => in_array($champ, $champs, true)) ?: 'identite';
            throw $e;
        }
        if ($this->photo) {
            if ($u->avatar_path) {
                Storage::disk('public')->delete($u->avatar_path);
            }
            $u->avatar_path = $this->photo->store('avatars', 'public');
        }
        $u->name = trim($this->name);
        $u->email = strtolower(trim($this->email));
        $u->phone = $this->phone ?: null;
        $u->save();
        $u->student?->update([
            'birth_date' => $this->birthDate ?: null, 'gender' => $this->gender ?: null,
            'country' => $this->country ?: null, 'city' => $this->city ?: null, 'level' => $this->level ?: 'Débutant',
            'nationality' => $this->nationality ?: null, 'district' => $this->district ?: null,
            'occupation' => $this->occupation ?: null, 'education_level' => $this->educationLevel ?: null,
            'disponibilite' => $this->disponibilite ?: null, 'logiciels' => trim($this->logiciels) ?: null,
            'reseaux' => array_filter(array_intersect_key($this->reseaux, Liens::RESEAUX)),
            'urgence' => array_map('trim', array_intersect_key($this->urgence, ['nom' => 1, 'lien' => 1, 'tel' => 1, 'ville' => 1])),
        ]);
        $this->reset('photo');
        $this->toast('Profil mis à jour.');
    }

    private function verifier(User $u): void
    {
        $this->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email,'.$u->id,
            'phone' => 'nullable|string|max:30',
            'photo' => 'nullable|image|max:4096',
            'birthDate' => 'nullable|date|before_or_equal:today',
            'gender' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:150',
            'level' => 'nullable|in:Débutant,Intermédiaire,Avancé',
            'nationality' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:150',
            'occupation' => 'nullable|in:Élève,Étudiant(e),Salarié(e),En recherche',
            'educationLevel' => 'nullable|in:Sans diplôme,BEPC,BAC,BTS / BAC+2,Licence / BAC+3,Master / BAC+5,Autre',
            'disponibilite' => 'nullable|in:'.implode(',', Student::DISPONIBILITES),
            'logiciels' => 'nullable|string|max:255',
            'reseaux.*' => 'nullable|string|max:255',
            'urgence.nom' => 'nullable|string|max:120', 'urgence.lien' => 'nullable|string|max:60',
            'urgence.tel' => ['nullable', 'string', 'max:30', 'regex:/^\+?[\d\s().-]{8,}$/'], 'urgence.ville' => 'nullable|string|max:100',
        ], ['urgence.tel.regex' => 'Ce numéro de téléphone n’est pas valide.'], ['name' => 'nom', 'disponibilite' => 'disponibilité', 'logiciels' => 'logiciels', 'reseaux.*' => 'lien', 'urgence.nom' => 'nom', 'urgence.lien' => 'lien avec vous', 'urgence.tel' => 'téléphone', 'urgence.ville' => 'ville', 'email' => 'e-mail', 'phone' => 'téléphone', 'birthDate' => 'date de naissance',
            'gender' => 'genre', 'country' => 'pays', 'city' => 'ville', 'level' => 'niveau',
            'nationality' => 'nationalité', 'district' => 'commune ou quartier', 'occupation' => 'situation actuelle',
            'educationLevel' => 'niveau d\'études']);
        if (! $u->student) {
            return;
        }
        $erreurs = [];
        foreach (array_intersect_key($this->reseaux, Liens::RESEAUX) as $cle => $saisie) {
            if (trim((string) $saisie) === '') {
                $this->reseaux[$cle] = '';
            } elseif ($lien = Liens::profil($cle, (string) $saisie)) {
                $this->reseaux[$cle] = $lien;
            } else {
                $erreurs['reseaux.'.$cle] = 'Ce n’est pas un lien '.Liens::RESEAUX[$cle][0].'. Exemple : '.Liens::RESEAUX[$cle][4];
            }
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    public function changerMotDePasse(): void
    {
        $this->validate(['actuel' => 'required', 'nouveau' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]], [], ['actuel' => 'mot de passe actuel', 'nouveau' => 'nouveau mot de passe']);
        if (! Hash::check($this->actuel, auth()->user()->password)) {
            $this->addError('actuel', 'Le mot de passe actuel est incorrect.');

            return;
        }
        auth()->user()->update(['password' => $this->nouveau]);
        $this->reset('actuel', 'nouveau', 'nouveau_confirmation');
        $this->toast('Mot de passe modifié.');
    }

    public function render()
    {
        return $this->page('livewire.shared.profil', ['u' => auth()->user()->load('student.formations', 'student.candidatures', 'student.promotion', 'student.certificates')], 'Mon profil', 'MY EVC <span class="sep">›</span> Mon profil');
    }
}
