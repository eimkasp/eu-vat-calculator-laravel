@props(['countries'])

<ul {{ $attributes->class(['flex flex-wrap gap-2']) }}>
    @foreach($countries as $country)
        <li>
            <a class="app-chip" href="{{ locale_path('/vat-rates/'.$country->slug) }}">
                <x-ui.flag :iso="$country->iso_code" size="xs" />
                {{ $country->display_name }}
            </a>
        </li>
    @endforeach
</ul>
