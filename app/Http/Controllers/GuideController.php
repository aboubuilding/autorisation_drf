<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Guides d'utilisation en PDF (docs/GUIDE_*.pdf, hors du dossier public) : chacun télécharge le guide de son profil ;
 * l'administrateur peut télécharger les trois.
 */
class GuideController extends Controller
{
    /** Profil => [fichier, libellé] */
    public const GUIDES = [
        'administrateur' => ['GUIDE_ADMINISTRATEUR.pdf', 'Guide de l’administrateur'],
        'agent_saisie' => ['GUIDE_AGENT.pdf', 'Guide de l’agent de saisie'],
        'directeur' => ['GUIDE_DIRECTEUR.pdf', 'Guide du directeur'],
    ];

    /** Guides que l'utilisateur peut télécharger, dans l'ordre d'affichage. */
    public static function disponibles(User $user): array
    {
        $profils = $user->roleCode() === 'administrateur' ? array_keys(self::GUIDES) : [$user->roleCode()];

        return collect(self::GUIDES)->only($profils)->filter(fn ($g) => is_file(base_path('docs/'.$g[0])))->map(fn ($g) => $g[1])->all();
    }

    public function telecharger(Request $request, ?string $profil = null): BinaryFileResponse
    {
        $disponibles = self::disponibles($request->user());
        $profil ??= array_key_first($disponibles);
        abort_unless($profil !== null && isset($disponibles[$profil]), 403);

        return response()->download(base_path('docs/'.self::GUIDES[$profil][0]), self::GUIDES[$profil][0], ['Content-Type' => 'application/pdf']);
    }
}
