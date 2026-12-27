@if ($erreur)<div class="alert alert-danger">{{ $erreur }}</div>@endif
<p><span class="badge text-bg-warning">{{ $attente }} document(s) en attente</span></p>
<x-table-drf :lignes="$lignes" vide="Aucun document à traiter.">
    <x-slot:entetes><th><x-tri cle="nom">Document</x-tri> · <x-tri cle="taille">Taille</x-tri></th><th>Déposant</th><th><x-tri cle="date">Déposé le</x-tri></th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $doc)
        <tr>
            <td><div class="d-flex align-items-center gap-2">@if (! $doc->traite_le && in_array($doc->extension, ['jpg', 'jpeg', 'png']))<img src="{{ route('depot.apercu', $doc) }}" alt="Aperçu" width="56" loading="lazy">@else<i class="fas fa-file-{{ $doc->extension === 'pdf' ? 'pdf' : 'lines' }} fa-2x"></i>@endif
                <div><a href="{{ route('depot.apercu', $doc) }}" target="_blank">{{ $doc->nom_fichier }}</a><div class="sous-texte">{{ \App\Support\Format::taille($doc->taille) }}</div>@if ($doc->motif_rejet)<div class="sous-texte">{{ $doc->motif_rejet }}</div>@endif</div></div></td>
            <td>{{ $doc->deposant ?? '—' }}</td><td>{{ \App\Support\Format::dateHeure($doc->depose_le) }}</td>
            <td><x-badge-statut :statut="$doc->statut" />@if ($doc->statut->value === 'doublon' && ! $doc->traite_le)<div class="sous-texte">Empreinte déjà connue</div>@endif</td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('depot.apercu', $doc) }}" target="_blank"><i class="fas fa-eye fa-fw me-2"></i>Aperçu</a></li>
                    @if (! $doc->traite_le && $doc->statut->value !== 'rejete')
                    <li><a class="dropdown-item" href="{{ route('depot.traiter', $doc) }}"><i class="fas fa-pen-to-square fa-fw me-2"></i>Traiter</a></li>
                    <li><button type="button" class="dropdown-item" data-action-url="{{ route('depot.doublon', $doc) }}" data-confirmer="Marquer ce document comme doublon ?"><i class="fas fa-clone fa-fw me-2"></i>Doublon</button></li>
                    <li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('depot.rejeter', $doc) }}" data-motif="Motif du rejet"><i class="fas fa-xmark fa-fw me-2"></i>Rejeter</button></li>
                    @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
