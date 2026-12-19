@props(['id', 'titre' => '', 'action' => '', 'taille' => 'modal-lg', 'bouton' => 'Enregistrer'])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-hidden="true" data-modal-formulaire data-action-defaut="{{ $action }}" data-titre-defaut="{{ $titre }}">
    <div class="modal-dialog {{ $taille }} modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ $action }}" data-ajax enctype="multipart/form-data" novalidate>
            @csrf
            <input type="hidden" name="_method" value="POST">
            <div class="modal-header">
                <h2 class="modal-title h5"><span class="texte">{{ $titre }}</span></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body"><div class="row">{{ $slot }}</div></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fermer</button>
                <button type="submit" class="btn btn-primary">{{ $bouton }}</button>
            </div>
        </form>
    </div>
</div>
