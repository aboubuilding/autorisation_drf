@extends('layouts.app')
@php use App\Models\TransportHistorique as TH; use App\Support\Format; @endphp
@section('titre', $acte->beneficiaire ? 'Autorisation de transport — '.$acte->beneficiaire : 'Autorisation de transport n° '.$acte->id)
@section('icone', 'fa-truck')
@section('fil', 'Autorisations de transport')
@section('actions')
    <a class="btn btn-outline-primary" href="{{ route('transports.index', $acte->type_transport_id ? ['type' => $acte->type_transport_id] : []) }}"><i class="fas fa-arrow-left"></i> Retour</a>
    <a class="btn btn-primary" href="{{ route('transports-historiques.fichier', $acte->fichier) }}"><i class="fas fa-download"></i> Télécharger le fichier</a>
    @if ($acte->statut === 'retenu')@can('document.invalider')
        @if ($acte->valide)<button class="btn btn-outline-danger" data-action-url="{{ route('transports-historiques.invalider', $acte) }}" data-motif="Motif de l’invalidation" data-confirmer="Invalider cette autorisation ? Elle est conservée mais n’est plus comptée."><i class="fas fa-circle-xmark"></i> Invalider</button>
        @else<button class="btn btn-outline-success" data-action-url="{{ route('transports-historiques.retablir', $acte) }}" data-motif="Motif du rétablissement (facultatif)" data-motif-facultatif="1" data-confirmer="Rétablir cette autorisation ?"><i class="fas fa-rotate-left"></i> Rétablir</button>@endif
    @endcan @endif
