@extends('layouts.app')
@php $f = $d->famille(); $cle = [$f, $d->id]; @endphp
@section('titre', $d->libelleNumero())
@section('icone', $f === 'transport' ? 'fa-truck' : 'fa-tree')
@section('fil', $f === 'transport' ? 'Autorisations de transport' : 'Autorisations de coupe')
@section('actions')
    <x-badge-statut :statut="$d->statut" class="align-self-center" />
    <x-badge-decision :dossier="$d" class="align-self-center" />
    @if ($d->estExpire())<span class="badge text-bg-danger align-self-center">Expirée</span>@endif
@endsection
@section('contenu')
    <div class="mb-3">@include('dossiers.actions')</div>
    @can('decider', $d)
        @if ($d->dossier_valide === null)<div class="alert alert-info">Indiquez avec les boutons ci-dessus si ce dossier a été validé. Tant que ce n’est pas fait, il n’est pas compté dans les statistiques.</div>@endif
    @endcan
    @if ($erreurs)
        <div class="alert alert-warning"><strong>Erreurs bloquantes</strong><ul class="mb-0">@foreach ($erreurs as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    <div class="row">
        <div class="col-xl-5">
            <x-carte titre="Résumé" icone="fa-circle-info">@include('dossiers.resume')</x-carte>

            @if ($d->estEmis())
                <x-carte titre="Statut administratif" icone="fa-scale-balanced">
                    <p><x-badge-decision :dossier="$d" /> @if ($d->dossier_valide === false)<span class="sous-texte">Conservé, non compté dans les statistiques.</span>@endif</p>
                    @php $historique = $d->invalidations()->with('auteur')->get(); @endphp
                    @if ($historique->isNotEmpty())
                        <ul class="list-unstyled mb-0">
                            @foreach ($historique as $i)
                                <li class="mb-2"><strong>{{ \App\Models\Invalidation::ACTIONS[$i->action] ?? $i->action }}</strong> le {{ $i->created_at->format('d/m/Y H:i') }} par {{ $i->auteur?->name }}@if ($i->motif)<div class="sous-texte">{{ $i->motif }}</div>@endif</li>
                            @endforeach
                        </ul>
                    @else<p class="drf-vide mb-0">Aucune invalidation.</p>@endif
                </x-carte>
            @endif

            @if ($d->estEmis())
                <x-carte titre="Impression et archivage" icone="fa-print">
                    <dl class="drf-fiche">
                        <dt>Numéro</dt><dd>{{ $d->libelle_numero }}</dd>
                        <dt>Date de signature</dt><dd>@date($d->date_signature)</dd>
                        <dt>Date d’expiration</dt><dd>@date($d->date_expiration)</dd>
                        <dt>Impressions</dt><dd><span id="nb-impressions">{{ $d->nb_impressions }}</span>@if ($d->derniere_impression_le) — dernière le {{ $d->derniere_impression_le->format('d/m/Y H:i') }}@endif</dd>
                        <dt>Archivage Drive</dt><dd>@if ($d->chemin_archive)<span class="badge text-bg-success">archivé</span> {{ $d->chemin_archive }}@else<span class="badge text-bg-warning">en attente</span>@endif</dd>
                        <dt>Empreinte</dt><dd class="text-break"><code>{{ $d->sha256_pdf ?? '—' }}</code></dd>
                    </dl>
                    <img src="{{ app(\App\Services\Document\BalisesService::class)->qr($d->uuid) }}" alt="Code QR de vérification" width="96">
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        @can('imprimer', $d)
                            <button class="btn btn-primary" data-imprimer="complet"><i class="fas fa-print"></i> {{ $d->nb_impressions ? 'Réimprimer' : 'Imprimer' }}</button>
                            <a class="btn btn-outline-secondary" href="{{ route('dossiers.word', $cle) }}"><i class="fas fa-file-word"></i> Word</a>
                        @endcan
                        <a class="btn btn-outline-secondary" href="{{ route('dossiers.pdf', $cle) }}?telecharger=1"><i class="fas fa-file-pdf"></i> Télécharger le PDF</a>
                        @canany(['dossier.imprimer', 'archives.relancer'])<button class="btn btn-outline-secondary" data-action-url="{{ route('dossiers.archiver', $cle) }}"><i class="fas fa-rotate"></i> Relancer l’archivage</button>@endcanany
                    </div>
                    @can('imprimer', $d)
                        <hr>
                        <h3 class="h6">Papier pré-imprimé</h3>
                        <form class="row g-2 align-items-end" method="POST" action="{{ route('impressions.decalage') }}" data-ajax id="decalage">
                            @csrf
                            @php $dec = app(\App\Services\Document\DocumentService::class)->decalage('defaut'); @endphp
                            <div class="col-4"><label class="form-label" for="imprimante">Imprimante</label><input class="form-control" name="imprimante" id="imprimante" value="defaut" required></div>
                            <div class="col-3"><label class="form-label" for="dx">Décalage X (mm)</label><input class="form-control" type="number" step="0.5" name="x" id="dx" value="{{ $dec['x'] }}"></div>
                            <div class="col-3"><label class="form-label" for="dy">Décalage Y (mm)</label><input class="form-control" type="number" step="0.5" name="y" id="dy" value="{{ $dec['y'] }}"></div>
                            <div class="col-2"><button class="btn btn-outline-primary w-100" type="submit" aria-label="Enregistrer le décalage"><i class="fas fa-save"></i></button></div>
                        </form>
                        <button class="btn btn-outline-primary mt-2" data-imprimer="preimprime"><i class="fas fa-print"></i> Imprimer les seules zones variables</button>
                    @endcan
                </x-carte>
            @endif

            <x-carte titre="Historique et commentaires" icone="fa-clock-rotate-left">@include('dossiers.historique')</x-carte>
        </div>
        <div class="col-xl-7">
            @if ($cumuls !== null)<x-carte titre="Cumuls du quota" icone="fa-gauge">@include('dossiers.cumuls')</x-carte>@endif
            @if ($d instanceof \App\Models\AutorisationCoupe)
                {{-- Autorisations de transport du Drive qui citent cette coupe : quota de la coupe --}}
                <x-carte titre="Autorisations de transport liées" icone="fa-truck">
                    @forelse ($citations ?? [] as $citee)
                        <div @class(['mb-3 pb-3 border-bottom' => ! $loop->last])>
                            <p class="mb-1">Citée par les transports comme <strong>{{ $citee->reference() }}</strong>@if ($citee->ecart_jours) <span class="sous-texte">(date citée à {{ $citee->ecart_jours }} jour{{ $citee->ecart_jours > 1 ? 's' : '' }} de celle de l’acte : rattachement à vérifier)</span>@endif</p>
                            @include('citees.quota', ['citee' => $citee])
                            <x-table-drf :lignes="$citee->transports" :actions="false" data-sans-datatable>
                                <x-slot:entetes><th>Numéro · date</th><th>Opérateur</th><th class="text-end">Transporté · restant</th><th>Quittance</th><th>Statut</th></x-slot:entetes>
                                @foreach ($citee->transports->take(15) as $t)
                                    <tr data-href="{{ route('transports-historiques.show', $t) }}">
                                        <td><a href="{{ route('transports-historiques.show', $t) }}">{{ $t->numero ?: 'Sans numéro' }}</a><div class="sous-texte">{{ $t->date_signature ? \App\Support\Format::date($t->date_signature) : ($t->annee ?? '—') }}</div></td>
                                        <td>{{ \Illuminate\Support\Str::limit($t->beneficiaire, 45) }}</td>
                                        <td class="text-end">{{ \App\Support\Format::nombre($t->quantite_transportee ?? $t->nb_produits) }} · {{ $t->quantite_restante !== null ? \App\Support\Format::nombre($t->quantite_restante) : '—' }}</td>
                                        <td>{{ $t->quittance_numero ? 'N° '.$t->quittance_numero : '—' }}</td>
                                        <td>@if ($t->valide)<span class="badge text-bg-success">Valide</span>@else<span class="badge text-bg-danger">Invalidé</span>@endif</td>
                                    </tr>
                                @endforeach
                            </x-table-drf>
                            @if ($citee->transports->count() > 15)<a class="small" href="{{ route('citees.show', $citee) }}">Voir les {{ $citee->transports->count() }} autorisations de transport liées</a>@endif
                        </div>
                    @empty
                        <p class="drf-vide mb-0">Aucune autorisation de transport du Drive n’a été rattachée à cet acte de coupe. Le rattachement se fait d’après le nom du bénéficiaire et la date citée par les transports (les actes de coupe repris ne portent pas de numéro).</p>
                    @endforelse
                </x-carte>
            @endif
            @if (isset($chaine) && $chaine->count() > 1)
                <x-carte titre="Origine et renouvellements" icone="fa-link">
                    <ul class="chaine">@foreach ($chaine as $c)<li><a href="{{ route('coupes.show', $c) }}">{{ $c->libelleNumero() }}</a> — @date($c->date_signature) <x-badge-statut :statut="$c->statut" /></li>@endforeach</ul>
                </x-carte>
            @endif
            <x-carte titre="Aperçu du document" icone="fa-file-pdf">
                @if ($d->documentOrigine())
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="sous-texte">Document repris : le fichier d’origine est conservé tel quel.</span>
                        <a class="btn btn-sm btn-outline-primary ms-auto" href="{{ route('dossiers.pdf', $cle) }}"><i class="fas fa-file-word"></i> Télécharger le document d’origine</a>
                    </div>
                    @if (\App\Services\ApercuDocument::prevoit(pathinfo($d->chemin_archive, PATHINFO_EXTENSION)))
                        <iframe class="apercu" title="Aperçu du document d’origine" sandbox src="{{ route('dossiers.apercu', $cle) }}"></iframe>
                    @endif
                @else
                @unless ($d->numero_seq)
                    <a class="btn btn-outline-primary mb-2" href="{{ route('dossiers.pdf', $cle) }}?telecharger=1"><i class="fas fa-file-pdf"></i> Télécharger le PDF (brouillon)</a>
                @endunless
                <iframe class="apercu" id="apercu" title="Aperçu du document" src="{{ route('dossiers.pdf', $cle) }}"></iframe>
                @endif
            </x-carte>
        </div>
    </div>
    <iframe id="impression" title="Impression" class="d-none"></iframe>
@endsection
@push('scripts')
<script>
$(function () {
    $('[data-imprimer]').on('click', function () {
        const $b = $(this).prop('disabled', true);
        $.post(@json(route('dossiers.imprimer', $cle)), { mode: $b.data('imprimer'), imprimante: $('#imprimante').val() || 'defaut' })
            .done((r) => {
                $('#nb-impressions').text(r.data.impressions);
                const cadre = document.getElementById('impression');
                cadre.onload = () => { try { cadre.contentWindow.focus(); cadre.contentWindow.print(); } catch (e) { window.open(r.data.url, '_blank'); } };
                cadre.src = r.data.url;
                DRF.toast(r.message, 'success');
            })
            .fail(APP.erreur).always(() => $b.prop('disabled', false));
    });
    // Arrivée depuis « Établir et imprimer »
    if (new URLSearchParams(location.search).has('imprimer')) {
        history.replaceState(null, '', location.pathname);
        $('[data-imprimer="complet"]').trigger('click');
    }
});
</script>
@endpush
