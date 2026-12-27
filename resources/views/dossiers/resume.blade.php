<dl class="drf-fiche">
    <dt>Type</dt><dd>{{ $d->type->libelle }}</dd>
    @if ($d->famille() === 'transport')
        <dt>Opérateur</dt><dd>{{ $d->operateur?->raison_sociale ?? '—' }}</dd>
        <dt>Dossier source</dt><dd>@if ($d->dossierSource)<a href="{{ route('sources.show', $d->dossierSource) }}">{{ $d->dossierSource->reference }}</a>@else — @endif</dd>
        <dt>Quittance</dt><dd>{{ $d->quittance ? $d->quittance->numero.' du '.$d->quittance->date_quittance->format('d/m/Y') : '—' }}</dd>
        <dt>Itinéraire</dt><dd>{{ $d->itineraire_texte ?: '—' }}</dd>
        <dt>Véhicule</dt><dd>{{ $d->vehicule ?: '—' }}</dd>
    @else
        <dt>Bénéficiaire</dt><dd>{{ $d->beneficiaire?->raison_sociale ?? '—' }}</dd>
        <dt>Essences</dt><dd>{{ $d->essences->map(fn ($l) => $l->essence->nom_commun)->implode(', ') ?: '—' }}</dd>
        <dt>Pieds / volume / superficie</dt><dd>@nombre($d->nb_pieds) pieds — {{ $d->volume_m3 }} m³ — {{ $d->superficie_ha }} ha</dd>
        <dt>Lieu</dt><dd>{{ collect([$d->lieu_dit, $d->commune, $d->prefecture, $d->region])->filter()->implode(', ') ?: '—' }}</dd>
        <dt>Classement</dt><dd>{{ $d->donnees['classement'] ?? $d->type->classement ?? '—' }}</dd>
        @if ($d->origine)<dt>Autorisation d’origine</dt><dd><a href="{{ route('coupes.show', $d->origine) }}">{{ $d->origine->libelleNumero() }}</a></dd>@endif
    @endif
    <dt>Saisi par</dt><dd>{{ $d->createur?->name ?? '—' }} ({{ $d->source->libelle() }}, {{ $d->poste_id }})</dd>
    @if ($d->validateur)<dt>Établi par</dt><dd>{{ $d->validateur->name }} le @date($d->valide_le)</dd>@endif
    @if ($d->estEmis())<dt>Dossier</dt><dd>{{ $d->libelleDecision() }}</dd>@endif
    @if ($d->motif_annulation)<dt>Annulation</dt><dd class="text-danger">{{ $d->motif_annulation }} — {{ $d->annulateur?->name }}, @date($d->annule_le)</dd>@endif
</dl>
