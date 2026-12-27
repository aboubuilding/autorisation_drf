@php $libelles = \App\Services\ActesDriveService::STATUTS;
    $couleurs = ['repris' => 'success', 'a_reprendre' => 'warning', 'nouveau' => 'info', 'doublon' => 'secondary', 'rejete' => 'danger']; @endphp
<div class="d-flex flex-wrap gap-2 mb-2">
    <a class="badge text-bg-primary text-decoration-none" href="{{ route('actes-drive.index') }}">Documents : {{ $total }}</a>
    @foreach ($libelles as $k => $v)
        <a class="badge text-bg-{{ $couleurs[$k] }} text-decoration-none" href="{{ route('actes-drive.index', ['statut' => $k]) }}">{{ $v }} : {{ $compteurs[$k] ?? 0 }}</a>
    @endforeach
</div>
<x-table-drf :lignes="$lignes" vide="Aucun document.">
    <x-slot:entetes><th>Fichier</th><th>Acte</th><th>Bénéficiaire ou opérateur</th><th>Type</th><th>État</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $l)
        @php $a = $l['acte']; $fiche = $a ? route($a->famille() === 'transport' ? 'transports.show' : 'coupes.show', $a) : null; @endphp
        <tr @if ($fiche) data-href="{{ $fiche }}" @endif>
            <td class="text-break">{{ $l['nom'] }}<div class="sous-texte">{{ $l['dossier'] }}</div></td>
            <td>@if ($a)<a href="{{ $fiche }}">{{ $a->libelleNumero() }}</a><div class="sous-texte">@date($a->date_signature)</div>@else — @endif</td>
            <td>{{ $a?->beneficiairePrincipal()?->raison_sociale }}</td>
            <td>{{ $a?->type->libelle }}</td>
            <td><span class="badge text-bg-{{ $couleurs[$l['statut']] }}">{{ $libelles[$l['statut']] }}</span>@if ($a) <x-badge-decision :dossier="$a" />@endif</td>
            <td class="text-end">
                <x-actions>
                    @if ($fiche)<li><a class="dropdown-item" href="{{ $fiche }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir la fiche</a></li>@endif
                    @if (\App\Services\ApercuDocument::prevoit(pathinfo($l['chemin'], PATHINFO_EXTENSION)))<li><a class="dropdown-item" href="{{ route('actes-drive.apercu', ['chemin' => $l['chemin']]) }}" target="_blank" rel="noopener"><i class="fas fa-eye fa-fw me-2"></i>Aperçu</a></li>@endif
                    <li><a class="dropdown-item" href="{{ route('actes-drive.fichier', ['chemin' => $l['chemin']]) }}"><i class="fas fa-download fa-fw me-2"></i>Télécharger le fichier</a></li>
                    @if ($l['element'] && ! $a)@can('reprise.verifier')<li><a class="dropdown-item" href="{{ route('reprise.element', $l['element']) }}"><i class="fas fa-pen fa-fw me-2"></i>Reprendre</a></li>@endcan @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
