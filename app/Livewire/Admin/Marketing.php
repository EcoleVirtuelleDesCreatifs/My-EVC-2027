<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\SiteVisit;

class Marketing extends Page
{
    public string $ga4 = '';

    public string $pixel = '';

    public function mount(): void
    {
        $this->ga4 = (string) Setting::get('ga4_measurement_id', config('services.analytics.ga4'));
        $this->pixel = (string) Setting::get('meta_pixel_id', config('services.analytics.meta_pixel'));
    }

    public function enregistrer(): void
    {
        $this->validate([
            'ga4' => 'nullable|regex:/^G-[A-Z0-9]{6,10}$/',
            'pixel' => 'nullable|digits_between:15,16',
        ], ['ga4.regex' => 'L\'ID de mesure GA4 doit avoir la forme G-XXXXXXXXXX.', 'pixel.digits_between' => 'L\'ID Meta Pixel comporte 15 ou 16 chiffres (Events Manager → Paramètres → ID du pixel).'], ['ga4' => 'ID de mesure GA4', 'pixel' => 'ID Meta Pixel']);
        Setting::put('ga4_measurement_id', $this->ga4 ?: null);
        Setting::put('meta_pixel_id', $this->pixel ?: null);
        AuditLog::record('Marketing : identifiants de suivi modifiés');
        $this->toast('Connexions enregistrées. Le bandeau de consentement s’affiche dès qu’un outil est configuré.');
    }

    public function render()
    {
        return $this->page('livewire.admin.marketing', [
            'visites30j' => SiteVisit::where('created_at', '>=', now()->subDays(30))->count(),
            'visites7j' => SiteVisit::where('created_at', '>=', now()->subDays(7))->count(),
        ], 'Marketing', 'Administration <span class="sep">›</span> Marketing');
    }
}
