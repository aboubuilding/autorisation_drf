{{-- Navigation par année : nombre de documents par année pour le type choisi (ou tous les types visibles) --}}
@props(['famille'])
@php
    if ($famille === 'historique') {
        // Actes de transport lus dans le Drive (DRF TRANSPORT), retenus et valides, pour l'origine choisie
        $annees = \App\Models\TransportHistorique::where('statut', 'retenu')->where('valide', true)->whereNotNull('annee')
            ->when(request()->filled('categorie'), fn ($q) => $q->where('categorie', request('categorie')))
            ->selectRaw('annee, COUNT(*) as n')->groupBy('annee')->orderByDesc('annee')->pluck('n', 'annee');
        if ($famille === 'transport' && request('origine') !== 'application') {
            // Actes de transport lus dans le Drive, ajoutés à ceux saisis dans l'application
            $drive = \App\Models\TransportHistorique::disponibles()->whereNotNull('annee')
                ->when(request()->filled('type'), fn ($q) => $q->where('type_transport_id', (int) request('type')))
                ->when($ids !== null, fn ($q) => $q->whereIn('type_transport_id', $ids))
                ->selectRaw('annee, COUNT(*) as n')->groupBy('annee')->pluck('n', 'annee');
            $annees = (request('origine') === 'drive' ? collect() : $annees)->toBase();
            foreach ($drive as $a => $n) {
                $annees[$a] = ($annees[$a] ?? 0) + $n;
            }
            $annees = $annees->sortKeysDesc();
        }
    } else {
        $modele = $famille === 'coupe' ? \App\Models\AutorisationCoupe::class : \App\Models\Transport::class;
        $colonne = $famille === 'coupe' ? 'type_autorisation_id' : 'type_transport_id';
        $ids = auth()->user()->idsTypesAutorises();
        $annees = $modele::query()->whereNotNull('annee')
            ->when(request()->filled('type'), fn ($q) => $q->where($colonne, (int) request('type')))
            ->when($ids !== null, fn ($q) => $q->whereIn($colonne, $ids))
            ->selectRaw('annee, COUNT(*) as n')->groupBy('annee')->orderByDesc('annee')->pluck('n', 'annee');
    }
    $route = request()->route()->getName();
@endphp
@if ($annees->count() > 1)
    <nav class="annees mb-3" aria-label="Documents par année">
        <a href="{{ route($route, request()->except(['annee', 'page'])) }}" @class(['btn btn-sm', 'btn-primary' => ! request()->filled('annee'), 'btn-outline-secondary' => request()->filled('annee')])>Toutes</a>
        @foreach ($annees as $annee => $n)
            <a href="{{ route($route, array_merge(request()->except('page'), ['annee' => $annee])) }}" @class(['btn btn-sm', 'btn-primary' => (string) request('annee') === (string) $annee, 'btn-outline-secondary' => (string) request('annee') !== (string) $annee])>{{ $annee }} <span class="badge text-bg-light">{{ \App\Support\Format::nombre($n) }}</span></a>
        @endforeach
    </nav>
@endif
