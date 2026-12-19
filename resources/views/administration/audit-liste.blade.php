@php $routes = ['transport' => 'transports.show', 'coupe' => 'coupes.show', 'autorisation_coupe' => 'coupes.show', 'source' => 'sources.show', 'autorisation_source' => 'sources.show', 'lot_import' => 'reprise.show']; @endphp
<x-table-drf :lignes="$lignes" vide="Aucune entrée.">
    <x-slot:entetes><th><x-tri cle="date">Date</x-tri></th><th>Utilisateur</th><th>Poste</th><th><x-tri cle="action">Action</x-tri></th><th>Objet</th><th>Avant et après</th></x-slot:entetes>
    @foreach ($lignes as $j)
        <tr><td>{{ \App\Support\Format::dateHeure($j->created_at) }}</td><td>{{ $j->user?->name ?? 'système' }}</td><td>{{ $j->poste_code }}</td><td>{{ $j->action }}</td>
            <td>@if ($j->objet_type && isset($routes[$j->objet_type]))<a href="{{ route($routes[$j->objet_type], $j->objet_id) }}">{{ $j->objet_type }} {{ $j->objet_id }}</a>@else{{ $j->objet_type }} {{ $j->objet_id }}@endif</td>
            <td>@if ($j->avant || $j->apres)<details><summary>Voir</summary>
                @if ($j->avant)<div class="sous-texte text-break">Avant : {{ json_encode($j->avant, JSON_UNESCAPED_UNICODE) }}</div>@endif
                @if ($j->apres)<div class="sous-texte text-break">Après : {{ json_encode($j->apres, JSON_UNESCAPED_UNICODE) }}</div>@endif
            </details>@endif</td></tr>
    @endforeach
</x-table-drf>
