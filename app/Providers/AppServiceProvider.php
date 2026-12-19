<?php

namespace App\Providers;

use App\Models;
use App\Policies\{DossierPolicy, SourcePolicy};
use Illuminate\Auth\Events\{Failed, Login, Logout};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\{Blade, Event, Gate};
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
        ]);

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
}
