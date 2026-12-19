<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><style>
body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; }
table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #999; padding: 3px 5px; text-align: left; } h1 { font-size: 13pt; }
</style></head><body>
<h1>{{ $titre }}</h1>
<p>Direction des Ressources Forestières — édité le {{ now()->format('d/m/Y H:i') }}</p>
<table><thead><tr>@foreach ($entetes as $e)<th>{{ $e }}</th>@endforeach</tr></thead>
<tbody>@foreach ($lignes as $l)<tr>@foreach ((array) $l as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table>
</body></html>
