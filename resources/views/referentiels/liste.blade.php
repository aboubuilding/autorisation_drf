<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        @foreach (array_keys($def['colonnes']) as $titre)<th>{{ $titre }}</th>@endforeach
        @if ($def['cle'] !== 'destinataires')<th>État</th>@endif
        <th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $item)
        @php
            $valeurs = collect($def['champs']())->filter(fn ($c) => ! in_array($c[2] ?? 'text', ['repeteur', 'file', 'password', 'multiple']))
                ->mapWithKeys(function ($c) use ($item) {
                    $v = $item->getAttribute($c[0]);
                    if ($v instanceof \Carbon\CarbonInterface) { $v = $v->toDateString(); }
                    if ($v instanceof \BackedEnum) { $v = $v->value; }

                    return [$c[0] => $v];
                })->all();
            if (isset($def['valeurs'])) { $valeurs = array_merge($valeurs, $def['valeurs']($item)); }
        @endphp
        <tr>
            @foreach ($def['colonnes'] as $colonne)<td>{{ $colonne($item) }}</td>@endforeach
            @if ($def['cle'] !== 'destinataires')<td><span class="badge text-bg-{{ $item->actif ? 'success' : 'secondary' }}">{{ $item->actif ? 'Actif' : 'Inactif' }}</span></td>@endif
            <td class="text-end text-nowrap actions-ligne">
                @if ($def['cle'] === 'operateurs')<a class="btn btn-sm btn-outline-secondary" href="{{ route('operateurs.fiche', $item) }}" title="Fiche"><i class="fas fa-eye"></i></a>@endif
                <button class="btn btn-sm btn-outline-primary" title="Modifier" data-bs-toggle="modal" data-bs-target="#saisie"
                        data-action="{{ route('referentiels.update', [$def['cle'], $item->id]) }}" data-methode="PUT" data-titre="Modifier" data-modal-valeurs="{{ json_encode($valeurs) }}"><i class="fas fa-pen"></i></button>
                @if ($def['cle'] === 'destinataires')
                    <button class="btn btn-sm btn-outline-danger" title="Retirer" data-action-url="{{ route('referentiels.destroy', [$def['cle'], $item->id]) }}" data-methode="DELETE" data-confirmer="Retirer ce destinataire ?"><i class="fas fa-trash"></i></button>
                @else
                    <button class="btn btn-sm btn-outline-{{ $item->actif ? 'danger' : 'success' }}" title="{{ $item->actif ? 'Désactiver' : 'Activer' }}"
                            data-action-url="{{ route('referentiels.actif', [$def['cle'], $item->id]) }}" data-confirmer="{{ $item->actif ? 'Désactiver' : 'Activer' }} cet élément ?"><i class="fas fa-{{ $item->actif ? 'ban' : 'check' }}"></i></button>
                @endif
                @if ($def['cle'] === 'itineraires')<button class="btn btn-sm btn-outline-secondary" title="Dupliquer" data-action-url="{{ route('itineraires.dupliquer', $item) }}"><i class="fas fa-copy"></i></button>@endif
                @if ($def['cle'] === 'signataires')
                    <button class="btn btn-sm btn-outline-success" title="Désigner en vigueur" data-action-url="{{ route('signataires.designer', $item) }}" data-confirmer="Désigner ce signataire en vigueur ?"><i class="fas fa-star"></i></button>
                    <button class="btn btn-sm btn-outline-secondary" title="Clôturer la période" data-action-url="{{ route('signataires.cloturer', $item) }}" data-confirmer="Clôturer cette période aujourd’hui ?"><i class="fas fa-calendar-xmark"></i></button>
                @endif
                @if ($def['cle'] === 'structures')<button class="btn btn-sm btn-outline-secondary" title="Définir par défaut pour sa zone" data-action-url="{{ route('structures.defaut', $item) }}"><i class="fas fa-thumbtack"></i></button>@endif
                @if ($def['cle'] === 'utilisateurs')<button class="btn btn-sm btn-outline-warning" title="Réinitialiser le mot de passe" data-action-url="{{ route('utilisateurs.reinitialiser', $item) }}" data-confirmer="Réinitialiser le mot de passe de ce compte ?"><i class="fas fa-key"></i></button>@endif
            </td>
        </tr>
    @endforeach
</x-table-drf>
