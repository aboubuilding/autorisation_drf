@if ($erreurs)
    <div class="alert alert-danger"><strong>Erreurs bloquantes</strong><ul class="mb-0">@foreach ($erreurs as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@else
    <div class="alert alert-success">Aucune erreur bloquante.</div>
@endif
<h3 class="h6">Texte généré</h3>
@foreach ($b['vus'] as $vu)<p>{{ $vu }}</p>@endforeach
<p><strong>Article 1 :</strong> {{ $b['article_1'] }}</p>
<h3 class="h6">Aperçu</h3>
<iframe class="apercu" sandbox title="Aperçu" srcdoc="{{ $apercu }}"></iframe>
