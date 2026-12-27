@props(['lignes', 'couleur' => 'transport', 'visibles' => 6])
{{-- Classement en barres horizontales : libellé, valeur et précision toujours lisibles en texte. --}}
@php $lignes = collect($lignes)->values(); $max = max(1, (int) $lignes->max('valeur')); @endphp
@if ($lignes->isEmpty())
    <p class="drf-vide mb-0">Aucune donnée.</p>
@else
    @foreach ([$lignes->take($visibles), $lignes->slice($visibles)] as $i => $groupe)
        @continue($groupe->isEmpty())
        @if ($i)<details class="barres-suite"><summary>Voir les {{ $groupe->count() }} autres</summary>@endif
        <ul class="barres barres-{{ $couleur }}">
            @foreach ($groupe as $l)
                <li>
                    <div class="barres-tete">
                        @if ($l->lien)<a href="{{ $l->lien }}">{{ $l->libelle }}</a>@else<span>{{ $l->libelle }}</span>@endif
                        <strong>{{ \App\Support\Format::nombre($l->valeur) }}</strong>
                    </div>
                    <div class="barres-piste"><span style="width: {{ round(100 * $l->valeur / $max, 1) }}%"></span></div>
                    @if ($l->note)<div class="sous-texte">{{ $l->note }}</div>@endif
                </li>
            @endforeach
        </ul>
        @if ($i)</details>@endif
    @endforeach
@endif
