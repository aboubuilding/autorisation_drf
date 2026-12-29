<?php

namespace App\Support;

use App\Models\{TransportHistorique, TypeAutorisation, User};
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Menu principal de config/menu.php, avec un sous-menu par type de document actif. */
class Menu
{
    public static function pour(User $user): array
    {
        $ids = $user->idsTypesAutorises();
        // Types actifs, et types inactifs qui ont des documents (types découverts à la reprise) : consultation seulement
        // dont les types des actes de transport lus dans le Drive : le menu suit ce que contient le Drive
        $avecDocuments = Cache::remember('menu.types_avec_documents', 300, fn () => \App\Models\AutorisationCoupe::distinct()->pluck('type_autorisation_id')
            ->concat(\App\Models\Transport::distinct()->pluck('type_transport_id'))
            ->concat(TransportHistorique::disponibles()->distinct()->pluck('type_transport_id'))->filter()->unique()->values()->all());
        $types = TypeAutorisation::where(fn ($q) => $q->where('actif', true)->orWhereIn('id', $avecDocuments))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('famille')
            ->orderByRaw("code IN ('AUTRE_ACTE', 'TRANSPORT_AUTRE')")->orderBy('id')->get();

        $parType = $types->groupBy(fn ($t) => $t->famille->value)->map(fn ($liste) => $liste->map(function (TypeAutorisation $type) {
            $base = $type->famille->value === 'coupe' ? 'coupes' : 'transports';

            return ['groupe' => self::libelle($type), 'entrees' => array_values(array_filter([
                $type->actif ? ['Nouveau document', "$base.create", ['type' => $type->id], 'brouillon.gerer'] : null,
                ['Documents par année', "$base.index", ['type' => $type->id], 'consulter'],
            ]))];
        })->all());
        $contexte = self::familleCourante();

        return array_map(function (array $menu) use ($parType, $contexte) {
            [$libelle, $icone, $motif, $entrees] = $menu;
            $famille = $menu[4] ?? null;
            $entrees = collect($entrees)->flatMap(fn ($e) => match ($e) {
                'types' => $parType[$famille] ?? [], default => [$e],
            })->all();

            $actif = $famille ? ($contexte === $famille || ($contexte === null && request()->routeIs(...explode('|', $motif))))
                : request()->routeIs(...explode('|', $motif)) && ! ($contexte === 'coupe' && request()->routeIs('citees.*'));
            if (request()->route('ressource') === 'utilisateurs') {
                $actif = $libelle === 'Administration';
            }

            return [$libelle, $icone, $actif, $entrees];
        }, config('menu'));
    }

    /** Famille (coupe ou transport) de la page affichée, d'après la route, le paramètre famille ou le type. */
    public static function familleCourante(): ?string
    {
        $r = request();
        $famille = $r->route('famille') ?? $r->query('famille');
        if (in_array($famille, ['coupe', 'transport'], true)) {
            return $famille;
        }
        if ($r->routeIs('coupes.*')) {
            return 'coupe';
        }
        if ($r->routeIs('transports.*', 'transports-historiques.*')) {
            return 'transport';
        }
        // Coupes citées par les transports : menu des coupes ; importations reconstituées : menu Importations et quotas
        if ($r->routeIs('citees.*')) {
            $citee = $r->route('citee');
            $nature = $citee instanceof \App\Models\AutorisationCitee ? $citee->nature : $r->query('nature', 'coupe');

            return $nature === 'coupe' ? 'coupe' : null;
        }
        if ($r->routeIs('masse.*') && $r->integer('type')) {
            return TypeAutorisation::find($r->integer('type'))?->famille->value;
        }

        return null;
    }

    public static function libelle(TypeAutorisation $type): string
    {
        $court = preg_replace(['/^Renouvellement d’autorisation de /u', '/^(Transport de |Autorisation de )/u'], ['Renouvellement de ', ''], $type->libelle);

        return $type->champ('libelle_menu') ?: Str::ucfirst($court);
    }
}
