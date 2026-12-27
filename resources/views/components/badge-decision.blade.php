@props(['dossier'])
@if ($dossier->estEmis())
    <span {{ $attributes->class(['badge', 'text-bg-success' => $dossier->dossier_valide === true, 'text-bg-danger' => $dossier->dossier_valide === false,
        'text-bg-warning' => $dossier->dossier_valide === null]) }}>{{ $dossier->libelleDecision() }}</span>
@endif
