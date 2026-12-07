---
title: "How to calculate VAT: exact formulas for adding and removing VAT"
slug: "how-to-calculate-vat-add-remove-formulas"
description: "Step-by-step VAT formulas for adding VAT to net amounts, extracting VAT from gross prices, avoiding the percentage-subtraction mistake and rounding on EU invoices."
published_at: "2026-12-03"
updated_at: "2026-12-03"
author: "EU VAT Info (UAB BusinessPress)"
category: "VAT calculation"
tags:
  - "VAT formula"
  - "Invoicing"
  - "Rounding"
  - "Calculator"
sources:
  - title: "Council Directive 2006/112/EC: Taxable amount and rates"
    url: "https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32006L0112"
  - title: "European Commission: Your Europe VAT rules and rates"
    url: "https://europa.eu/youreurope/business/finance-and-tax/vat/vat-rules-rates/index_en.htm"
---

Whether you are drafting a net quote, breaking down an expense receipt or checking an incoming supplier invoice, VAT arithmetic uses two distinct formulas. Confusing the two—especially when extracting VAT from a VAT-inclusive price—is one of the most common bookkeeping errors.

## 1. Adding VAT to a net amount

When you start with a **net price** (excluding VAT) and want the **gross price** (including VAT):

```text
VAT amount  = Net amount × (Rate / 100)
Gross total = Net amount × (1 + Rate / 100)
```

### Example: Adding 21% VAT (e.g. Netherlands, Belgium, Spain, Lithuania)
Suppose a service is quoted at **EUR 1,000.00 net**:

- Multiplier: `1 + 21 / 100 = 1.21`
- **VAT amount:** `1,000.00 × 0.21 = EUR 210.00`
- **Gross total:** `1,000.00 × 1.21 = EUR 1,210.00`

## 2. Removing (extracting) VAT from a gross amount

When a customer paid a **gross price** (VAT already included) and you need to find the original **net amount** and **VAT portion**, you must **divide**, not multiply:

```text
Net amount = Gross total / (1 + Rate / 100)
VAT amount = Gross total - Net amount
```

### Why subtracting the percentage directly is wrong
If someone tries to "remove 20% VAT" from **EUR 120.00 gross** by subtracting 20% (`120 × 0.20 = 24`), they get `EUR 96.00 net`—which is wrong! Adding 20% back to EUR 96.00 gives only `EUR 115.20`, not EUR 120.00.

Using the division formula instead:
- Multiplier: `1 + 20 / 100 = 1.20`
- **Net amount:** `120.00 / 1.20 = EUR 100.00`
- **VAT amount:** `120.00 - 100.00 = EUR 20.00`

### Quick reference multipliers for common EU rates

| VAT rate | Add VAT multiplier | Remove VAT divisor | VAT share of gross |
| --- | --- | --- | --- |
| **5%** | `× 1.05` | `÷ 1.05` | `4.7619%` |
| **7%** | `× 1.07` | `÷ 1.07` | `6.5421%` |
| **10%** | `× 1.10` | `÷ 1.10` | `9.0909%` |
| **19%** | `× 1.19` | `÷ 1.19` | `15.9664%` |
| **20%** | `× 1.20` | `÷ 1.20` | `16.6667%` |
| **21%** | `× 1.21` | `÷ 1.21` | `17.3554%` |
| **23%** | `× 1.23` | `÷ 1.23` | `18.6992%` |
| **25%** | `× 1.25` | `÷ 1.25` | `20.0000%` |
| **27%** | `× 1.27` | `÷ 1.27` | `21.2598%` |

## 3. Handling rounding on multi-line invoices

EU invoicing rules allow VAT to be rounded either **per line item** or **on the total taxable amount per VAT rate** (Article 226/175 principles and national rules). To avoid 1-cent discrepancies:

1. **Group lines by VAT rate** (for example, all 21% lines together and all 9% lines together).
2. **Sum the net amounts per rate group** and apply the VAT percentage once to each rate subtotal, rounding half-up to the nearest cent (`0.01`).
3. **Never mix different VAT rates** into a single blended percentage on a VAT invoice—each rate must be shown separately.

## 4. Currencies outside the eurozone

Several EU member states (including Bulgaria until euro adoption, Czechia, Denmark, Hungary, Poland, Romania and Sweden) use national currencies rather than the euro. When invoicing in a foreign currency, **Article 230 of the VAT Directive** requires the **VAT amount itself** to be expressed in the **national currency of the member state where the supply takes place** (using the European Central Bank reference rate or the member state's prescribed exchange rate on the chargeability date).

## Try it interactively

- Calculate any country's standard, reduced, super-reduced or parking rate with our [EU VAT calculator](/vat-calculator).
- Browse pre-computed amounts across all 27 member states under [popular VAT calculations](/top-vat-calculations).
