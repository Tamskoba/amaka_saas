<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserSession;
use App\Models\ResponseSet;
use App\Services\Synthesis\DetailedSynthesisBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DetailedSynthesisPdfController extends Controller
{
    public function __invoke(
        Request $request,
        int $user,
        int $session
    ) {
        // Récupérer l'utilisateur avec les mêmes restrictions
        // que dans le composant Livewire.
        $selectedUser = User::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('is_deleted', false)
                    ->orWhereNull('is_deleted');
            })
            ->whereIn('role', [
                'admin',
                'micronutritionniste',
                'client',
            ])
            ->findOrFail($user);

        // Vérifier les autorisations.
        Gate::authorize('functional-synthesis.view', $selectedUser);

        // Vérifier que la session appartient bien à cet utilisateur.
        $selectedSession = UserSession::query()
            ->where('user_id', $selectedUser->id)
            ->findOrFail($session);

        // Charger les questionnaires et les réponses.
        $responseSets = ResponseSet::query()
            ->where('user_id', $selectedUser->id)
            ->where('session_id', $selectedSession->id)
            ->with([
                'form.sections.questions.options',
                'answers.question.options',
                'answers.question.section',
            ])
            ->orderBy('form_id')
            ->orderBy('id')
            ->get();

        // Construire la synthèse détaillée.
        $detailedSynthesis = app(
            DetailedSynthesisBuilder::class
        )->build($responseSets);

        // Récupérer l'état de la case de traçabilité.
        $showMetadata = $request->boolean('showMetadata');

        // Générer le PDF.
        $pdf = Pdf::loadView(
            'pdf.synthesis.detailed',
            [
                'user' => $selectedUser,
                'session' => $selectedSession,
                'synthesis' => $detailedSynthesis,
                'showMetadata' => $showMetadata,
                'exportedAt' => now(),
            ]
        )->setPaper('a4', 'portrait');

        $filename = 'synthese-detaillee-session-'
            . $selectedSession->session_number
            . '-' . $selectedUser->id
            . '.pdf';

        // Téléchargement HTTP direct, hors Livewire.
        return $pdf->download($filename);
    }
}