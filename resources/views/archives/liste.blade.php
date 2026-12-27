<x-table-drf :lignes="$lignes" vide="Aucune archive.">
    <x-slot:entetes><th>Numéro</th><th>Dossier</th><th>Fichiers et empreintes</th><th>Synchronisation</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $d)
        <tr>
            <td><a href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}">{{ $d->libelle_numero }}</a></td>
            <td>{{ $d->type->code }}/{{ $d->annee }}</td>
            <td>
                @foreach ($d->fichiers as $f)
                    <div class="mb-1">
                        <a href="{{ route('fichiers.voir', $f) }}" target="_blank"><i class="fas fa-file{{ $f->nature === 'pdf' ? '-pdf' : '' }}"></i> {{ basename($f->chemin) }}</a>
                        <code title="{{ $f->sha256 }}">{{ substr($f->sha256, 0, 12) }}…</code>
                    </div>
                @endforeach
            </td>
            <td>
                @php $present = $d->chemin_archive && rescue(fn () => $archive->disque()->exists($d->chemin_archive), false, false); @endphp
                <span class="badge text-bg-{{ $present ? 'success' : 'warning' }}">{{ $present ? 'synchronisé' : ($d->chemin_archive ? 'fichier absent' : 'en attente') }}</span>
            </td>
            <td class="text-end">
                <x-actions>
                    @foreach ($d->fichiers as $f)
                    <li><h6 class="dropdown-header">{{ strtoupper($f->nature) }}</h6></li>
                    <li><a class="dropdown-item" href="{{ route('fichiers.voir', $f) }}?telecharger=1"><i class="fas fa-download fa-fw me-2"></i>Télécharger</a></li>
                    <li><button type="button" class="dropdown-item" data-copier="{{ $f->drive_file_id ? 'https://drive.google.com/file/d/'.$f->drive_file_id.'/view' : $f->chemin }}"><i class="fas fa-link fa-fw me-2"></i>Copier le lien Drive</button></li>
                    <li><button type="button" class="dropdown-item" data-action-url="{{ route('archives.verifier', $f) }}"><i class="fas fa-fingerprint fa-fw me-2"></i>Vérifier l’empreinte</button></li>
                    @endforeach
                    @can('archives.relancer')<li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.archiver', [$d->famille(), $d->id]) }}"><i class="fas fa-rotate fa-fw me-2"></i>Relancer l’archivage</button></li>@endcan
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
