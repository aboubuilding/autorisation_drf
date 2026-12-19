<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\{JsonResponse, Request};

abstract class Controller
{
    use AuthorizesRequests;

    /** Réponse AJAX normalisée ; avec $redirect, le message est affiché sur la page d'arrivée. */
    protected function ok(string $message, array $data = [], ?string $redirect = null): JsonResponse
    {
        if ($redirect) {
            session()->flash('succes', $message);
            $data['redirect'] = $redirect;
        }

        return response()->json(['success' => true, 'message' => $message, 'errors' => (object) [], 'data' => (object) $data]);
    }

    /** Page de liste : page complète, ou le seul fragment en AJAX (pagination, tri, filtres). */
    protected function liste(Request $request, string $page, string $fragment, array $donnees)
    {
        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => '', 'errors' => (object) [],
                'data' => ['html' => view($fragment, $donnees)->render()]]);
        }

        return view($page, $donnees + ['fragment' => $fragment]);
    }
}
