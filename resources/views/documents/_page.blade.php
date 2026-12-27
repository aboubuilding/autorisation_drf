@php
    $entete = public_path('app/assets/img/entete-ministere.png');
    $signature = ! empty($b['signature_image']) && Storage::disk('local')->exists($b['signature_image'])
        ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($b['signature_image'])) : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $b['numero_complet'] }}</title>
<style>
    @page { margin: 12mm 18mm 20mm 18mm; }
    body { font-family: "DejaVu Serif", serif; font-size: 10.5pt; line-height: 1.4; color: #000; }
    p { margin: 0 0 6px; text-align: justify; }
    ul { margin: 0 0 6px; padding-left: 16px; }
    li { text-align: justify; margin-bottom: 2px; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    .centre { text-align: center; }
    .entete { width: 46%; text-align: center; font-size: 8.5pt; }
    .entete img { width: 58mm; }
    .numero { font-weight: bold; margin: 8px 0; }
    h1 { font-size: 13pt; text-align: center; text-transform: uppercase; text-decoration: underline; margin: 10px 0; }
    .signature { margin-left: 52%; text-align: center; margin-top: 10px; }
    .signature img { height: 22mm; }
    .copies { font-size: 8.5pt; margin-top: 8px; }
    .nb { font-size: 9pt; }
    .pied { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 8pt; border-top: 1px solid #000; padding-top: 3px; }
    .filigrane { position: fixed; top: 40%; left: 0; right: 0; text-align: center; font-size: 60pt; color: #bbb; transform: rotate(-30deg); }
    .qr { position: fixed; bottom: 2mm; left: 0; width: 22mm; }
    @yield('styles')
</style>
</head>
<body>
    @if ($b['annule'])<div class="filigrane">ANNULÉE</div>@elseif ($b['brouillon'])<div class="filigrane">BROUILLON</div>@endif
    <div class="pied">
        {{ $direction['adresse'] }} @if ($direction['boite_postale'])— {{ $direction['boite_postale'] }}@endif
        @if ($direction['telephone'])— Tél. : {{ $direction['telephone'] }}@endif
        @if ($direction['fax'])— Fax : {{ $direction['fax'] }}@endif
        @if ($direction['email'])— E-mail : {{ $direction['email'] }}@endif
    </div>
    @if ($b['qr'])<img class="qr" src="{{ $b['qr'] }}" alt="Code de vérification">@endif

    <table>
        <tr>
            <td class="entete">
                @if (is_file($entete))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($entete)) }}" alt="République togolaise">@endif
                <div>@yield('services')</div>
            </td>
            <td></td>
        </tr>
    </table>

    <div class="numero">N° {{ $b['numero'] }}{{ str_starts_with($b['suffixe'], '/') ? '' : ' ' }}{{ $b['suffixe'] }}</div>
    <h1>{{ $b['titre'] }}</h1>

    @yield('corps')

    @section('signature')
    <div class="signature">
        <div>{{ $b['lieu_signature'] }}, le {{ $b['date_signature'] }}</div>
        <div><strong>{{ $b['signataire_fonction'] }}</strong></div>
        <div style="height: 22mm">@if ($signature)<img src="{{ $signature }}" alt="">@endif</div>
        <div><strong>{{ $b['signataire'] }}</strong></div>
    </div>

    <div class="copies">
        <u>Copie :</u>
        @foreach ($b['copies'] as $copie)<div>- {{ $copie }}</div>@endforeach
    </div>
    @show
</body>
</html>
