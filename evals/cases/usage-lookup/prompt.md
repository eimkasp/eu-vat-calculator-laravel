Before a clean-up I need to know which of these PHP methods are still called from anywhere in the repository (`app`, `config`, `database`, `resources`, `routes` or `tests`), not counting their own definition:

`vatRate`, `comparable`, `fold`, `recordSuccess`, `supplement`, `regions`, `isStale`, `vatRateRules`, `standardRates`, `recordFailure`, `crossBorder`, `incrementRequests`

Most of these names also appear inside longer names or as ordinary words, so check that a hit is a call to the method. Do not change anything. Answer with one line per method, `name: used` or `name: unused`, and nothing else.
