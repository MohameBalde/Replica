@props(['name'])
{{-- Message d'erreur d'un champ. Toujours dans la page : resources/js/formulaires.js peut aussi le remplir sans la recharger. --}}
@php $message = $errors->first($name) ?: $errors->first($name.'.*'); @endphp
<p {{ $attributes->class('error') }} data-error="{{ $name }}" role="alert" @if (! $message) hidden @endif>{{ $message }}</p>
