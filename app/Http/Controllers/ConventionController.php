<?php

namespace App\Http\Controllers;

use App\Models\Convention;
use App\Models\ConventionFile;
use App\Models\Setting;
use App\Services\ConventionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** E-convention : document officiel rempli, fichiers déposés et avis de validation. */
class ConventionController extends Controller
{
    /** Convention officielle remplie avec les réponses de l'étudiant (« ?voir=1 » : aperçu dans le navigateur). */
    public function pdf(Request $request, Convention $convention, ConventionService $svc)
    {
        $this->autoriser($request, $convention);
        $nom = 'convention-de-stage-'.$convention->student->matricule.'.pdf';

        return response($svc->pdf($convention), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => ($request->boolean('voir') ? 'inline' : 'attachment').'; filename="'.$nom.'"']);
    }

    /** Fiche de notation à remettre au maître de stage. */
    public function fiche(Request $request, Convention $convention, ConventionService $svc)
    {
        $this->autoriser($request, $convention);
        abort_unless($convention->filled_at, 404, 'Enregistrez d’abord votre convention.');

        return response($svc->fiche($convention), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => ($request->boolean('voir') ? 'inline' : 'attachment').'; filename="fiche-de-notation-'.$convention->student->matricule.'.pdf"']);
    }

    /** Modèle vierge (« ?voir=1 » : lecture dans le navigateur). */
    public function modele(Request $request)
    {
        return $request->boolean('voir') ? response()->file(ConventionService::modele(), ['Content-Type' => 'application/pdf'])
            : response()->download(ConventionService::modele(), 'convention-de-stage-evc.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function fichier(Request $request, ConventionFile $file)
    {
        $this->autoriser($request, $file->convention);
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'Ce fichier n’est plus disponible. Contactez l’administration.');
        if ($request->boolean('voir') && ($mime = $file->inlineMime())) {
            return response()->file(Storage::disk('local')->path($file->path), ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    /** Avis de validation de l'EVC, avec cachet : seulement pour une convention validée. */
    public function validation(Request $request, Convention $convention)
    {
        $this->autoriser($request, $convention);
        abort_unless($convention->number && $convention->validated_at, 404, 'Cette convention n’est pas encore validée.');
        $convention->load('student.user', 'student.promotion', 'formation', 'validator');
        $data = ['c' => $convention, 'director' => Setting::get('director'), 'email' => Setting::get('school_email'), 'phone' => Setting::get('phone'),
            'address' => Setting::get('address'), 'rccm' => Setting::get('rccm')];

        return Pdf::loadView('pdf.convention-validation', $data)->setPaper('a4')->stream('validation-'.$convention->number.'.pdf');
    }

    private function autoriser(Request $request, Convention $convention): void
    {
        $u = $request->user();
        abort_unless($u->id === $convention->student->user_id || $u->can('admin.certificats'), 403);
    }
}
