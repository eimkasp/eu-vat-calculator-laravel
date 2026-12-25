At the end of the changelog page, below the list of releases, add one line with the number of released versions per year, newest year first, for example: `Releases per year: 2026: 12, 2025: 3`. Leave out the unreleased section and releases without a date.

Do it in `resources/views/livewire/changelog.blade.php` only, as a paragraph with `data-releases-per-year`; the component class stays as it is, and the text can stay English like the rest of the page. Run the tests that cover your change; I run the full check before I commit.
