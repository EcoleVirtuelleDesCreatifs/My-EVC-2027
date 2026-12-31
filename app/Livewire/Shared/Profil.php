<?php

namespace App\Livewire\Shared;

use App\Livewire\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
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
        }
    }

    public function enregistrer(): void
    {
        $u = auth()->user();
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
        ], [], ['name' => 'nom', 'email' => 'e-mail', 'phone' => 'téléphone', 'birthDate' => 'date de naissance',
            'gender' => 'genre', 'country' => 'pays', 'city' => 'ville', 'level' => 'niveau',
            'nationality' => 'nationalité', 'district' => 'commune ou quartier', 'occupation' => 'situation actuelle',
            'educationLevel' => 'niveau d\'études']);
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
        ]);
        $this->reset('photo');
        $this->toast('Profil mis à jour.');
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
        return $this->page('livewire.shared.profil', ['u' => auth()->user()->load('student.formations', 'student.promotion', 'student.certificates')], 'Mon profil', 'MY EVC <span class="sep">›</span> Mon profil');
    }
}
