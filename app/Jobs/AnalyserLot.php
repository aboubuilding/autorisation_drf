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
        $reprise->analyser(LotImport::findOrFail($this->lotId), null, $this->erreurs);
    }
}
