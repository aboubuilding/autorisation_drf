<?php

namespace App\Jobs;

use App\Models\LotImport;
use App\Services\Reprise\RepriseService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyserLot implements ShouldQueue
{
    use Queueable;

    public $timeout = 3600;

    public function __construct(public int $lotId, public bool $erreurs = false) {}

    public function handle(RepriseService $reprise): void
    {
        $lot = LotImport::findOrFail($this->lotId);
        $reprise->analyser($lot, null, $this->erreurs);
        // Lot de la surveillance : validation automatique (si elle est activée), puis chaque fichier est rangé par type et par année
        if ($reprise->options($lot)['surveillance'] ?? false) {
            $surveillance = app(\App\Services\SurveillanceService::class);
            $surveillance->validerAutomatiquement($lot->refresh());
            $surveillance->classerCoupes();
        }
    }
}
