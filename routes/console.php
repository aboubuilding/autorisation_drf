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

Artisan::command('drf:transports-historiques {--inventaire} {--lire} {--classer} {--liens : autorisations de coupe et d’importation citées, quittances et quotas} {--limite=} {--minutes=}', function (\App\Services\TransportsHistoriques\TransportsHistoriquesService $service) {
    $tout = ! $this->option('inventaire') && ! $this->option('lire') && ! $this->option('classer') && ! $this->option('liens');
    if ($tout || $this->option('inventaire')) {
        $r = $service->inventorier();
        $this->info("Inventaire : {$r['trouves']} fichier(s) de transport, {$r['nouveaux']} nouveau(x) à lire.");
    }
    if ($tout || $this->option('lire')) {
        $secondes = $this->option('minutes') ? 60 * (int) $this->option('minutes') : null;
        $n = $service->lire($this->option('limite') ? (int) $this->option('limite') : null, $secondes, fn ($n) => $this->line("  $n fichier(s) lu(s)…"));
        $this->info("Lecture : $n fichier(s) lu(s), {$service->restants()} restant(s).");
    }
    if ($tout || $this->option('classer')) {
        $secondes = $this->option('minutes') ? 60 * (int) $this->option('minutes') : null;
        $this->info('Rangement : '.$service->classer($secondes).' fichier(s) copié(s) dans '.\App\Services\TransportsHistoriques\TransportsHistoriquesService::RANGEMENT.'.');
    }
    if ($this->option('liens')) {
        $this->info('Liens : '.app(\App\Services\TransportsHistoriques\AutorisationsCiteesService::class)->reconstituer().' autorisation(s) de coupe ou d’importation citée(s).');
    }
})->purpose('Lit les dossiers de transport du Drive, relie les transports aux autorisations citées et range une copie par sous-dossier et par année');

Artisan::command('drf:surveiller {--complet : contrôle aussi les fichiers déjà connus, pour reprendre ceux qui ont été modifiés}', function (\App\Services\SurveillanceService $surveillance) {
    $r = $surveillance->executer((bool) $this->option('complet'), function (string $dossier, array $r) {
        $this->info($dossier === 'coupes'
            ? "Coupes : {$r['nouveaux']} fichier(s) nouveau(x) ou modifié(s), {$r['ajoutes']} ajouté(s) à la reprise".($r['lots'] ? ' (lot(s) n° '.implode(', ', $r['lots']).')' : '').", {$r['deja']} déjà présent(s), {$r['ranges']} rangé(s) dans COUPES."
            : "Anciens transports : {$r['nouveaux']} nouveau(x), {$r['lus']} lu(s), {$r['ranges']} rangé(s), {$r['restants']} restant(s).");
    });
    if (! empty($r['occupe'])) {
        $this->warn('Un passage est déjà en cours.');
    }
})->purpose('Détecte les fichiers ajoutés dans les dossiers des coupes et des anciens transports');

Artisan::command('drf:sauvegarder', function (\App\Services\SauvegardeService $sauvegardes) {
    $this->info($sauvegardes->lancer());
})->purpose('Sauvegarde la base vers le Drive');

Schedule::command('drf:sauvegarder')->dailyAt('12:30');
Schedule::command('drf:depot')->cron('*/'.max(1, min(59, (int) config('drf.inbox_scan_minutes'))).' * * * *')->withoutOverlapping();
Schedule::command('drf:archiver')->everyTenMinutes()->withoutOverlapping();
Schedule::command('drf:rapprocher')->dailyAt('12:00');
// Nouveaux fichiers du dossier des anciens transports : chaque nuit, lus et rangés
// Dossiers surveillés (coupes, anciens transports) : tout fichier ajouté est détecté
// L'intervalle est lu au démarrage : base pas encore installée → 15 minutes
$minutesSurveillance = rescue(fn () => (int) Parametre::valeur('surveillance_minutes'), 0, false) ?: 15;
Schedule::command('drf:surveiller')->cron('*/'.max(5, min(59, $minutesSurveillance)).' * * * *')->withoutOverlapping(120)->runInBackground()
    ->when(fn () => filled(Parametre::valeur('coupes_surveillees_racine')) || filled(Parametre::valeur('transports_historiques_racine')));
Schedule::command('drf:surveiller --complet')->dailyAt('02:00')->withoutOverlapping(180)->runInBackground()
    ->when(fn () => filled(Parametre::valeur('coupes_surveillees_racine')) || filled(Parametre::valeur('transports_historiques_racine')));
Schedule::command('drf:consolider')->dailyAt('13:00')->when(fn () => config('drf.mode') === 'central' && Parametre::valeur('consolidation_planifiee'));
Schedule::command('queue:work --stop-when-empty --timeout=3600')->everyMinute()->withoutOverlapping();
