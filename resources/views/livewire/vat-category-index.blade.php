@use('App\Models\Country')
@use('App\Support\Seo\SeoPolicy')
@use('App\Support\Vat\GoodsCategories')

@php
    $host = app(SeoPolicy::class)->canonicalHost();
    $canonical = $host.locale_path('/vat-rates/categories');
@endphp

@section('seo')
    <x-seo-meta :title="__('ui.goods.meta_title')" :description="__('ui.goods.description')" :url="$canonical">
        <x-json-ld :data="[
            '@type' => 'CollectionPage',
            '@id' => $canonical.'#webpage',
            'name' => __('ui.goods.title'),
            'url' => $canonical,
            'inLanguage' => app()->getLocale(),
            'dateModified' => $categories->max('updated_at')->toIso8601String(),
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $categories->count(),
                'itemListElement' => $categories->map(fn (array $category, int $index) => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => GoodsCategories::name($category['slug']),
                    'url' => $host.locale_path('/vat-rates/categories/'.$category['slug']),
                ])->all(),
            ],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header :title="__('ui.goods.title')" :breadcrumbs="[__('ui.goods.title') => '']" />

    <div class="app-container space-y-6 py-8 sm:py-10">
        <x-rate-freshness :updated="$categories->max('updated_at')" :checked="$categories->max('last_verified_at')" />

        <section class="app-surface overflow-hidden" aria-label="{{ __('ui.goods.title') }}">
            <table class="app-table">
                <thead>
                    <tr>
                        <th scope="col" class="pl-5 sm:pl-6">{{ __('ui.goods.category') }}</th>
                        <th scope="col" class="hidden text-right sm:table-cell">{{ __('ui.goods.countries') }}</th>
                        <th scope="col" class="pr-5 text-right sm:pr-6">{{ __('ui.goods.range') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($categories as $category)
                        <tr class="transition-colors hover:bg-surface-subtle">
                            <th scope="row" class="pl-5 text-left sm:pl-6">
                                <a class="flex min-h-8 items-center font-semibold text-ink hover:text-action" href="{{ locale_path('/vat-rates/categories/'.$category['slug']) }}">{{ GoodsCategories::name($category['slug']) }}</a>
                            </th>
                            <td class="tabular hidden text-right text-ink-muted sm:table-cell">{{ $category['country_count'] }}</td>
                            <td class="tabular pr-5 text-right font-semibold whitespace-nowrap text-ink sm:pr-6">{{ collect([$category['minimum_rate'], $category['maximum_rate']])->unique()->map(fn (float $rate) => Country::formatPercent($rate))->implode(' – ') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section aria-labelledby="goods-countries">
            <h2 id="goods-countries" class="text-lg font-semibold text-ink">{{ __('ui.goods.countries') }}</h2>
            <x-goods-country-links :countries="$countries" class="mt-4" />
        </section>
    </div>
</div>
