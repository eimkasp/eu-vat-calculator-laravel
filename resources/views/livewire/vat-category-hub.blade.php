@use('App\Models\Country')
@use('App\Support\Seo\SeoPolicy')
@use('App\Support\Vat\GoodsCategories')

@php
    $host = app(SeoPolicy::class)->canonicalHost();
    $canonical = $host.locale_path('/vat-rates/categories/'.$summary['slug']);
    $name = GoodsCategories::name($summary['slug']);
    $title = __('ui.goods.category_title', ['category' => $name]);
    $description = __('ui.goods.category_desc', ['category' => $name]);
@endphp

@section('seo')
    <x-seo-meta :title="$title" :description="$description" :url="$canonical">
        <x-json-ld :data="[
            '@type' => 'CollectionPage',
            '@id' => $canonical.'#webpage',
            'name' => $title,
            'url' => $canonical,
            'inLanguage' => app()->getLocale(),
            'dateModified' => $summary['updated_at']->toIso8601String(),
            'isBasedOn' => config('services.tedb.page'),
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $listed->count(),
                'itemListElement' => $listed->map(fn (array $row, int $index) => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $row['country']->display_name,
                    'url' => $host.locale_path('/vat-rates/'.$row['country']->slug),
                ])->all(),
            ],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header :title="$title" :breadcrumbs="[__('ui.goods.title') => locale_path('/vat-rates/categories'), $name => '']" />

    <div class="app-container space-y-6 py-8 sm:py-10">
        <x-rate-freshness :updated="$summary['updated_at']" :checked="$summary['last_verified_at']" />

        <section class="app-surface overflow-hidden" aria-label="{{ $title }}">
            <table class="app-table">
                <thead>
                    <tr>
                        <th scope="col" class="pl-5 sm:pl-6">{{ __('ui.top_calc.country') }}</th>
                        <th scope="col" class="text-right">{{ $name }}</th>
                        <th scope="col" class="hidden pr-6 text-right sm:table-cell">{{ __('ui.compare.standard_rate') }}</th>
                    </tr>
                </thead>
                @foreach($listed as $row)
                    @php($hasNotes = $row['rates']->contains(fn (array $rate) => $rate['notes'] !== []))
                    <tbody>
                        <tr>
                            <th scope="row" class="pl-5 text-left sm:pl-6">
                                <a class="flex min-h-8 items-center gap-3 font-semibold text-ink hover:text-action" href="{{ locale_path('/vat-rates/'.$row['country']->slug).'#'.$summary['slug'] }}">
                                    <x-ui.flag :iso="$row['country']->iso_code" size="lg" class="h-5 w-[1.625rem]" />
                                    {{ $row['country']->display_name }}
                                </a>
                            </th>
                            <td class="pr-5 text-right sm:pr-4"><x-goods-rate-values :rates="$row['rates']" /></td>
                            <td class="tabular hidden pr-6 text-right text-ink-muted sm:table-cell">{{ Country::formatPercent($row['country']->standard_rate) }}</td>
                        </tr>
                        @if($hasNotes)
                            <tr>
                                <td colspan="3" class="border-t-0 px-5 pt-0 pb-1 sm:pl-[4.125rem]"><x-goods-rate-notes :rates="$row['rates']" :of="$row['country']->display_name" /></td>
                            </tr>
                        @endif
                    </tbody>
                @endforeach
            </table>
        </section>

        @if($notListed->isNotEmpty())
            <section aria-labelledby="not-listed">
                <h2 id="not-listed" class="text-lg font-semibold text-ink">{{ __('ui.goods.not_listed') }}</h2>
                <p class="mt-1 max-w-[64ch] text-sm leading-6 text-ink-muted">{{ __('ui.goods.not_listed_text') }}</p>
                <x-goods-country-links :countries="$notListed" class="mt-4" />
            </section>
        @endif

        <p class="app-note">
            <x-ui.icon name="info" class="mt-1 size-4 text-action" />
            <span>{{ __('ui.goods.disclaimer') }}</span>
        </p>

        <nav aria-label="{{ __('ui.goods.title') }}" class="flex flex-wrap gap-2">
            @foreach($categories->reject(fn (array $category) => $category['slug'] === $summary['slug']) as $category)
                <a class="app-chip" href="{{ locale_path('/vat-rates/categories/'.$category['slug']) }}">{{ GoodsCategories::name($category['slug']) }}</a>
            @endforeach
        </nav>
    </div>
</div>
