{{-- Jour, puis « de … à … » (heures facultatives). Sert à la fiche commande et à la commande saisie à la main. --}}
@php $o = $order ?? null; $to = $o?->deliver_to === '24:00' ? '00:00' : $o?->deliver_to; @endphp
<div class="field">
    <label class="label" for="deliver_on">Jour</label>
    <input class="input @error('deliver_on') is-invalid @enderror" type="date" id="deliver_on" name="deliver_on" value="{{ old('deliver_on', $o?->deliver_on) }}" min="{{ \App\Support\Period::today() }}">
    @error('deliver_on')<p class="error">{{ $message }}</p>@enderror
</div>
<div class="grid grid-cols-2 gap-2">
    @foreach (['deliver_from' => ['De', $o?->deliver_from], 'deliver_to' => ['À', $to]] as $name => [$label, $value])
        <div class="field">
            <label class="label" for="{{ $name }}">{{ $label }} <span class="font-normal text-text-muted">(facultatif)</span></label>
            <input class="input min-w-0 px-2" type="time" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $value) }}">
        </div>
    @endforeach
</div>
