sed -i '' 's#The standard rate applies to most goods and services\.#Reduced rates apply only to the goods and services a country lists.#' resources/views/styleguide/examples/surface-note.blade.php
SEO_CANONICAL_URL=https://eu-vat.info php artisan design-system:storybook
