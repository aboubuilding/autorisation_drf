<ul class="list-unstyled mb-0">
    @forelse ($historique as $h)
        <li class="mb-1"><span class="form-text">{{ $h->created_at->format('d/m/Y H:i') }} — {{ $h->user?->name ?? 'Système' }}</span><br>
            {{ Str::ucfirst(str_replace('_', ' ', $h->action)) }}@if (! empty($h->apres['commentaire'] ?? $h->apres['motif'] ?? null)) : « {{ $h->apres['commentaire'] ?? $h->apres['motif'] }} »@endif</li>
    @empty
        <li class="drf-vide">Aucun commentaire.</li>
    @endforelse
</ul>
