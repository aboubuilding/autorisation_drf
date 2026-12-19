<?php

use App\Models\{AutorisationCoupe, Parametre, Transport};
use App\Services\{ArchiveService, ConsolidationService, DepotService, RapprochementService};
use Illuminate\Support\Facades\{Artisan, Schedule};

Artisan::command('drf:depot', function (DepotService $depot) {
    $this->info($depot->scanner().' nouveau(x) document(s).');
})->purpose('Relève la boîte de dépôt');

Artisan::command('drf:archiver', function (ArchiveService $archive) {
    $n = 0;
    foreach ([Transport::class, AutorisationCoupe::class] as $classe) {
        foreach ($classe::emis()->whereNull('chemin_archive')->where('source', 'application')->with('type')->lazyById() as $dossier) {
            $archive->archiverSansEchec($dossier);
            $n++;
        }
    }
    Parametre::definir('tache.archivage', now()->toDateTimeString(), 'taches');
    $this->info("$n dossier(s) relancé(s).");
})->purpose('Relance les archivages en attente');

Artisan::command('drf:rapprocher', function (RapprochementService $rapprochement) {
    $this->info($rapprochement->executer().' anomalie(s) ouverte(s).');
})->purpose('Compare la base et le Drive');

Artisan::command('drf:consolider', function (ConsolidationService $consolidation) {
    foreach ($consolidation->dossiers() as $d) {
        $e = $consolidation->executer($d['chemin'], $d['poste']);
        $this->info("{$d['chemin']} : {$e->importes} importé(s), ".count($e->erreurs ?? []).' erreur(s).');
    }
})->purpose('Consolide les dossiers des postes');

Artisan::command('drf:sauvegarder', function (\App\Services\SauvegardeService $sauvegardes) {
    $this->info($sauvegardes->lancer());
})->purpose('Sauvegarde la base vers le Drive');

Schedule::command('drf:sauvegarder')->dailyAt('12:30');
Schedule::command('drf:depot')->cron('*/'.max(1, min(59, (int) config('drf.inbox_scan_minutes'))).' * * * *')->withoutOverlapping();
Schedule::command('drf:archiver')->everyTenMinutes()->withoutOverlapping();
Schedule::command('drf:rapprocher')->dailyAt('12:00');
Schedule::command('drf:consolider')->dailyAt('13:00')->when(fn () => config('drf.mode') === 'central' && Parametre::valeur('consolidation_planifiee'));
Schedule::command('queue:work --stop-when-empty --timeout=3600')->everyMinute()->withoutOverlapping();
