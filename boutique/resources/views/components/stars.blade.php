@props(['rating'])
{{-- Étoiles pleines jusqu'à la note (arrondie) ; le chiffre exact est lu par les lecteurs d'écran. --}}
@php $full = (int) round($rating); @endphp
<span {{ $attributes->class('whitespace-nowrap') }} role="img" aria-label="{{ str_replace('.', ',', (string) $rating) }} sur 5"><span class="text-star" aria-hidden="true">{{ str_repeat('★', $full) }}</span><span class="text-border-input" aria-hidden="true">{{ str_repeat('☆', 5 - $full) }}</span></span>
