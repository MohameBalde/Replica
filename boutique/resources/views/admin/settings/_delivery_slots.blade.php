{{-- Jour et heure au choix du client : jours, créneaux, délai. --}}
@php
    $now = $slots->settings();
    // Après une erreur, une case décochée n'est pas renvoyée par le navigateur : on lit l'ancienne saisie sans valeur par défaut.
    $back = (bool) old('use_slots');
    $on = $back || $slots->isSet();
    $days = $back ? array_map('intval', (array) old('days', [])) : $now['days'];
    $rows = array_pad(array_values($back ? (array) old('slots', []) : $now['slots']), \App\Support\DeliverySlots::MAX, ['from' => '', 'to' => '']);
@endphp
<section class="border-t-8 border-surface p-4" id="creneaux">
    <form method="POST" action="{{ route('admin.delivery.slots') }}" novalidate>
        @csrf @method('PUT')
        <h2 class="section-title">Jour et heure de livraison</h2>
        <label class="card mb-4 flex items-center gap-3 p-4">
            <span class="flex-1">
                <span class="block font-semibold">Le client choisit quand il est livré</span>
                <span class="text-sm text-text-muted">Il choisit un jour et un créneau en commandant. Moins de clients absents.</span>
            </span>
            <span class="switch"><input type="checkbox" role="switch" name="use_slots" value="1" @checked($on)
                  onchange="document.getElementById('slots-config').hidden = !this.checked"><span></span></span>
        </label>

        <div id="slots-config" @unless ($on) hidden @endunless>
            <fieldset class="field">
                <legend class="label">Jours de livraison</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Support\OpeningHours::DAYS as $day => $name)
                        <label class="flex min-h-tap cursor-pointer items-center gap-2 rounded-md border border-border px-3 has-checked:border-accent has-checked:bg-accent-soft/40">
                            <input type="checkbox" name="days[]" value="{{ $day }}" class="size-5 accent-accent" aria-label="{{ $name }}" @checked(in_array($day, $days, true))> {{ mb_substr($name, 0, 3) }}
                        </label>
                    @endforeach
                </div>
                @error('days')<p class="error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset class="field">
                <legend class="label">Créneaux</legend>
                <div class="space-y-2">
                    @foreach ($rows as $i => $row)
                        <div class="grid grid-cols-[1.5rem_1fr_auto_1fr] items-center gap-2">
                            <span class="text-sm text-text-muted" aria-hidden="true">{{ $i + 1 }}.</span>
                            <input class="input min-w-0 px-2" type="time" name="slots[{{ $i }}][from]" value="{{ $row['from'] ?? '' }}" aria-label="Créneau {{ $i + 1 }} : début">
                            <span class="text-text-muted">à</span>
                            <input class="input min-w-0 px-2" type="time" name="slots[{{ $i }}][to]" value="{{ ($row['to'] ?? '') === '24:00' ? '00:00' : ($row['to'] ?? '') }}" aria-label="Créneau {{ $i + 1 }} : fin">
                        </div>
                        @foreach (["slots.$i", "slots.$i.from", "slots.$i.to"] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
                    @endforeach
                </div>
                @error('slots')<p class="error">{{ $message }}</p>@enderror
                <p class="help">Ligne vide = ignorée. Heures de Conakry.</p>
            </fieldset>

            <div class="field">
                <label class="label" for="notice">Commander au plus tard</label>
                <select class="input" id="notice" name="notice">
                    @foreach (\App\Support\DeliverySlots::NOTICES as $hours => $label)
                        <option value="{{ $hours }}" @selected((int) old('notice', $now['notice']) === $hours)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="help">Le temps de préparer. Un créneau trop proche disparaît tout seul.</p>
            </div>

            <label class="mb-4 flex min-h-tap items-center gap-3">
                <span class="flex-1"><span class="block font-semibold">Choix obligatoire</span>
                    <span class="text-sm text-text-muted">Sinon, le client peut laisser « Dès que possible ».</span></span>
                <span class="switch"><input type="checkbox" role="switch" name="slots_required" value="1" @checked($back ? old('slots_required') : $now['required'])><span></span></span>
            </label>
        </div>
        <button class="btn btn-primary" type="submit">Enregistrer</button>
    </form>
</section>
