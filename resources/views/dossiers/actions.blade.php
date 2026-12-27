{{-- Boutons selon les droits --}}
@php $f = $d->famille(); $cle = [$f, $d->id]; @endphp
<div class="d-flex flex-wrap gap-2">
    @can('update', $d)<a class="btn btn-outline-primary" href="{{ route($f === 'transport' ? 'transports.edit' : 'coupes.edit', $d) }}"><i class="fas fa-pen"></i> Modifier</a>@endcan
    @can('etablir', $d)@can('dossier.decider')<button class="btn btn-success" data-action-url="{{ route('dossiers.etablir', $cle) }}?valider=1" data-confirmer="Enregistrer et valider ? Le numéro sera attribué et le dossier compté."><i class="fas fa-check"></i> Enregistrer et valider</button>@endcan @endcan
    @can('etablir', $d)<button class="btn btn-success" data-action-url="{{ route('dossiers.etablir', $cle) }}" data-confirmer="Établir et imprimer ? Le numéro sera attribué et le document ne sera plus modifiable."><i class="fas fa-print"></i> Établir et imprimer</button>@endcan
    @can('decider', $d)
        @if ($d->dossier_valide !== true)<button class="btn btn-success" data-action-url="{{ route('dossiers.decision', $cle) }}?valide=1" data-confirmer="Le dossier a été validé ? Il sera compté dans les statistiques."><i class="fas fa-check"></i> Dossier validé</button>@endif
        @if ($d->dossier_valide !== false)<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.decision', $cle) }}?valide=0" data-confirmer="Le dossier n’a pas été validé ? Il ne sera pas compté."><i class="fas fa-xmark"></i> Non validé</button>@endif
    @endcan
    @can('invalider', $d)<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.invalider', $cle) }}" data-motif="Motif de l’invalidation" data-confirmer="Invalider {{ $d->libelle_numero }} ? Le document est conservé mais n’est plus compté."><i class="fas fa-circle-xmark"></i> Invalider</button>@endcan
    @can('retablir', $d)<button class="btn btn-outline-success" data-action-url="{{ route('dossiers.retablir', $cle) }}" data-motif="Motif du rétablissement (facultatif)" data-motif-facultatif="1" data-confirmer="Rétablir {{ $d->libelle_numero }} ? Il sera de nouveau compté."><i class="fas fa-rotate-left"></i> Rétablir</button>@endcan
    @can('numeroter', $d)<button class="btn btn-outline-primary" data-action-url="{{ route('dossiers.numero', $cle) }}" data-champ="numero" data-saisie="number" data-motif="Numéro porté sur l’acte signé" data-confirmer="{{ $d->numero_complet ? 'Corriger le numéro '.$d->numero_complet.' ?' : 'Renseigner le numéro de cet ancien document ?' }}"><i class="fas fa-hashtag"></i> {{ $d->numero_complet ? 'Corriger le numéro' : 'Renseigner le numéro' }}</button>@endcan
    @can('delete', $d)
        @if ($d->statut->value === 'brouillon')<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.supprimer', $cle) }}" data-methode="DELETE" data-confirmer="Abandonner ce brouillon ?"><i class="fas fa-trash"></i> Abandonner</button>
        @else<button class="btn btn-danger" data-action-url="{{ route('dossiers.supprimer', $cle) }}" data-methode="DELETE" data-motif="Motif de la suppression" data-confirmer="Supprimer {{ $d->libelle_numero }} ? Les quantités reviendront en stock."><i class="fas fa-trash"></i> Supprimer</button>@endif
    @endcan
    @can('annuler', $d)<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.annuler', $cle) }}" data-motif="Motif de l’annulation" data-confirmer="Annuler l’autorisation {{ $d->libelle_numero }} ?"><i class="fas fa-ban"></i> Annuler</button>@endcan
    @if ($f === 'transport' && $d->statut->value !== 'brouillon')
        @can('create', \App\Models\Transport::class)<button class="btn btn-outline-secondary" data-action-url="{{ route('transports.dupliquer', $d) }}"><i class="fas fa-copy"></i> Dupliquer en brouillon</button>@endcan
    @endif
    @if ($f === 'coupe' && $d->estEmis())
        @can('brouillon.gerer')<button class="btn btn-outline-secondary" data-action-url="{{ route('coupes.renouveler', $d) }}" data-confirmer="Créer un renouvellement de cette autorisation ?"><i class="fas fa-rotate"></i> Renouveler</button>@endcan
    @endif
</div>
