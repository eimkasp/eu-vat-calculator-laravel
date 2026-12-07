---
title: "EU VAT reverse charge mechanism: when it applies and how to invoice"
slug: "eu-vat-reverse-charge-guide"
description: "How the EU B2B reverse charge works under Articles 44 and 196 of the VAT Directive, when it is mandatory, what goes on the invoice and common errors to avoid."
published_at: "2026-12-06"
updated_at: "2026-12-06"
author: "EU VAT Info (UAB BusinessPress)"
category: "B2B compliance"
tags:
  - "Reverse charge"
  - "B2B services"
  - "Invoicing"
  - "Article 196"
sources:
  - title: "European Commission: Place of taxation rules for VAT"
    url: "https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/place-taxation_en"
  - title: "European Commission: Persons liable for payment of VAT"
    url: "https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/persons-liable-vat_en"
  - title: "European Commission: VAT invoicing rules"
    url: "https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/invoicing_en"
  - title: "Council Directive 2006/112/EC (EU VAT Directive)"
    url: "https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32006L0112"
---

When a business in one EU member state sells services to a VAT-registered business in another EU member state, the **reverse charge mechanism** prevents the supplier from having to register for VAT in the customer's country. Instead of the supplier charging VAT, the business customer accounts for VAT on its own domestic VAT return.

## What the reverse charge actually changes

Under the standard VAT model, the supplier collects VAT from the customer and pays it to the tax authority. Under the reverse charge, **liability shifts to the buyer** (Article 196 of Council Directive 2006/112/EC):

1. **The supplier issues an invoice with 0% VAT** and includes a reverse-charge statement.
2. **The customer calculates VAT at its domestic rate** (standard or reduced, depending on the service) and declares it as **output VAT** on its VAT return.
3. **If the customer carries on fully taxable business activities**, it simultaneously deducts the same amount as **input VAT** on the same return, resulting in zero net cash outlay.

If the customer is partially exempt (for example, a bank, insurer or healthcare provider), it still owes the output VAT under the reverse charge but can deduct only its recoverable proportion.

## When cross-border EU reverse charge applies

The mandatory cross-border EU B2B reverse charge applies when **all four conditions** are met:

| Condition | What to verify |
| --- | --- |
| Place of supply is the customer's EU member state | General B2B service rule (Article 44) applies, with no physical-location exception |
| Supplier is not established in the customer's country | Supplier has no fixed establishment in the buyer's member state participating in the supply |
| Customer is a taxable person | Customer provides a valid EU VAT number verified in VIES |
| Supply is not exempt in the customer's country | Financial, insurance or medical exemptions may mean no VAT is due |

### Services that do NOT follow the general reverse charge

Before omitting VAT on a cross-border B2B invoice, rule out the place-of-supply exceptions in the VAT Directive:

- **Services connected with immovable property (Article 47):** Construction, architectural work on a specific site, estate agency and hotel accommodation are taxed where the property is located.
- **Physical event admission (Article 53):** Tickets to in-person conferences, trade fairs, exhibitions and sporting events are taxed where the venue sits.
- **Short-term hiring of means of transport (Article 56):** Rentals up to 30 days (90 days for vessels) are taxed where the vehicle is actually placed at the customer's disposal.
- **Restaurant and catering services (Article 55):** Taxed where physically carried out.

## Mandatory fields on a reverse-charge invoice

Under Article 226 of the VAT Directive, a cross-border B2B reverse-charge invoice must contain:

- Supplier name, address and EU VAT identification number
- Customer name, address and **valid EU VAT identification number**
- Sequential invoice number, issue date and supply date
- Clear description and net value of the services supplied
- **Explicit notation:** `"Reverse charge"` (in English or the equivalent official term in the invoice language, optionally citing Article 196 of Directive 2006/112/EC)

Do **not** write `"VAT exempt"` on a taxable reverse-charge invoice. A reverse-charge supply is taxable in the customer's member state; it is simply accounted for by the recipient rather than the supplier.

## Worked invoicing example

Suppose a Lithuanian software agency (`LT100019070512`) provides UX design services worth **EUR 3,000.00** to a German manufacturing company (`DE...`):

1. The agency validates the German VAT ID using the [EU VAT number validator](/vat-number-validator/germany) and records the VIES consultation reference.
2. The agency issues the invoice for **EUR 3,000.00 net** with **EUR 0.00 VAT** and the statement: *"Reverse charge — customer to account for VAT under Article 196 of Directive 2006/112/EC."*
3. The agency reports the EUR 3,000.00 supply on its periodic **EC Sales List (recapitulative statement)** under the German customer's VAT number.
4. The German buyer self-assesses **19% German VAT (EUR 570.00)** on its German VAT return and claims EUR 570.00 input VAT if fully taxable.

## Common mistakes that trigger audit assessments

- **Accepting a local tax ID instead of an EU VIES VAT number:** Some countries issue domestic tax numbers that are not activated for intra-EU trade. Always check VIES before issuing a reverse-charge invoice.
- **Forgetting the EC Sales List:** Tax authorities cross-check suppliers' EC Sales Lists against buyers' reverse-charge declarations. Missing filings trigger automated mismatch inquiries.
- **Applying reverse charge to domestic transactions indiscriminately:** Domestic reverse-charge rules exist only for designated high-risk sectors (such as construction, scrap metal or emissions trading) defined nationally—never automatically across general services.

## Related tools and guides

- [EU B2B services VAT guide](/vat-guides/b2b-services)
- [VIES VAT number validator](/vat-number-validator)
- [EU VAT calculator](/vat-calculator)
