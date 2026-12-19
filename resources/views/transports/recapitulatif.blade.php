@if ($erreurs)
    <div class="alert alert-danger"><strong>Erreurs bloquantes</strong><ul class="mb-0">@foreach ($erreurs as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@else
    <div class="alert alert-success">Aucune erreur bloquante.</div>
@endif
<h3 class="h6">Phrase d’ouverture</h3>
<p>{{ $b['phrase_quantites'] }}</p>
<h3 class="h6">Cumuls calculés</h3>
@include('dossiers.cumuls')
<h3 class="h6">Aperçu</h3>
<iframe class="apercu" sandbox title="Aperçu" srcdoc="{{ $apercu }}"></iframe>
