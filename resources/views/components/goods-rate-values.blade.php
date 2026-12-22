@props(['rates'])

@use('App\Models\Country')

<span class="tabular font-bold text-ink">{{ collect($rates)->map(fn (array $rate) => $rate['rate'] === 0.0 ? __('ui.goods.exempt') : Country::formatPercent($rate['rate']))->implode(' / ') }}</span>