@endsection
@section('contenu')
    @php $historique = $acte->invalidations()->with('auteur')->get(); @endphp
    @if ($acte->statut === 'retenu')
        <div class="alert {{ $acte->valide ? 'alert-success' : 'alert-danger' }}"><strong>{{ $acte->valide ? 'VALIDE' : 'INVALIDÉ' }}</strong>
            — {{ $acte->valide ? 'compté dans les autorisations de transport et les statistiques.' : 'conservé, non compté.' }}
            @foreach ($historique as $i)<div class="small">{{ \App\Models\Invalidation::ACTIONS[$i->action] ?? $i->action }} le {{ $i->created_at->format('d/m/Y H:i') }} par {{ $i->auteur?->name }}@if ($i->motif) : {{ $i->motif }}@endif</div>@endforeach
        </div>
    @endif
    @if ($acte->statut === 'doublon')
        <div class="alert alert-info">Doublon : le même acte figure dans un autre fichier, déjà compté.
            <a href="{{ route('transports-historiques.show', $acte->doublon_de) }}">Voir l’acte retenu</a>.</div>
    @elseif ($acte->statut === 'incomplet')
        <div class="alert alert-warning">Acte incomplet (non compté) : {{ implode(' ', $acte->anomalies ?? []) }}</div>
    @elseif ($acte->anomalies)
        <div class="alert alert-warning">{{ implode(' ', $acte->anomalies) }}</div>
    @endif
    <div class="row g-3">
        <div class="col-xl-7">
            <x-carte titre="Données relevées" icone="fa-table-list">
                <dl class="row mb-0">
                    @foreach ([
                        'Titre' => $acte->titre,
                        'Type d’autorisation' => $acte->type?->libelle,
                        'Numéro' => $acte->numero ? $acte->numero.' '.$acte->serie : ($acte->serie ? 'non porté (série '.$acte->serie.')' : 'non porté'),
                        'Date de signature' => $acte->date_signature ? Format::dateLongue($acte->date_signature) : 'non portée',
                        'Année retenue' => $acte->annee ? $acte->annee.' — d’après '.(TH::SOURCES_ANNEE[$acte->annee_source] ?? '').($acte->date_reference ? ' ('.Format::date($acte->date_reference).')' : '') : 'inconnue',
                        'Bénéficiaire' => trim($acte->civilite.' '.$acte->beneficiaire),
                        'Qualité' => $acte->qualite,
                        'Lieu' => collect([$acte->localite, $acte->prefecture ? 'préfecture : '.$acte->prefecture : null, $acte->region ? 'région : '.$acte->region : null])->filter()->implode(', '),
                        'Itinéraire' => $acte->itineraire,
                        'Origine des produits' => $acte->libelleCategorie(),
                        'Taxes' => TH::REGIMES[$acte->regime] ?? null,
                        'Quantité totale' => $acte->quantite_totale !== null ? Format::nombre($acte->quantite_totale) : null,
                        'Déjà transportée' => $acte->quantite_deja !== null ? Format::nombre($acte->quantite_deja) : null,
                        'Transportée' => $acte->quantite_transportee !== null ? Format::nombre($acte->quantite_transportee) : null,
                        'Restante' => $acte->quantite_restante !== null ? Format::nombre($acte->quantite_restante) : null,
                        'Quittance' => $acte->quittance_numero ? 'N° '.$acte->quittance_numero.($acte->quittance_date ? ' du '.Format::date($acte->quittance_date) : '') : 'aucune quittance citée',
                        'Dossier du Drive' => $acte->dossier_drive,
                    ] as $libelle => $valeur)
                        @continue($valeur === null || $valeur === '')
                        <dt class="col-sm-4">{{ $libelle }}</dt><dd class="col-sm-8">{{ $valeur }}</dd>
                    @endforeach
                </dl>
            </x-carte>
            @if ($coupes)
                <x-carte titre="Autorisation de coupe" icone="fa-tree">
                    @foreach ($coupes as $c)
                        <div @class(['mb-3 pb-3 border-bottom' => ! $loop->last])>
                            <p class="mb-2">Citée dans l’acte : <strong>{{ $c['numero'] ? 'N° '.$c['numero'] : 'numéro non porté' }}</strong>{{ $c['date'] ? ' du '.Format::dateLongue($c['date']) : '' }}</p>
                            @if ($c['citee'])@include('citees.quota', ['citee' => $c['citee']])@endif
                            @if ($c['coupe'])
                                @php $k = $c['coupe']; @endphp
                                <dl class="row mb-2">
                                    <dt class="col-sm-4">Type</dt><dd class="col-sm-8">{{ $k->type->libelle }}</dd>
                                    <dt class="col-sm-4">Bénéficiaire</dt><dd class="col-sm-8">{{ $k->beneficiaire?->raison_sociale }}</dd>
                                    <dt class="col-sm-4">Signée le</dt><dd class="col-sm-8">{{ Format::dateLongue($k->date_signature) }}</dd>
                                    <dt class="col-sm-4">Lieu</dt><dd class="col-sm-8">{{ collect([$k->donnees['localite'] ?? null, $k->commune, $k->prefecture ? 'préfecture : '.$k->prefecture : null])->filter()->implode(', ') ?: '—' }}</dd>
                                    <dt class="col-sm-4">Pieds · volume · superficie</dt><dd class="col-sm-8">@nombre($k->nb_pieds) · {{ Format::nombre($k->volume_m3, 3) }} m³ · {{ Format::nombre($k->superficie_ha, 2) }} ha</dd>
                                </dl>
                                <p class="sous-texte mb-2">Autorisation de coupe probable : reconnue d’après le nom du bénéficiaire et la date de signature{{ $c['ecart_jours'] ? ' (écart de '.$c['ecart_jours'].' jour'.($c['ecart_jours'] > 1 ? 's' : '').')' : '' }} ; les actes de coupe repris ne portent pas de numéro.</p>
                                @if ($c['ecarts'])<div class="alert alert-warning py-2 small mb-2"><i class="fas fa-triangle-exclamation"></i> À vérifier : {{ implode(' ; ', $c['ecarts']) }}.</div>@endif
                                @can('view', $k)
                                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#coupe-{{ $k->id }}"><i class="fas fa-tree"></i> Voir l’autorisation de coupe</button>
                                @endcan
                            @else
                                <p class="sous-texte mb-2">Le document de cette autorisation de coupe n’a pas été retrouvé parmi les actes de coupe de l’application : elle est seulement mentionnée{{ $c['meme_jour'] ? ' : '.$c['meme_jour'].' acte(s) de coupe signé(s) ce jour-là, pour un autre bénéficiaire ou sans certitude' : '' }}.</p>
                                @if ($c['lien'])<a class="btn btn-sm btn-outline-primary" href="{{ $c['lien'] }}"><i class="fas fa-magnifying-glass"></i> Voir les actes de coupe du {{ Format::date($c['date']) }}</a>@endif
                            @endif
                        </div>
                    @endforeach
                </x-carte>
            @endif
            @if ($importations->isNotEmpty())
                <x-carte titre="Autorisation d’importation" icone="fa-file-import">
                    @foreach ($importations as $imp)
                        <div @class(['mb-3 pb-3 border-bottom' => ! $loop->last])>
                            <p class="mb-2">Citée dans l’acte : <strong>{{ $imp->reference() }}</strong></p>
                            @include('citees.quota', ['citee' => $imp])
                            <p class="sous-texte mb-0">Le Drive ne contient pas les autorisations d’importation : celle-ci est reconstituée à partir des transports qui la citent.</p>
                        </div>
                    @endforeach
                </x-carte>
            @endif
            @foreach (collect($coupes)->pluck('coupe')->filter()->unique('id') as $k)
                @can('view', $k)
                    {{-- Détail de l'autorisation de coupe citée, sans quitter l'autorisation de transport --}}
                    <div class="modal fade" id="coupe-{{ $k->id }}" tabindex="-1" aria-labelledby="coupe-{{ $k->id }}-titre" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="coupe-{{ $k->id }}-titre"><i class="fas fa-tree"></i> {{ $k->type->libelle }} — {{ $k->libelleNumero() }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-3">
                                        <div class="col-lg-5">
                                            <p class="mb-2"><x-badge-statut :statut="$k->statut" /> <x-badge-decision :dossier="$k" /> · signée le {{ Format::dateLongue($k->date_signature) }}</p>
                                            @include('dossiers.resume', ['d' => $k])
                                            @if ($k->references->isNotEmpty())
                                                <h6 class="mt-3">Pièces citées par l’acte de coupe</h6>
                                                <ul class="small mb-0">@foreach ($k->references as $ref)<li>{{ $ref->nature->libelle() }}{{ $ref->numero ? ' n° '.$ref->numero : '' }}{{ $ref->date_reference ? ' du '.Format::date($ref->date_reference) : '' }}</li>@endforeach</ul>
                                            @endif
                                        </div>
                                        <div class="col-lg-7">
                                            @if ($k->documentOrigine() && \App\Services\ApercuDocument::prevoit(pathinfo($k->chemin_archive, PATHINFO_EXTENSION)))
                                                {{-- Chargé à l'ouverture de la modale ; document d'origine affiché sans être modifié --}}
                                                <iframe class="apercu" title="Aperçu de l’autorisation de coupe" sandbox data-src="{{ route('dossiers.apercu', ['coupe', $k->id]) }}"></iframe>
                                            @else
                                                <p class="drf-vide">Pas d’aperçu pour ce document.</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <a class="btn btn-outline-primary" href="{{ route('coupes.show', $k) }}" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> Fiche complète dans un nouvel onglet</a>
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endcan
            @endforeach
            <x-carte titre="Produits" icone="fa-boxes-stacked">
                <x-table-drf :actions="false" :lignes="$acte->lignes">
                    <x-slot:entetes><th>Produit</th><th>Famille</th><th class="text-end">Quantité</th></x-slot:entetes>
                    @foreach ($acte->lignes as $l)
                        <tr><td>{{ $l->libelle }}</td><td>{{ \App\Http\Controllers\TransportsHistoriquesController::familles()[$l->famille] ?? $l->famille }}</td><td class="text-end">@nombre($l->quantite)</td></tr>
                    @endforeach
                </x-table-drf>
            </x-carte>
            <x-carte titre="Pièces citées" icone="fa-paperclip">
                <x-table-drf :actions="false" :lignes="$acte->pieces ?? []" vide="Aucune pièce citée.">
                    <x-slot:entetes><th>Nature</th><th>Numéro</th><th>Date</th></x-slot:entetes>
                    @foreach ($acte->pieces ?? [] as $p)
                        <tr><td>{{ ucfirst(str_replace('_', ' ', $p['nature'])) }}</td><td>{{ $p['numero'] ?? '—' }}</td><td>{{ Format::date($p['date']) }}</td></tr>
                    @endforeach
                </x-table-drf>
            </x-carte>
        </div>
        <div class="col-xl-5">
            @if (\App\Services\ApercuDocument::prevoit(pathinfo($acte->fichier->nom_fichier, PATHINFO_EXTENSION)))
                <x-carte titre="Aperçu du document" icone="fa-file-word">
                    @if ($autres->isNotEmpty())<p class="sous-texte mb-2">Le fichier contient {{ $autres->count() + 1 }} actes : celui-ci est l’acte n° {{ $acte->rang }}.</p>@endif
                    <iframe class="apercu" title="Aperçu du document" sandbox src="{{ route('transports-historiques.apercu', $acte->fichier) }}"></iframe>
                </x-carte>
            @endif
            <x-carte titre="Texte de l’autorisation" icone="fa-quote-left"><p class="mb-0">{{ $acte->objet }}</p></x-carte>
            <x-carte titre="Fichier" icone="fa-file-word">
                <p class="mb-1"><strong>{{ $acte->fichier->nom_fichier }}</strong></p>
                <p class="sous-texte mb-2">{{ $acte->fichier->chemin }}</p>
                @if ($acte->fichier->chemin_classe)<p class="mb-2">Copie rangée : <span class="sous-texte">{{ $acte->fichier->chemin_classe }}</span></p>@endif
                <p class="mb-2">Enregistré le {{ Format::date($acte->fichier->date_modification) }} · {{ $acte->fichier->nb_copies }} exemplaire(s) dans le dossier.</p>
                @if ($autres->isNotEmpty())
                    <p class="mb-1">Autres actes du même fichier :</p>
                    <ul class="mb-0">@foreach ($autres as $x)<li><a href="{{ route('transports-historiques.show', $x) }}">{{ $x->beneficiaire ?? 'Acte '.$x->rang }}</a> ({{ $x->annee }})</li>@endforeach</ul>
                @endif
            </x-carte>
            @if ($copies->isNotEmpty())
                <x-carte titre="Copies écartées" icone="fa-clone">
                    <ul class="mb-0">@foreach ($copies as $c)<li class="sous-texte">{{ $c->fichier->chemin }}</li>@endforeach</ul>
                </x-carte>
            @endif
        </div>
    </div>
@endsection
