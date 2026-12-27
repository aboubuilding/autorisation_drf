@extends('documents._page')

@php
    // « Les Établissements … sont tenus » au pluriel, sinon « … est tenu »
    $pluriel = (bool) preg_match('/^(les )?(e|é)tablissements|^ets\b/iu', $b['operateur']);
    $sujet = ($pluriel && ! preg_match('/^les /i', $b['operateur']) ? 'Les ' : '').$b['operateur'];
    $tenu = $pluriel ? 'sont tenus' : 'est tenu';
    $services = 'de l’environnement, des ressources forestières, de la protection côtière et du changement climatique';
    $image = ! empty($b['signature_image']) && Storage::disk('local')->exists($b['signature_image'])
        ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($b['signature_image'])) : null;
@endphp

@section('styles')
    @page { margin: 10mm 17mm 18mm 17mm; }
    body { font-family: "Times-Roman", serif; font-size: 11pt; line-height: 1.12; }
    p { margin: 0 0 4px; }
    .entete { width: 44%; font-size: 8.5pt; text-transform: uppercase; font-weight: bold; }
    .entete img { width: 46mm; }
    .numero { margin: 5px 0; }
    h1 { font-size: 12.5pt; text-decoration: none; margin: 6px auto 8px; width: 62%; }
    ul { list-style-type: square; }
    .quantites { font-style: italic; margin: 4px 0 6px 6mm; }
    .nb { font-size: 10pt; }
    .bas { margin-top: 6px; }
    .bas .copies { padding-top: 14mm; font-size: 9pt; }
    .bas .bloc { width: 55%; text-align: center; font-weight: bold; }
@endsection

@section('services')
    Secrétariat général<br>Direction des Ressources Forestières<br>Division de l’Aménagement Durable<br>des Ressources Forestières
@endsection

@section('corps')
    <p>{{ $b['phrase_quantites'] }}</p>
    <ul class="quantites">
        <li>Quantité totale : {{ $b['qte_totale'] }} ;</li>
        <li>Quantité déjà transportée : {{ $b['qte_deja'] }} ;</li>
        <li>Quantité acquittée : {{ $b['qte_acquittee'] }} ;</li>
        <li>Quantité restante sur l’importation : {{ $b['qte_restante'] }}.</li>
    </ul>
    <p><strong><em>Itinéraire :</em></strong> <strong>{{ mb_strtoupper(str_replace(', ', '-', $b['itineraire'])) }}</strong>.</p>
    <p><strong><em>Véhicule :</em></strong> {{ $b['vehicule'] }}</p>

    <p>{{ $sujet }} {{ $tenu }} de s’acquitter uniquement des taxes de péage.</p>
    @if ($b['prefecture_suivi'])
        <p>Le directeur préfectoral {{ $services }} de {{ $b['prefecture_suivi'] }} est chargé du suivi de l’exécution de la présente autorisation de transport et visera le départ.</p>
    @endif
    <p>{{ $sujet }} {{ $tenu }} d’informer le directeur préfectoral {{ $services }} du lieu de destination des produits pour le suivi du déchargement et/ou dépotage.</p>

    <div class="nb">
        <strong><u>N.B.</u> :</strong>
        <ul>
            <li>L’usage de la photocopie de la présente autorisation est interdit au cours du transport.</li>
            <li>La durée de validité de la présente autorisation est de {{ $b['validite_lettres'] }} ({{ str_pad((string) $b['validite_jours'], 2, '0', STR_PAD_LEFT) }}) jours à compter de sa date de signature.</li>
            @if ($b['prefecture_suivi'])<li>Les véhicules doivent être contrôlés par le DP de {{ $b['prefecture_suivi'] }} à la frontière.</li>@endif
            <li>La présente autorisation de transport n’est pas cessible.</li>
        </ul>
    </div>
@endsection

@section('signature')
    <table class="bas">
        <tr>
            <td class="copies">
                <strong><u>Copie</u> :</strong>
                @foreach ($b['copies'] as $copie)<div>- {{ $copie }}</div>@endforeach
            </td>
            <td class="bloc">
                <div><em>{{ $b['lieu_signature'] }}, le</em> {{ $b['date_signature'] }}</div>
                <div>{{ mb_strtoupper($b['signataire_fonction']) }}</div>
                <div style="height: 24mm">@if ($image)<img src="{{ $image }}" alt="" style="height: 22mm">@endif</div>
                <div><u>{{ $b['signataire'] }}</u></div>
            </td>
        </tr>
    </table>
@endsection
