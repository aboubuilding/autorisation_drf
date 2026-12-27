<?php

use App\Exceptions\RegleMetier;
use App\Http\Middleware\CompteActif;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\{PermissionMiddleware, RoleMiddleware};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['actif' => CompteActif::class, 'permission' => PermissionMiddleware::class, 'role' => RoleMiddleware::class]);
        // Un visiteur qui ouvre l'application voit d'abord la présentation
        $middleware->redirectGuestsTo(fn ($request) => $request->path() === '/' ? route('presentation') : route('connexion'));
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Réponses AJAX : { success, message, errors, data }
        $json = fn (string $message, int $code, array $erreurs = []) => response()->json(
            ['success' => false, 'message' => $message, 'errors' => (object) $erreurs, 'data' => null], $code);

        $exceptions->render(function (ValidationException $e, Request $request) use ($json) {
            if ($request->expectsJson()) {
                return $json('Veuillez corriger les champs signalés.', 422, $e->errors());
            }
        });
        $exceptions->render(function (RegleMetier $e, Request $request) use ($json) {
            return $request->expectsJson()
                ? $json($e->getMessage(), 422, $e->erreurs ? ['regles' => $e->erreurs] : [])
                : back()->withInput()->with('erreur', $e->getMessage());
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($json) {
            if ($request->expectsJson()) {
                $code = $e->getStatusCode();

                return $json(match ($code) {
                    403 => 'Vous n’avez pas le droit d’effectuer cette action.',
                    404 => 'Élément introuvable.',
                    419 => 'Session expirée : rechargez la page.',
                    429 => 'Trop de tentatives, patientez un instant.',
                    default => $e->getMessage() ?: 'Erreur.',
                }, $code);
            }
        });
        $exceptions->dontReport(RegleMetier::class);
    })->create();
