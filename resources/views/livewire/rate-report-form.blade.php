@use('App\Models\Country')
@use('App\Models\RateReport')

@php($id = 'rate-report-'.$this->getId())

<div class="mt-4" data-rate-report>
    @if($sent)
        <p class="flex items-start gap-1.5 text-sm font-medium text-success" role="status">
            <x-ui.icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ __('ui.rate_report.sent') }}
        </p>
    @elseif($country)
        <button
            type="button"
            class="app-link inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold"
            x-on:click="$wire.open = ! $wire.open; if ($wire.open) $nextTick(() => $refs.rateType.focus())"
            aria-expanded="{{ $open ? 'true' : 'false' }}"
            x-bind:aria-expanded="$wire.open.toString()"
            aria-controls="{{ $id }}"
        >
            <x-ui.icon name="flag" class="size-4" />
            {{ __('ui.rate_report.open') }}
        </button>

        <form id="{{ $id }}" wire:submit="submit" x-show="$wire.open" @style(['display: none' => ! $open]) class="mt-2 grid gap-3 rounded-control border border-line bg-surface-subtle p-4 sm:grid-cols-2" novalidate>
            <div>
                <label for="{{ $id }}-type" class="mb-1.5 block font-display text-[0.8125rem] font-medium text-ink-muted">{{ __('ui.rate_report.rate_label') }}</label>
                <select id="{{ $id }}-type" x-ref="rateType" wire:model="rateType" class="app-select h-11">
                    @foreach(RateReport::RATE_TYPES as $type)
                        @php($shown = $country->rateForType($type))
                        <option value="{{ $type }}">{{ __('ui.rate_type.'.$type) }}{{ $shown !== null ? ' '.Country::formatPercent($shown) : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $id }}-rate" class="mb-1.5 block font-display text-[0.8125rem] font-medium text-ink-muted">{{ __('ui.rate_report.correct_label') }}</label>
                <div class="relative">
                    <input
                        id="{{ $id }}-rate"
                        wire:model="correctRate"
                        type="text"
                        inputmode="decimal"
                        autocomplete="off"
                        maxlength="6"
                        class="app-field tabular h-11 pr-9"
                        aria-required="true"
                        @error('correctRate') aria-invalid="true" aria-describedby="{{ $id }}-rate-error" @enderror
                    >
                    <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-sm font-semibold text-ink-quiet" aria-hidden="true">%</span>
                </div>
            </div>
            <div class="sm:col-span-2">
                <label for="{{ $id }}-source" class="mb-1.5 block font-display text-[0.8125rem] font-medium text-ink-muted">{{ __('ui.rate_report.source_label') }}</label>
                <input
                    id="{{ $id }}-source"
                    wire:model="sourceUrl"
                    type="url"
                    inputmode="url"
                    autocomplete="off"
                    maxlength="500"
                    placeholder="https://"
                    class="app-field h-11"
                    @error('sourceUrl') aria-invalid="true" aria-describedby="{{ $id }}-source-error" @enderror
                >
            </div>
            <input type="text" wire:model="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

            @error('correctRate')
                <p id="{{ $id }}-rate-error" class="text-xs font-medium text-danger sm:col-span-2" role="alert">{{ $message }}</p>
            @enderror
            @error('sourceUrl')
                <p id="{{ $id }}-source-error" class="text-xs font-medium text-danger sm:col-span-2" role="alert">{{ $message }}</p>
            @enderror

            <div class="sm:col-span-2">
                <button type="submit" class="app-button-secondary h-10 min-h-10 px-4" wire:loading.attr="disabled" wire:target="submit">
                    <span wire:loading.remove wire:target="submit" class="inline-flex"><x-ui.icon name="flag" class="size-4" /></span>
                    <span wire:loading wire:target="submit" class="size-4 animate-spin rounded-full border-2 border-action/30 border-t-action" aria-hidden="true"></span>
                    {{ __('ui.rate_report.submit') }}
                </button>
            </div>
        </form>
    @endif
</div>
