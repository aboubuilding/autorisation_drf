{{-- Boutons du circuit selon les droits --}}
@php $f = $d->famille(); $cle = [$f, $d->id]; @endphp
<div class="d-flex flex-wrap gap-2">
    @can('update', $d)<a class="btn btn-outline-primary" href="{{ route($f === 'transport' ? 'transports.edit' : 'coupes.edit', $d) }}"><i class="fas fa-pen"></i> Modifier</a>@endcan
    @can('soumettre', $d)<button class="btn btn-primary" data-action-url="{{ route('dossiers.soumettre', $cle) }}" data-confirmer="Soumettre ce dossier à vérification ?"><i class="fas fa-paper-plane"></i> Soumettre</button>@endcan
    @can('verifier', $d)
        @unless ($d->verifie)<button class="btn btn-primary" data-action-url="{{ route('dossiers.verifier', $cle) }}" data-motif="Commentaire (facultatif)" data-motif-facultatif="1" data-confirmer="Marquer le dossier vérifié ?"><i class="fas fa-check"></i> Marquer vérifié</button>@endunless
        <button class="btn btn-outline-warning" data-action-url="{{ route('dossiers.renvoyer', $cle) }}" data-motif="Motif du renvoi en brouillon"><i class="fas fa-rotate-left"></i> Renvoyer en brouillon</button>
    @endcan
    @can('valider', $d)<button class="btn btn-success" data-action-url="{{ route('dossiers.valider', $cle) }}" data-confirmer="Valider ? Le numéro sera attribué et le document ne sera plus modifiable."><i class="fas fa-stamp"></i> Valider</button>@endcan
    @can('delete', $d)<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.supprimer', $cle) }}" data-methode="DELETE" data-confirmer="Abandonner ce brouillon ?"><i class="fas fa-trash"></i> Abandonner</button>@endcan
    @can('annuler', $d)<button class="btn btn-outline-danger" data-action-url="{{ route('dossiers.annuler', $cle) }}" data-motif="Motif de l’annulation" data-confirmer="Annuler l’autorisation {{ $d->numero_complet }} ?"><i class="fas fa-ban"></i> Annuler</button>@endcan
    @if ($f === 'transport' && $d->statut->value !== 'brouillon')
        @can('create', \App\Models\Transport::class)<button class="btn btn-outline-secondary" data-action-url="{{ route('transports.dupliquer', $d) }}"><i class="fas fa-copy"></i> Dupliquer en brouillon</button>@endcan
    @endif
    @if ($f === 'coupe' && $d->estEmis())
        @canany(['brouillon.gerer', 'dossier.valider'])<button class="btn btn-outline-secondary" data-action-url="{{ route('coupes.renouveler', $d) }}" data-confirmer="Créer un renouvellement de cette autorisation ?"><i class="fas fa-rotate"></i> Renouveler</button>@endcanany
    @endif
</div>
