---
title: "How to verify an EU VAT number in VIES and keep audit-ready proof"
slug: "how-to-verify-eu-vat-numbers-vies"
description: "Why VIES checks are legally required before zero-rating intra-EU B2B supplies, how prefixes and formats differ (including Greece EL), and what proof to retain."
published_at: "2026-12-04"
updated_at: "2026-12-04"
author: "EU VAT Info (UAB BusinessPress)"
category: "VIES validation"
tags:
  - "VIES"
  - "VAT number"
  - "B2B compliance"
  - "Audit proof"
sources:
  - title: "European Commission: VIES VAT number validation"
    url: "https://ec.europa.eu/taxation_customs/vies/"
  - title: "European Commission: VIES FAQ and legal basis"
    url: "https://ec.europa.eu/taxation_customs/vies/#/faq"
  - title: "Council Regulation (EU) No 904/2010 on administrative cooperation"
    url: "https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32010R0904"
---

Since the EU's **2020 VAT Quick Fixes** took effect (amending Article 138 of the VAT Directive), possessing a **valid customer VAT identification number in another member state** is a substantive condition—not merely a formal paperwork detail—for zero-rating an intra-EU B2B supply of goods and for applying cross-border B2B reverse charge on services.

## What VIES actually checks

**VIES (VAT Information Exchange System)** is not a centralized European database; it is an electronic gateway operated by the European Commission that forwards each lookup in real time to the relevant **national tax authority's VAT register**.

A VIES check answers three questions:
1. **Is this VAT number currently active for intra-EU cross-border transactions?**
2. **What is the registered company name and address** (returned by most member states, though Germany and Spain historically restrict or return trader details only on requester-authenticated lookups)?
3. **What is the timestamp and consultation reference** proving when the check was performed?

## Domestic tax number vs. VIES VAT number

A frequent cause of failed checks is confusing a company's **domestic tax ID** with its **EU VAT registration number**:

- In countries such as **Spain, Italy, Germany or Poland**, businesses can hold a domestic tax identification number without being registered for intra-Community (VIES) transactions.
- Until the business activates intra-EU VAT status with its national tax office, VIES returns **Invalid**, and the supplier cannot safely treat the transaction as zero-rated intra-EU B2B.

## Watch out for country prefixes and formats

Every EU VAT number starts with a two-letter country prefix, but there is one famous exception and several format quirks:

- **Greece uses `EL`** (not `GR`) as its VAT number prefix in VIES, even though Greece's ISO 3166-1 code is `GR`.
- **France (`FR`)** uses 11 characters after `FR` where the first two characters can be digits or letters (excluding `O` and `I`).
- **Netherlands (`NL`)** VAT numbers end in `B01`, `B02`, etc. (12 characters total after `NL`).
- **Spain (`ES`)** uses 9 characters where the first and/or last character may be a letter depending on the legal entity type.
- **Northern Ireland (`XI`)** uses the `XI` prefix for trade in goods under the Windsor Framework, even though the UK left the EU.

You can check the exact mask for any member state in our [EU VAT number validator](/vat-number-validator).

## What to do when a member state's VIES service is down

Because VIES queries each member state's national database live, individual countries occasionally go offline during scheduled maintenance windows or peak load. When VIES returns a **`MS_UNAVAILABLE`** or timeout error:

1. **Do not assume the VAT number is valid or invalid.** Log the failed attempt timestamp.
2. **Re-try the check before shipping or closing the VAT period.** Our validator and API report whether a response came live from VIES or from recent short-term cache.
3. **Wait for a live confirmation** before finalizing a zero-rated invoice for a new customer, or collect domestic VAT provisionally and issue a credit note once VIES confirms validity.

## What proof tax auditors expect

During a VAT audit, tax inspectors verify that the customer's VAT number was **active at the time of supply**—even if the customer later deregistered or went insolvent. Keep:

- The **exact VAT number** checked
- The **UTC date and time** of the validation
- The **consultation/request identifier** returned by VIES (when queried with your own requester VAT number) or a dated validation record stored in your invoicing/ERP system
- Matching commercial evidence (company name, billing address and, for goods, transport documentation showing cross-border dispatch)

## Automate checks with our free API or MCP server

If you verify customer VAT numbers at checkout or inside your ERP, you can use our free [VAT validation REST API](/vat-validation-api) (single or batch lookups up to 10 VAT numbers) or connect an AI workflow via our [MCP server](/mcp-server).
