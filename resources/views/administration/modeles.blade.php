@extends('layouts.app')
@section('titre', 'Modèles de documents')
@section('icone', 'fa-file-word')
@section('fil', 'Administration')
@section('contenu')
<p class="form-text">Moteur actif : <strong>{{ $moteur }}</strong> (variable DOCUMENT_ENGINE). Les balises s’écrivent ${nom_de_balise}.</p>
@foreach ($types as $type)
<x-carte :titre="$type->libelle">
    <p>Modèle actif : <strong>{{ $type->modele_document ? basename($type->modele_document) : 'gabarit livré avec l’application' }}</strong>
        <a class="btn btn-sm btn-outline-secondary ms-2" href="{{ route('administration.modeles.essai', $type) }}" target="_blank"><i class="fas fa-print"></i> Aperçu et page d’essai</a>
        @if ($type->modele_document)<button class="btn btn-sm btn-outline-warning" data-action-url="{{ route('administration.modeles.activer', $type) }}" data-confirmer="Revenir au gabarit d’origine ?">Gabarit d’origine</button>@endif</p>
    @if ($versions = $modeles->versions($type))
    <table class="table table-sm"><thead><tr><th>Version</th><th>Fichier</th><th>Date</th><th>Balises manquantes</th><th class="text-end">Actions</th></tr></thead><tbody>
        @foreach (array_reverse($versions) as $v)
            <tr><td>{{ $v['version'] }} @if ($type->modele_document === $v['chemin'])<span class="badge text-bg-success">active</span>@endif</td>
                <td>{{ $v['nom'] }}</td><td>{{ \App\Support\Format::dateHeure($v['date']) }}</td>
                <td>{{ implode(', ', rescue(fn () => $modeles->manquantes($type, $v['chemin']), ['fichier illisible'], false)) ?: 'aucune' }}</td>
                <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('administration.modeles.essai', [$type, 'version' => $v['version']]) }}" target="_blank"><i class="fas fa-eye fa-fw me-2"></i>Aperçu</a></li>
                    <li><button type="button" class="dropdown-item" data-action-url="{{ route('administration.modeles.activer', [$type, 'version' => $v['version']]) }}"><i class="fas fa-check fa-fw me-2"></i>Activer</button></li>
                </x-actions>
            </td></tr>
        @endforeach
    </tbody></table>
    @endif
    <form method="POST" action="{{ route('administration.modeles.televerser', $type) }}" data-ajax data-recharger-page class="row g-2 align-items-end" enctype="multipart/form-data">
        @csrf
        <div class="col-md-6"><label class="form-label" for="m{{ $type->id }}">Nouveau modèle (.docx ou .html)</label><input class="form-control" type="file" name="fichier" id="m{{ $type->id }}" accept=".docx,.html,.htm" required></div>
        <div class="col-auto"><button class="btn btn-primary" type="submit">Téléverser</button></div>
    </form>
</x-carte>
@endforeach
<x-carte titre="Papier pré-imprimé : décalage de l’imprimante (mm)">
    <form method="POST" action="{{ route('administration.modeles.decalage') }}" data-ajax class="row">
        @csrf
        <x-champ nom="x" label="Horizontal" type="number" :valeur="$decalage['x']" col="col-md-3" />
        <x-champ nom="y" label="Vertical" type="number" :valeur="$decalage['y']" col="col-md-3" />
        <div class="col-md-3 mb-3 d-flex align-items-end"><button class="btn btn-outline-primary" type="submit">Enregistrer</button></div>
    </form>
</x-carte>
<x-carte titre="Balises disponibles">
    <div class="row">@foreach ($balises as $groupe => $liste)<div class="col-md-4"><h3 class="h6">{{ $groupe }}</h3>
        @foreach ($liste as $b => $desc)<div><code>${{ '{'.$b.'}' }}</code> {{ $desc }}</div>@endforeach</div>@endforeach</div>
</x-carte>
@endsection
