@php
    $titres = array_keys($def['colonnes']);
    $max = $def['cle'] === 'destinataires' ? 5 : 4;
    // Champs du formulaire calculés une fois (leurs listes d'options interrogent la base), pas à chaque ligne
    $champsModifiables = collect($def['champs']())->filter(fn ($c) => ! in_array($c[2] ?? 'text', ['repeteur', 'file', 'password', 'multiple']));
@endphp
<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        @foreach (\App\Support\Tableau::entetes($titres, $max) as $titre)<th>{{ $titre }}</th>@endforeach
        @if ($def['cle'] !== 'destinataires')<th>État</th>@endif
        <th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $item)
        @php
            $valeurs = $champsModifiables->mapWithKeys(function ($c) use ($item) {
                    $v = $item->getAttribute($c[0]);
                    if ($v instanceof \Carbon\CarbonInterface) { $v = $v->toDateString(); }
                    if ($v instanceof \BackedEnum) { $v = $v->value; }

                    return [$c[0] => $v];
                })->all();
            if (isset($def['valeurs'])) { $valeurs = array_merge($valeurs, $def['valeurs']($item)); }
        @endphp
        <tr>
            @foreach (\App\Support\Tableau::ligne($titres, array_map(fn ($c) => $c($item), array_values($def['colonnes'])), $max) as $valeur)<td><x-cellule :valeur="$valeur" /></td>@endforeach
            @if ($def['cle'] !== 'destinataires')<td><span class="badge text-bg-{{ $item->actif ? 'success' : 'secondary' }}">{{ $item->actif ? 'Actif' : 'Inactif' }}</span></td>@endif
            <td class="text-end">
                <x-actions>
                    @if ($def['cle'] === 'operateurs')<li><a class="dropdown-item" href="{{ route('operateurs.fiche', $item) }}"><i class="fas fa-eye fa-fw me-2"></i>Fiche</a></li>@endif
                    <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#saisie" data-action="{{ route('referentiels.update', [$def['cle'], $item->id]) }}" data-methode="PUT" data-titre="Modifier" data-modal-valeurs="{{ json_encode($valeurs) }}"><i class="fas fa-pen fa-fw me-2"></i>Modifier</button></li>
                    @if ($def['cle'] === 'itineraires')<li><button type="button" class="dropdown-item" data-action-url="{{ route('itineraires.dupliquer', $item) }}"><i class="fas fa-copy fa-fw me-2"></i>Dupliquer</button></li>@endif
                    @if ($def['cle'] === 'signataires')
                    <li><button type="button" class="dropdown-item" data-action-url="{{ route('signataires.designer', $item) }}" data-confirmer="Désigner ce signataire en vigueur ?"><i class="fas fa-star fa-fw me-2"></i>Désigner en vigueur</button></li>
                    <li><button type="button" class="dropdown-item" data-action-url="{{ route('signataires.cloturer', $item) }}" data-confirmer="Clôturer cette période aujourd’hui ?"><i class="fas fa-calendar-xmark fa-fw me-2"></i>Clôturer la période</button></li>
                    @endif
                    @if ($def['cle'] === 'structures')<li><button type="button" class="dropdown-item" data-action-url="{{ route('structures.defaut', $item) }}"><i class="fas fa-thumbtack fa-fw me-2"></i>Définir par défaut pour sa zone</button></li>@endif
                    @if ($def['cle'] === 'utilisateurs')<li><button type="button" class="dropdown-item" data-action-url="{{ route('utilisateurs.reinitialiser', $item) }}" data-confirmer="Réinitialiser le mot de passe de ce compte ?"><i class="fas fa-key fa-fw me-2"></i>Réinitialiser le mot de passe</button></li>@endif
                    <li><hr class="dropdown-divider"></li>
                    @if ($def['cle'] === 'destinataires')
                    <li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('referentiels.destroy', [$def['cle'], $item->id]) }}" data-methode="DELETE" data-confirmer="Retirer ce destinataire ?"><i class="fas fa-trash fa-fw me-2"></i>Retirer</button></li>
                    @else
                    <li><button type="button" class="dropdown-item {{ $item->actif ? 'text-danger' : 'text-success' }}" data-action-url="{{ route('referentiels.actif', [$def['cle'], $item->id]) }}" data-confirmer="{{ $item->actif ? 'Désactiver' : 'Activer' }} cet élément ?"><i class="fas fa-{{ $item->actif ? 'ban' : 'check' }} fa-fw me-2"></i>{{ $item->actif ? 'Désactiver' : 'Activer' }}</button></li>
                    @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
