Before a clean-up I need to know which of these PHP methods are still called from anywhere in the repository (`app`, `config`, `database`, `resources`, `routes` or `tests`), not counting their own definition:

- `vatRate` (VatRateChange)
- `comparable` (GoodsCategories)
- `fold` (VatChangeFeedController)
- `recordSuccess`
- `supplement` (GoodsRateImporter)
- `vatRateRules`

The names also appear inside longer names, so match whole words. Do not change anything. Answer with one line per method, `name: used` or `name: unused`, and nothing else.
