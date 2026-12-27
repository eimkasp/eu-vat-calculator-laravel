Which parts of the design system are left over? Check these lists; do not change anything.

A. Utility classes: which of them does no Blade template use, apart from the styleguide's (`resources/views/styleguide/` and `resources/views/livewire/styleguide.blade.php`)? A use with a variant such as `hover:` counts.
`bg-brand-soft`, `shadow-key`, `shadow-card`, `shadow-workflow`, `shadow-floating`, `bg-code`, `on-brand`, `text-success`

B. Icons from `resources/views/components/ui/icon.blade.php`: which names appear in quotes nowhere else in the templates or in `app`?
`arrow-down-right`, `building`, `external`, `keyboard`, `server`, `rss`, `table`

C. Blade components: which of them does no template use as a tag (`<x-name`)?
`breadcrumbs`, `banner-display`, `compare-picker`, `toasts`, `goods-country-links`, `useful-vat-links`

Finish with exactly three lines, the names in alphabetical order, separated by a comma and a space:

`A: name, name`
`B: name, name`
`C: name, name`
