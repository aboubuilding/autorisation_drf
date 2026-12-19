@if ($erreur)<div class="alert alert-danger">{{ $erreur }}</div>@endif
<p><span class="badge text-bg-warning">{{ $attente }} document(s) en attente</span></p>
<x-table-drf :lignes="$lignes" vide="Aucun document à traiter.">
    <x-slot:entetes><th>Aperçu</th><th><x-tri cle="nom">Nom</x-tri></th><th>Déposant</th><th><x-tri cle="date">Déposé le</x-tri></th><th><x-tri cle="taille">Taille</x-tri></th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $doc)
        <tr>
            <td>@if (! $doc->traite_le && in_array($doc->extension, ['jpg', 'jpeg', 'png']))<img src="{{ route('depot.apercu', $doc) }}" alt="Aperçu" width="56" loading="lazy">@else<i class="fas fa-file-{{ $doc->extension === 'pdf' ? 'pdf' : 'lines' }} fa-2x"></i>@endif</td>
            <td><a href="{{ route('depot.apercu', $doc) }}" target="_blank">{{ $doc->nom_fichier }}</a>@if ($doc->motif_rejet)<div class="sous-texte">{{ $doc->motif_rejet }}</div>@endif</td>
            <td>{{ $doc->deposant ?? '—' }}</td><td>{{ \App\Support\Format::dateHeure($doc->depose_le) }}</td><td>{{ \App\Support\Format::taille($doc->taille) }}</td>
            <td><x-badge-statut :statut="$doc->statut" />@if ($doc->statut->value === 'doublon' && ! $doc->traite_le)<div class="sous-texte">Empreinte déjà connue</div>@endif</td>
            <td class="text-end text-nowrap">
                @if (! $doc->traite_le && $doc->statut->value !== 'rejete')
                    <a class="btn btn-sm btn-primary" href="{{ route('depot.traiter', $doc) }}">Traiter</a>
                    <button class="btn btn-sm btn-outline-danger" data-action-url="{{ route('depot.rejeter', $doc) }}" data-motif="Motif du rejet" title="Rejeter"><i class="fas fa-xmark"></i></button>
                    <button class="btn btn-sm btn-outline-secondary" data-action-url="{{ route('depot.doublon', $doc) }}" data-confirmer="Marquer ce document comme doublon ?" title="Doublon"><i class="fas fa-clone"></i></button>
                @endif
            </td>
        </tr>
    @endforeach
</x-table-drf>
