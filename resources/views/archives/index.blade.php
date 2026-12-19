@extends('layouts.app')
@section('titre', 'Archives')
@section('icone', 'fa-box-archive')
@section('fil', 'Documents et Drive')
@section('contenu')
    <x-filtres>
        <x-filtre nom="famille" label="Famille" :options="\App\Enums\Famille::options()" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="annee" label="Année" type="number" />
        <x-filtre nom="numero" label="Numéro" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
@push('scripts')
<script>
$(document).on('click', '[data-copier]', function () {
    const texte = $(this).data('copier');
    (navigator.clipboard ? navigator.clipboard.writeText(texte) : Promise.reject()).then(
        () => DRF.toast('Lien copié.', 'success'), () => DRF.toast(texte, 'info', 'Copiez ce chemin'));
});
</script>
@endpush
