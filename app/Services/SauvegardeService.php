<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Parametre;
use Illuminate\Support\Facades\{File, Process};

/** Sauvegarde MySQL vers _SAUVEGARDES/<Poste>/ du disque d'archive. */
class SauvegardeService
{
    public function __construct(private ArchiveService $archive) {}

    public function dossier(): string
    {
        return '_SAUVEGARDES/'.preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) config('drf.poste_code'));
    }

    public function lancer(): string
    {
        $db = config('database.connections.'.config('database.default'));
        $tmp = tempnam(sys_get_temp_dir(), 'drfsql');
        try {
            // Le mot de passe passe par l'environnement, jamais par la ligne de commande
            $r = Process::timeout(900)->env(['MYSQL_PWD' => (string) $db['password']])->run([config('drf.mysqldump'),
                '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], '--single-transaction', '--routines',
                '--default-character-set=utf8mb4', '--result-file='.$tmp, $db['database']]);
            if (! $r->successful() || ! filesize($tmp)) {
                throw new RegleMetier('La sauvegarde a échoué : '.mb_substr(trim($r->errorOutput()) ?: 'mysqldump introuvable (MYSQLDUMP_PATH).', 0, 300));
            }
            $chemin = $this->dossier().'/drf-'.now()->format('Ymd-His').'.sql';
            $flux = fopen($tmp, 'r');
            $this->archive->disque()->writeStream($chemin, $flux);
            is_resource($flux) && fclose($flux);
        } finally {
            File::delete($tmp);
        }
        Parametre::definir('tache.sauvegarde', now()->toDateTimeString(), 'taches');
        AuditService::noter('sauvegarde', null, null, ['chemin' => $chemin]);

        return $chemin;
    }

    /** @return array<int, array{nom: string, chemin: string, taille: int, date: int}> */
    public function liste(): array
    {
        $disque = $this->archive->disque();

        return collect($disque->files($this->dossier()))->filter(fn ($f) => str_ends_with($f, '.sql'))->sortDesc()->take(30)
            ->map(fn ($f) => ['nom' => basename($f), 'chemin' => $f, 'taille' => $disque->size($f), 'date' => $disque->lastModified($f)])->values()->all();
    }
}
