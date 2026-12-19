@extends('documents._page')

@section('services')
    <strong>SECRÉTARIAT GÉNÉRAL</strong><br>Direction des Ressources Forestières<br>Division des Aménagements et de la Protection Forestière
@endsection

@section('corps')
    <p>{{ $b['phrase_quantites'] }}</p>
    <ul>
        <li>Quantité totale : {{ $b['qte_totale'] }} ;</li>
        <li>Quantité déjà transportée : {{ $b['qte_deja'] }} ;</li>
        <li>Quantité acquittée : {{ $b['qte_acquittee'] }} ;</li>
        <li>@yield('libelle_restant', 'Quantité restante sur l’importation') : {{ $b['qte_restante'] }}.</li>
    </ul>
    @if ($b['provenance'])<p><strong>@yield('libelle_provenance', 'Provenance') :</strong> {{ $b['provenance'] }}.</p>@endif
    <p><strong>Itinéraire :</strong> {{ $b['itineraire'] }}.</p>
    @if ($b['vehicule'])<p><strong>Véhicule :</strong> {{ $b['vehicule'] }}.</p>@endif

    @section('obligations')
        <p>Le bénéficiaire est tenu de s’acquitter des taxes de péage en vigueur le long de l’itinéraire.</p>
        @if ($b['prefecture_suivi'])
            <p>Le directeur préfectoral chargé des ressources forestières de {{ $b['prefecture_suivi'] }} est chargé du suivi de la présente autorisation.</p>
        @endif
        <p>Le bénéficiaire informera la direction préfectorale du lieu de destination de l’arrivée des produits.</p>
    @show

    <div class="nb">
        <strong><u>N.B.</u> :</strong>
        <ul>
            @section('nb')
                <li>La photocopie de la présente autorisation est interdite.</li>
                <li>La présente autorisation est valable pour {{ $b['validite_lettres'] }} ({{ $b['validite_jours'] }}) jours à compter de la date de signature.</li>
                <li>Les véhicules sont soumis au contrôle à la frontière.</li>
                <li>La présente autorisation n’est pas cessible.</li>
            @show
        </ul>
    </div>
@endsection
