---
title: "EU VAT for SaaS, software and digital services: B2B vs B2C compliance"
slug: "eu-vat-for-saas-and-digital-services"
description: "How EU VAT applies to SaaS subscriptions, mobile apps, downloads and online courses: distinguishing automated electronic services from human-delivered services."
published_at: "2026-11-28"
updated_at: "2026-11-28"
author: "EU VAT Info (UAB BusinessPress)"
category: "Digital economy"
tags:
  - "SaaS"
  - "Digital services"
  - "OSS"
  - "VIES"
sources:
  - title: "European Commission: VAT rules for telecommunications, broadcasting and electronic services"
    url: "https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/place-taxation_en"
  - title: "European Commission: VAT One Stop Shop (OSS)"
    url: "https://taxation-customs.ec.europa.eu/taxation/vat/vat-special-schemes/vat-special-schemes-oss_en"
  - title: "Council Implementing Regulation (EU) No 282/2011"
    url: "https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32011R0282"
---

Software-as-a-Service (SaaS), mobile apps, APIs, cloud hosting and downloadable content follow strict destination-based VAT rules in the European Union. Because SaaS companies sell simultaneously to both companies (B2B) and individuals (B2C) across 27 jurisdictions, checkout logic must separate those two customer types cleanly.

## 1. What counts as an "electronically supplied service"?

Under **Article 7 of Implementing Regulation (EU) No 282/2011**, a service is an electronically supplied service (ESS / TBE service) when it is:

- Delivered over the internet or an electronic network
- **Essentially automated**, involving **minimal human intervention**
- Impossible to ensure in the absence of information technology

**Included (ESS rules apply):** Cloud SaaS subscriptions, downloadable software licences, web hosting, API usage credits, stock images/fonts, automated e-learning platforms without live tutoring, and digital streaming.

**Excluded (general B2B/B2C rules apply):** Live online tutoring or consulting over video call, custom software engineering bespoke-built by developers, and services merely ordered or communicated via email.

## 2. SaaS sold to EU businesses (B2B)

When your customer is a VAT-registered business in **another EU member state**:

1. Collect the customer's **EU VAT number** at checkout or billing setup.
2. Validate it via the [VIES VAT number validator](/vat-number-validator) (or automatically via our [validation API](/vat-validation-api)).
3. If valid (and your business is not established in the customer's country), apply **0% VAT** and mark the invoice **"Reverse charge"** under Article 196.
4. Report the sale on your periodic **EC Sales List**.

If your SaaS company and the B2B customer are in the **same** EU member state, charge your domestic VAT rate as normal.

## 3. SaaS sold to EU private consumers (B2C)

When the customer does **not** have a valid EU VAT number (private individuals, freelancers below registration thresholds without a VIES number, or non-taxable bodies):

- **If you are established outside the EU:** You must charge the **customer's EU member state VAT rate** from the very first sale, typically registering once under **Non-Union OSS** in a member state of your choice.
- **If you are established in one EU member state:**
  - Below **EUR 10,000/year** in combined cross-border EU B2C digital services and distance sales, you may charge your home country's VAT rate (unless you opt into OSS).
  - Above **EUR 10,000/year**, you must charge the **customer's country VAT rate** and report all 26 other countries in a single quarterly **Union OSS** return.

## 4. Two pieces of customer location evidence

Implementing Regulation 282/2011 requires SaaS vendors charging destination B2C VAT to collect **two non-contradictory pieces of evidence** proving the customer's member state (and retain them for **10 years**):

- Billing address of the customer
- IP address / geolocation of the device used
- Country code of the bank BIN / payment card issuer
- Country code of the customer's fixed landline or SIM card (MCC)

If the billing country and card country disagree, collect a third indicator to resolve the conflict before finalizing the VAT rate. (Under Article 24b(d) / simplified presumption for micro-vendors under EUR 100,000 in cross-border B2C TBE sales, one piece of third-party evidence such as payment service provider location can suffice.)

## 5. Marketplace / Merchant of Record exception

If you sell mobile apps or SaaS exclusively through an app store or **Merchant of Record** (such as the Apple App Store, Google Play or a digital reseller acting in its own name under Article 9a of Regulation 282/2011), the platform—not the developer—is generally deemed the supplier to the end consumer for B2C VAT collection and OSS reporting. Always check your platform contract and payouts to see whether you are making a B2B supply to the platform or selling directly as principal.

## Related tools and guides

- [EU B2C digital services VAT guide](/vat-guides/b2c-digital-services)
- [EU B2B services VAT guide](/vat-guides/b2b-services)
- [VAT validation API for SaaS checkouts](/vat-validation-api)
