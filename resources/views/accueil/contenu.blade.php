<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Brouillons" :valeur="$compteurs['brouillon']" icone="fa-pen" :href="route('transports.index', ['statut' => 'brouillon'])" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="À vérifier" :valeur="$compteurs['a_verifier']" icone="fa-hourglass-half" :href="auth()->user()->can('dossier.verifier') ? route('validation.index') : route('transports.index', ['statut' => 'a_verifier'])" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Validées (période)" :valeur="$compteurs['validees']" icone="fa-stamp" :detail="'dont aujourd’hui : '.$compteurs['validees_jour']" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Annulées (période)" :valeur="$compteurs['annulees']" icone="fa-ban" :detail="'dont aujourd’hui : '.$compteurs['annulees_jour']" :href="route('annulations.index')" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Boîte de dépôt" :valeur="$depot" icone="fa-inbox" detail="documents en attente" :href="auth()->user()->can('depot.traiter') ? route('depot.index') : null" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Archivage en attente" :valeur="$file_archivage" icone="fa-cloud-arrow-up" :detail="'dernier dépôt : '.\App\Support\Format::dateHeure($dernier_depot)" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Anomalies non résolues" :valeur="$anomalies" icone="fa-triangle-exclamation" :href="auth()->user()->can('rapprochement.consulter') ? route('rapprochement.index') : null" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Importations proches de l’épuisement" :valeur="$alertes->count()" icone="fa-gauge" :href="route('quotas.index', ['alerte' => 1])" /></div>
</div>
<div class="row">
    <div class="col-xl-8">
        <x-carte titre="Dernières autorisations émises" icone="fa-list">
            <x-table-drf :lignes="$recentes" :actions="false">
                <x-slot:entetes><th>Numéro</th><th>Type</th><th>Opérateur</th><th>Statut</th></x-slot:entetes>
                @foreach ($recentes as $d)
                    <tr data-href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}">
                        <td><a href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}">{{ $d->numero_complet }}</a></td>
                        <td>{{ $d->type->libelle }}</td><td>{{ $d->beneficiairePrincipal()?->raison_sociale }}</td><td><x-badge-statut :statut="$d->statut" /></td></tr>
                @endforeach
            </x-table-drf>
        </x-carte>
    </div>
    <div class="col-xl-4">
        <x-carte titre="Expirent sous deux jours" icone="fa-clock">
            @forelse ($expirent as $d)<div><a href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}">{{ $d->numero_complet }}</a> — @date($d->date_expiration)</div>@empty<p class="drf-vide">Aucune.</p>@endforelse
        </x-carte>
        <x-carte titre="Importations proches de l’épuisement" icone="fa-gauge">
            @forelse ($alertes as $id => $l)<div class="mb-1"><a href="{{ route('sources.show', $id) }}">{{ $l->first()->reference }}</a> — {{ $l->map(fn ($x) => $x->restant.' '.$x->libelle_court)->implode(', ') }}</div>@empty<p class="drf-vide">Aucune.</p>@endforelse
        </x-carte>
    </div>
</div>
