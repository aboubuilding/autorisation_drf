<?php

namespace App\Jobs;

use App\Models\{Parametre, TransportHistorique};
use App\Services\TransportsHistoriques\TransportsHistoriquesService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Throwable;

/**
 * Vérification du dossier DRF TRANSPORT en tâche de fond : inventaire, lecture des nouveaux fichiers, rangement.
 * L'avancement est noté dans le paramètre « drive.verification » (affiché dans la liste des autorisations de transport).
 */
class LireTransportsHistoriques implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const ETAT = 'drive.verification';

    public $timeout = 3500;

    public $tries = 1;

    public function __construct(public bool $inventorier = true) {}

    /** État courant : etat (en_attente, inventaire, lecture, rangement, terminee, erreur), debut, fin, a_lire, lus, actes, message. */
    public static function etat(): array
    {
        return json_decode((string) Parametre::valeur(self::ETAT), true) ?: ['etat' => 'aucune'];
    }

    public static function noter(array $valeurs): void
    {
        Parametre::definir(self::ETAT, json_encode(array_merge(self::etat(), $valeurs, ['maj' => now()->toDateTimeString()]), JSON_UNESCAPED_UNICODE), 'taches');
    }

    public function handle(TransportsHistoriquesService $service): void
    {
        try {
            $actesAvant = (int) (self::etat()['actes_avant'] ?? TransportHistorique::disponibles()->count());
            if ($this->inventorier) {
                self::noter(['etat' => 'inventaire', 'actes_avant' => $actesAvant]);
                $r = $service->inventorier();
                self::noter(['trouves' => $r['trouves'], 'nouveaux' => $r['nouveaux']]);
            }
            $aLire = $service->restants();
            self::noter(['etat' => 'lecture', 'a_lire' => $aLire, 'lus' => 0]);
            $service->lire(null, 45 * 60, fn ($n) => self::noter(['lus' => $n]));
            if ($service->restants() > 0) {
                self::noter(['etat' => 'lecture', 'a_lire' => $service->restants()]);
                self::dispatch(false);

                return;
            }
            self::noter(['etat' => 'rangement', 'lus' => $aLire]);
            $service->classer(10 * 60);
            self::noter(['etat' => 'terminee', 'fin' => now()->toDateTimeString(), 'actes' => TransportHistorique::disponibles()->count() - $actesAvant]);
        } catch (Throwable $e) {
            self::noter(['etat' => 'erreur', 'fin' => now()->toDateTimeString(), 'message' => $e->getMessage()]);
            throw $e;
        }
    }
}
