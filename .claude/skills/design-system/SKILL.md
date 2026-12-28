---
name: design-system
description: EU VAT Info design system rules. Use whenever you create or change a Blade view, a Livewire component's markup, resources/css/app.css or an Alpine UI component, or when you review UI changes.
---

# EU VAT Info design system

`DESIGN.md` at the repository root is the source of truth. Read its **Quick start for agents** and the recipe of the component you need before you edit markup: colours, radii, surfaces and buttons are described there and nowhere else.

`tests/Feature/DesignSystemTest.php` fails on raw palette or literal colours, `dark:` variants, default shadows, blur, gradients, undocumented tokens or `app-*` classes, and images without `alt`.

- New strings go to `lang/en/ui.php` and all 24 locales.
- A new token or component class is documented in `DESIGN.md` in the same change; a new component also gets an example in `resources/views/styleguide/examples` and a specimen on `/styleguide`.
- After changing an example, a component it uses or `app.css`, run `php artisan design-system:storybook` once and commit `storybook/`.

## Verify before you finish

```bash
npm run build
php artisan test tests/Feature/DesignSystemTest.php tests/Feature/StyleguideTest.php tests/Feature/StorybookExportTest.php
vendor/bin/pint --test
```

Check the changed pages in light and dark mode at 390px and 1440px wide.
