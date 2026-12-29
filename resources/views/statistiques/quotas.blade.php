{{-- Quotas des autorisations de coupe ou d'importation citées par les transports du Drive, par statut --}}
@php $parStatut = $quotas[$nature] ?? collect(); @endphp
@if ($parStatut->sum() > 0)
    <x-carte :titre="$titre">
        <x-barres :couleur="$couleur ?? 'transport'" :lignes="collect(\App\Models\AutorisationCitee::QUOTAS)->map(fn ($libelle, $code) => (object) [
            'libelle' => $libelle, 'valeur' => (int) ($parStatut[$code] ?? 0),
            'lien' => route('citees.index', array_filter(['nature' => $nature, 'quota' => $code, 'famille' => $nature === 'coupe' ? 'coupe' : null, 'du' => $filtres['du'] ?? null, 'au' => $filtres['au'] ?? null, 'type' => $filtres['type'] ?? null])),
            'note' => round(100 * ($parStatut[$code] ?? 0) / max(1, $parStatut->sum())).' %'])->filter(fn ($l) => $l->valeur > 0)->values()" />
        <p class="form-text mb-0">{{ \App\Support\Format::nombre($parStatut->sum()) }} autorisation(s) datée(s) de la période, reconstituée(s) à partir des transports qui les citent.</p>
    </x-carte>
@endif
