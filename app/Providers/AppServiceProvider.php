<?php

namespace App\Providers;

use App\Models;
use App\Policies\{DossierPolicy, SourcePolicy};
use Illuminate\Auth\Events\{Failed, Login, Logout};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Pagination\Paginator;
use League\Flysystem\Filesystem;
use Illuminate\Support\Facades\{Blade, Event, Gate, Storage};
use Illuminate\Support\ServiceProvider;
use App\Services\AuditService;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => Models\User::class, 'transport' => Models\Transport::class, 'autorisation_coupe' => Models\AutorisationCoupe::class,
            'autorisation_source' => Models\AutorisationSource::class, 'quittance' => Models\Quittance::class,
            'document_entrant' => Models\DocumentEntrant::class, 'operateur' => Models\Operateur::class,
            'poste' => Models\Poste::class, 'type_autorisation' => Models\TypeAutorisation::class, 'parametre' => Models\Parametre::class,
            'signataire' => Models\Signataire::class, 'structure_suivi' => Models\StructureSuivi::class,
            'destinataire_copie' => Models\DestinataireCopie::class, 'produit' => Models\Produit::class,
            'itineraire' => Models\Itineraire::class, 'essence' => Models\Essence::class, 'lot_import' => Models\LotImport::class,
            'transport_historique' => Models\TransportHistorique::class,
        ]);

        // Requêtes N+1 : hors production, tout chargement paresseux d'une relation est signalé. Les tests échouent
        // (l'oubli d'un with() est corrigé avant livraison) ; en développement, il est journalisé sans bloquer la page.
        Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $modele, string $relation) => \Illuminate\Support\Facades\Log::channel('n_plus_un')
                ->warning('Chargement paresseux : '.$modele::class.'::'.$relation, ['url' => request()?->fullUrl()]));
        }

        $this->appliquerParametres();

        // Mode API : archive directement dans Google Drive avec un compte de service
        Storage::extend('gdrive', function ($app, array $config) {
            $client = new \Google\Client;
            $client->setAuthConfig($config['service_account']);
            $client->addScope(\Google\Service\Drive::DRIVE);
            $adapter = new \Masbug\Flysystem\GoogleDriveAdapter(new \Google\Service\Drive($client), $config['root'],
                ['sharedFolderId' => $config['folder_id']]);

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });

        Gate::policy(Models\Transport::class, DossierPolicy::class);
        Gate::policy(Models\AutorisationCoupe::class, DossierPolicy::class);
        Gate::policy(Models\AutorisationSource::class, SourcePolicy::class);

        Paginator::useBootstrapFive();
        Blade::directive('date', fn ($e) => "<?php echo \\App\\Support\\Format::date($e); ?>");
        Blade::directive('nombre', fn ($e) => "<?php echo \\App\\Support\\Format::nombre($e); ?>");

        Event::listen(Login::class, function (Login $e) {
            $e->user->forceFill(['dernier_acces_le' => now()])->saveQuietly();
            AuditService::noter('connexion', $e->user, userId: $e->user->id);
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user && AuditService::noter('deconnexion', $e->user, userId: $e->user->id));
        Event::listen(Failed::class, fn (Failed $e) => AuditService::noter('echec_connexion', $e->user, null,
            ['email' => $e->credentials['email'] ?? null]));
    }

    private function appliquerParametres(): void
    {
        try {
            Models\Parametre::viderCache(); // nouvelle application (requête, commande, test) : paramètres relus
            foreach (['poste_code', 'mode', 'archive_driver', 'inbox_scan_minutes'] as $cle) {
                if (filled($valeur = Models\Parametre::valeur($cle))) {
                    config(["drf.$cle" => $cle === 'inbox_scan_minutes' ? (int) $valeur : $valeur]);
                }
            }
            if (Models\Parametre::valeur('archive_driver') === 'gdrive') {
                config(['filesystems.disks.archive' => ['driver' => 'gdrive', 'root' => 'Autorisations', 'throw' => true] + config('drf.gdrive')]);
            } elseif (filled($racine = Models\Parametre::valeur('archive_racine'))) {
                config(['filesystems.disks.archive' => ['driver' => 'local', 'root' => $racine, 'throw' => true]]);
            }
        } catch (\Throwable) {
            // Base absente (installation) : les valeurs du fichier .env s'appliquent
        }
    }
}
