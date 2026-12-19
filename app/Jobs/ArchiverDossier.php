<?php

namespace App\Jobs;

use App\Services\ArchiveService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;

/** Nouvel essai d'archivage quand le Drive était indisponible (RG13). */
class ArchiverDossier implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public int $backoff = 300;

    public function __construct(public string $type, public int $id) {}

    public function handle(ArchiveService $archive): void
    {
        $classe = Relation::getMorphedModel($this->type);
        if ($dossier = $classe::find($this->id)) {
            $archive->archiver($dossier);
        }
    }
}
