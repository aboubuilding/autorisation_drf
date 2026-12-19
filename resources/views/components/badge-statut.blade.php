@props(['statut'])
@php
    $couleurs = ['ouverte' => 'success', 'soldee' => 'secondary', 'annulee' => 'danger', 'nouveau' => 'warning', 'en_traitement' => 'info',
        'valide' => 'success', 'rejete' => 'danger', 'doublon' => 'secondary', 'a_analyser' => 'secondary', 'analyse' => 'info',
        'a_verifier' => 'warning', 'erreur' => 'danger', 'inventaire' => 'info', 'analyse_en_cours' => 'info', 'termine' => 'success'];
    $couleur = method_exists($statut, 'couleur') ? $statut->couleur() : ($couleurs[$statut->value ?? $statut] ?? 'secondary');
    $libelle = is_object($statut) ? $statut->libelle() : Str::ucfirst(str_replace('_', ' ', $statut));
@endphp
<span {{ $attributes->class("badge text-bg-$couleur") }}>{{ $libelle }}</span>
