<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: "DejaVu Serif", serif; font-size: 10.5pt; line-height: 1.4; }
    div { position: absolute; white-space: pre-line; }
</style>
</head>
<body>
@foreach ($positions as $balise => [$x, $y, $largeur])
    @continue(empty($b[$balise]))
    <div style="left: {{ $x + $decalage['x'] }}mm; top: {{ $y + $decalage['y'] }}mm; width: {{ $largeur }}mm;">@if ($balise === 'qr')<img src="{{ $b['qr'] }}" style="width: {{ $largeur }}mm" alt="">@else{{ is_array($b[$balise]) ? implode("\n", $b[$balise]) : $b[$balise] }}@endif</div>
@endforeach
</body>
</html>
