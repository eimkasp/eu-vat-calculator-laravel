<?php

$placeSource = 'https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/place-taxation_en';
$liabilitySource = 'https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/persons-liable-vat_en';
$ossSource = 'https://taxation-customs.ec.europa.eu/taxation/vat/vat-special-schemes/vat-special-schemes-oss_en';

return [
    'b2b-services' => [
        'title' => 'EU B2B services VAT guide',
        'summary' => 'The general EU rule for services supplied to a business customer is taxation where that customer is established.',
        'rule' => 'Article 44 of the VAT Directive generally places B2B services where the customer is established. When the supplier is not established there, Article 196 commonly makes the business customer liable through the reverse charge.',
        'exceptions' => 'Immovable property, events, transport, restaurant services and other specifically listed services can follow different place-of-supply rules.',
        'who_pays' => 'Under the general B2B rule, when supplier and business customer are established in different EU member states and no physical-location exception applies, the supplier charges 0% VAT and shifts the obligation to account for VAT to the buyer. The buyer then declares both output VAT and (if eligible) input VAT at its own domestic rate in its local VAT return.',
        'invoice_requirements' => [
            'Both the supplier\'s EU VAT identification number and the customer\'s valid EU VAT identification number (checked in VIES before invoicing)',
            'Explicit wording stating "Reverse charge" (for example, "VAT reverse-charged pursuant to Article 196 of Directive 2006/112/EC")',
            'Net invoice amount without domestic VAT charged by the supplier',
            'Clear description of the service, supply date and invoice issue date',
            'Reporting of the transaction on the supplier\'s periodic EC Sales List (recapitulative statement) where required',
        ],
        'worked_example' => [
            'title' => 'Consulting service from Germany to a business in France',
            'scenario' => 'A German IT consultancy (established in Berlin) invoices a French SaaS company (VAT-registered in Paris) EUR 4,000 for software architecture consulting.',
            'calculation' => 'Supplier charges 0% German VAT (invoice total: EUR 4,000.00). The French business self-accounts for 20% French VAT (EUR 800.00) on its French VAT return and deducts EUR 800.00 if it has full deduction rights.',
            'outcome' => 'German supplier keeps VIES verification proof and reports EUR 4,000 on its EC Sales List; net cash flow impact for a fully taxable buyer is neutral.',
        ],
        'checklist' => [
            'Confirm the customer is acting as a taxable business (not a private individual or purely non-taxable body without a VAT ID)',
            'Validate the customer\'s EU VAT number in the VIES validator and save the consultation number or timestamp',
            'Verify the service does not fall under an exception such as immovable property (Article 47) or physical event admission (Article 53)',
            'Include the mandatory "Reverse charge" notation on the invoice and log the supply for EC Sales List filing',
        ],
        'faqs' => [
            [
                'q' => 'What if an EU business customer does not provide a valid VIES VAT number?',
                'a' => 'Without verifiable proof of taxable business status—typically a valid EU VAT ID in VIES—the supplier may need to treat the customer as a non-taxable person (B2C) and charge VAT accordingly.',
            ],
            [
                'q' => 'Do I still need to file an EC Sales List for cross-border EU B2B services?',
                'a' => 'Yes. When B2B services subject to the Article 44 general rule and Article 196 reverse charge are supplied to a VAT-registered customer in another EU member state, suppliers must normally report the customer VAT ID and value on their recapitulative statement (EC Sales List).',
            ],
            [
                'q' => 'Does reverse charge apply when both companies are in the same EU member state?',
                'a' => 'No, not under Article 196. Domestic B2B services between two businesses in the same country normally carry domestic VAT unless a specific national domestic reverse-charge rule applies (such as construction or scrap).',
            ],
        ],
        'legal_refs' => ['Article 44', 'Article 196'],
        'sources' => [$placeSource, $liabilitySource],
    ],
    'b2c-services' => [
        'title' => 'EU B2C services VAT guide',
        'summary' => 'The general EU rule for services supplied to a private consumer is taxation where the supplier is established.',
        'rule' => 'Article 45 generally places B2C services where the supplier has established its business.',
        'exceptions' => 'Digital services, immovable property, events, transport and several other service categories have destination or performance-place rules.',
        'who_pays' => 'Under the general Article 45 B2C rule, the supplier charges its own home member state\'s VAT rate and remits that VAT to its domestic tax authority, regardless of where the private consumer lives in the EU. However, you must check the special B2C exceptions first—especially for electronically supplied services, telecoms, broadcasting, property work, and live events.',
        'invoice_requirements' => [
            'Supplier\'s full business details and domestic VAT identification number',
            'Net price, applicable domestic VAT rate, VAT amount and total gross price payable by the consumer',
            'Clear description of the non-digital service performed (for example, bespoke in-person consulting or local repairs)',
            'Where a formal VAT invoice is required by national B2C rules, sequential numbering and issue date',
        ],
        'worked_example' => [
            'title' => 'In-person coaching supplied from Austria to a private individual',
            'scenario' => 'An Austrian studio provides bespoke in-person career coaching in Vienna for EUR 500 net to a private consumer resident in Slovakia.',
            'calculation' => 'Because the service falls under the general B2C rule (Article 45) rather than automated digital services, Austrian standard VAT (20%) applies: EUR 500.00 net + EUR 100.00 VAT = EUR 600.00 gross.',
            'outcome' => 'The Austrian supplier collects EUR 100.00 and declares it on its regular Austrian VAT return; no Slovak VAT registration or OSS filing is triggered.',
        ],
        'checklist' => [
            'Confirm the customer is a private consumer (or non-taxable entity without a valid business VAT ID)',
            'Check whether the service is an automated digital/electronic service (Article 58) rather than human-delivered work',
            'Verify the service does not involve immovable property, passenger transport, catering or physical event admission',
            'Apply your own establishment\'s domestic standard or reduced VAT rate and report it on your domestic VAT return',
        ],
        'faqs' => [
            [
                'q' => 'What is the difference between general B2C services and B2C digital services?',
                'a' => 'Live, human-led services delivered over email or video call (such as bespoke legal advice or personal tutoring) usually fall under the general Article 45 origin rule, whereas automated software, SaaS or pre-recorded downloads fall under Article 58 destination taxation.',
            ],
            [
                'q' => 'Do I always have to issue a full VAT invoice to private EU consumers?',
                'a' => 'Under the EU VAT Directive, member states are not required to mandate full VAT invoices for domestic B2C supplies (except distance sales when not using OSS and certain specific supplies), though national rules vary and issuing a clear receipt showing the VAT breakdown is good practice.',
            ],
            [
                'q' => 'Can a B2C service qualify for a reduced VAT rate?',
                'a' => 'Yes, if the specific service category (for example, hairdressing, bicycle repairs or cultural services in certain member states) is eligible for a reduced rate in the country where VAT is due.',
            ],
        ],
        'legal_refs' => ['Article 45'],
        'sources' => [$placeSource],
    ],
    'b2c-digital-services' => [
        'title' => 'EU B2C digital services VAT guide',
        'summary' => 'Telecommunications, broadcasting and electronically supplied B2C services are generally taxed where the customer resides.',
        'rule' => 'Article 58 applies destination taxation to these services. Article 59c provides a EUR 10,000 cross-border threshold for qualifying EU-established suppliers, unless they opt into destination taxation.',
        'exceptions' => 'The threshold and OSS eligibility depend on establishment, customer location evidence, transaction type and prior elections.',
        'who_pays' => 'For EU-established suppliers whose total cross-border EU B2C digital services and distance sales of goods stay at or below EUR 10,000 in both the current and previous calendar year, domestic VAT can apply unless they opt into OSS. Once the EUR 10,000 threshold is exceeded—or from the very first euro for non-EU suppliers—VAT is charged at the customer\'s EU member state rate and remitted through the Union or Non-Union One Stop Shop (OSS).',
        'invoice_requirements' => [
            'Customer\'s member state VAT rate clearly applied to the checkout total (or domestic rate if validly under the EUR 10,000 micro-business threshold)',
            'Two non-contradictory pieces of customer location evidence stored for 10 years (such as billing address, IP geolocation or bank BIN country)',
            'Clear checkout display of net price, destination VAT rate, VAT amount and total gross price',
            'Retention of transaction logs grouped by member state of consumption for quarterly OSS returns',
        ],
        'worked_example' => [
            'title' => 'SaaS subscription sold from Estonia to a consumer in Sweden',
            'scenario' => 'An Estonian software company (exceeding the EUR 10,000 EU cross-border threshold) sells a consumer productivity app subscription for EUR 10.00 net per month to a private user in Sweden.',
            'calculation' => 'Swedish standard VAT (25%) applies rather than Estonian VAT: EUR 10.00 net + EUR 2.50 VAT = EUR 12.50 gross.',
            'outcome' => 'The Estonian company collects EUR 2.50 and reports it in its quarterly Estonian OSS return; the Estonian tax authority forwards the Swedish VAT to Skatteverket.',
        ],
        'checklist' => [
            'Track cumulative annual cross-border EU B2C digital services plus EU B2C distance sales of goods against the EUR 10,000 threshold',
            'Collect and store two consistent location indicators (for example, billing country and IP address) for 10 years',
            'Configure checkout pricing to apply each EU member state\'s standard (or eligible reduced, e.g. e-book) VAT rate',
            'Register for Union OSS (or Non-Union OSS if outside the EU) before crossing the threshold or making taxable B2C digital supplies',
        ],
        'faqs' => [
            [
                'q' => 'Does the EUR 10,000 threshold apply per country or across the whole EU?',
                'a' => 'It is a single combined EU-wide threshold covering all cross-border B2C TBE (telecoms, broadcasting, electronic) services and intra-EU B2C distance sales of goods across all 27 member states—not EUR 10,000 per country.',
            ],
            [
                'q' => 'Do non-EU SaaS and app businesses get the EUR 10,000 threshold?',
                'a' => 'No. Article 59c applies only to suppliers established in a single EU member state. Businesses established outside the EU must charge destination VAT from their first B2C digital sale into the EU (typically using the Non-Union OSS scheme).',
            ],
            [
                'q' => 'Are e-books or digital newspapers eligible for reduced VAT rates?',
                'a' => 'Yes, many EU member states apply reduced or super-reduced VAT rates to electronically supplied publications (e-books and digital newspapers), though software, SaaS and streaming generally take the standard rate.',
            ],
        ],
        'legal_refs' => ['Article 58', 'Article 59c'],
        'sources' => [$placeSource, $ossSource],
    ],
    'b2c-distance-sales' => [
        'title' => 'EU B2C distance sales VAT guide',
        'summary' => 'Intra-EU distance sales of goods are generally taxed where transport to the consumer ends.',
        'rule' => 'Article 33 applies destination taxation. Article 59c provides a EUR 10,000 combined threshold for qualifying EU-established suppliers, while OSS can simplify reporting.',
        'exceptions' => 'Imports, excise goods, installation supplies, marketplaces and non-EU establishments can require different treatment.',
        'who_pays' => 'When an EU e-commerce merchant ships physical goods from one member state to private consumers in another, VAT is generally due in the destination member state once combined EU cross-border B2C sales exceed EUR 10,000 per year. Rather than registering for VAT in every destination country, sellers can register once for Union OSS in their home member state and report all destination VAT on a single quarterly return.',
        'invoice_requirements' => [
            'Destination member state\'s standard or applicable reduced VAT rate calculated on goods plus shipping charges',
            'Shipping destination address retained as proof of where transport ended',
            'If using Union OSS, invoices (where issued) follow the supplier\'s home member state invoicing rules while still displaying destination VAT',
            'If not using Union OSS, local VAT registration and invoicing rules of each destination country apply',
        ],
        'worked_example' => [
            'title' => 'Physical goods shipped from the Netherlands to a consumer in Germany',
            'scenario' => 'A Dutch online shop (annual cross-border B2C sales over EUR 10,000) sells standard-rated homeware for EUR 100.00 net plus EUR 10.00 shipping to a consumer in Munich, Germany.',
            'calculation' => 'German standard VAT (19%) applies to the EUR 110.00 total: EUR 110.00 × 1.19 = EUR 130.90 gross (EUR 20.90 German VAT).',
            'outcome' => 'The Dutch merchant declares EUR 20.90 under Germany on its quarterly Dutch Union OSS return and avoids registering directly with the German tax office (provided no inventory is warehoused in Germany).',
        ],
        'checklist' => [
            'Verify whether goods are already in free circulation in the EU (Union OSS) or imported in consignments up to EUR 150 from outside the EU (IOSS)',
            'Check if you hold stock or fulfilment inventory in other EU countries (holding local stock triggers local VAT registration outside OSS)',
            'Map your product catalogue to each destination country\'s standard and reduced rates (for example, books or children\'s goods)',
            'Keep shipping and carrier tracking records for 10 years to substantiate the destination country declared in OSS',
        ],
        'faqs' => [
            [
                'q' => 'Can I use Union OSS if I store goods in another EU country\'s warehouse (such as FBA)?',
                'a' => 'Cross-border B2C sales dispatched from a foreign EU warehouse can be reported in Union OSS, but moving and holding your own stock in another EU country still requires local VAT registration there for intra-EU stock transfers and domestic sales within that country.',
            ],
            [
                'q' => 'What about goods shipped directly from outside the EU to an EU consumer?',
                'a' => 'Distance sales of imported goods in consignments with an intrinsic value not exceeding EUR 150 can use the Import One Stop Shop (IOSS) to charge destination VAT at checkout.',
            ],
            [
                'q' => 'Does shipping inherit the product\'s VAT rate?',
                'a' => 'In most EU member states, ancillary shipping fees follow the VAT rate of the principal goods supplied, or are apportioned if a parcel mixes standard- and reduced-rated goods.',
            ],
        ],
        'legal_refs' => ['Article 33', 'Article 59c'],
        'sources' => [$placeSource, $ossSource],
    ],
    'property-services' => [
        'title' => 'EU immovable property services VAT guide',
        'summary' => 'Services sufficiently connected with immovable property are generally taxed where the property is located.',
        'rule' => 'Article 47 applies to both B2B and B2C services connected with immovable property.',
        'exceptions' => 'A factual connection with identified property is required; remote advice and general services may remain under the ordinary B2B or B2C rules.',
        'who_pays' => 'Article 47 overrides both the general B2B and general B2C rules: VAT is due in the EU member state where the land or building sits. If the supplier is not established in that country, some member states apply a local B2B reverse charge (Article 194) so the local business customer accounts for VAT, while other countries—or any B2C property work—require the foreign supplier to register for VAT in the country where the property is located.',
        'invoice_requirements' => [
            'Clear identification and physical address of the specific immovable property',
            'VAT rate of the member state where the property is located (unless a mandatory local reverse charge shifts liability to a local VAT-registered customer)',
            'If local reverse charge applies under Article 194 / national law, the customer\'s local VAT ID and the reverse-charge reference',
            'If the supplier is locally VAT-registered where the property is located, the supplier\'s local VAT ID in that member state',
        ],
        'worked_example' => [
            'title' => 'On-site architectural supervision in Spain by a Belgian firm',
            'scenario' => 'A Belgian architecture firm charges EUR 10,000 for site supervision and building-specific plans for a residential renovation located in Valencia, Spain, for a private homeowner.',
            'calculation' => 'Because the service relates directly to an identified property in Spain and the customer is a private consumer, Spanish VAT (21%) applies: EUR 10,000.00 net + EUR 2,100.00 Spanish VAT = EUR 12,100.00 gross.',
            'outcome' => 'The Belgian firm must register for Spanish VAT (or use OSS where applicable if eligible under national rules for non-established B2C property services) and remit EUR 2,100.00 in Spain rather than charging Belgian VAT.',
        ],
        'checklist' => [
            'Assess whether the service has a direct, specific link to an identified piece of land or building (construction, surveying, property management, hotel accommodation)',
            'Distinguish general business or legal advice not tied to a specific property, which stays under general Article 44/45 rules',
            'Check the property country\'s rules on whether non-established suppliers can use a local Article 194 reverse charge for B2B clients',
            'Confirm whether reduced rates apply (several EU countries apply reduced VAT to qualifying residential renovations)',
        ],
        'faqs' => [
            [
                'q' => 'Does remote architectural drafting count as an immovable property service?',
                'a' => 'Yes, if the plans and drawings relate to a specific, identified building or plot of land. General template designs or feasibility studies unrelated to a specific site do not fall under Article 47.',
            ],
            [
                'q' => 'Does B2B reverse charge automatically apply to foreign property services?',
                'a' => 'Not automatically across all 27 countries. Article 194 allows member states to apply a reverse charge when a non-established supplier provides local services to a locally established/registered business, but national conditions differ.',
            ],
            [
                'q' => 'Can Union OSS be used for B2C immovable property services?',
                'a' => 'Yes. Since July 2021, Union OSS covers all cross-border B2C services where VAT is due in a member state where the supplier is not established, including B2C property-related services.',
            ],
        ],
        'legal_refs' => ['Article 47'],
        'sources' => [$placeSource],
    ],
    'event-admission' => [
        'title' => 'EU event admission VAT guide',
        'summary' => 'Admission to physical cultural, educational, sporting and similar events is generally taxed where the event takes place.',
        'rule' => 'Article 53 covers B2B admission and Article 54 covers relevant B2C activities. Virtual attendance can instead follow customer-location rules.',
        'exceptions' => 'Event organization services, sponsorship, virtual access and bundled services need separate classification.',
        'who_pays' => 'For tickets granting physical entry to conferences, trade fairs, concerts, exhibitions or sporting events in an EU member state, VAT is due in the country hosting the venue—even for B2B attendees from abroad. Organizers therefore normally charge local VAT of the host country (and foreign business attendees reclaim it via the EU VAT Refund Directive if eligible). By contrast, live-streamed or virtual event tickets generally follow customer-location rules.',
        'invoice_requirements' => [
            'VAT rate of the member state where the physical event takes place (standard rate or local reduced rate for qualifying cultural/sporting admission)',
            'Event name, dates and physical venue country clearly stated on the ticket or VAT invoice',
            'Organizer\'s VAT registration number in the host member state (or OSS registration for B2C virtual admission where applicable)',
            'Separate line items if admission is bundled with non-admission services such as sponsorship or catering',
        ],
        'worked_example' => [
            'title' => 'Conference ticket sold to a French company for a summit in Ireland',
            'scenario' => 'A Dublin conference organizer sells an in-person pass for EUR 400.00 net to an employee of a French software company.',
            'calculation' => 'Because physical admission to an event in Dublin is taxed where the event takes place (Article 53), Irish standard VAT (23%) applies—even though the buyer is a French VAT-registered business: EUR 400.00 + EUR 92.00 = EUR 492.00.',
            'outcome' => 'The organizer remits EUR 92.00 Irish VAT; the French company cannot apply B2B reverse charge on the ticket, but can apply for a cross-border EU VAT refund (8th Directive) via France\'s tax portal if the expense is deductible.',
        ],
        'checklist' => [
            'Separate physical venue admission (taxed where the event occurs) from virtual/live-streamed access (taxed where the customer belongs)',
            'Register for VAT in the host member state before selling physical admission tickets if you are not established there',
            'Check whether the host country applies a reduced VAT rate to cultural, artistic or sporting admissions (conferences typically take the standard rate)',
            'Treat B2B sponsorship, exhibition booth packages and event management services separately under Article 44 general B2B rules where appropriate',
        ],
        'faqs' => [
            [
                'q' => 'Can I zero-rate a physical conference ticket if the buyer gives me a foreign EU VAT number?',
                'a' => 'No. Physical admission to an event is an exception under Article 53, so the place of supply is always the venue country. Foreign EU businesses must pay local VAT on the ticket and recover it through the EU cross-border VAT refund procedure.',
            ],
            [
                'q' => 'How are virtual or live-streamed events taxed in the EU?',
                'a' => 'Under updated EU place-of-supply rules taking effect from 2025, admission to virtual/streamed cultural, artistic, sporting, scientific, educational and entertainment events is taxed where the customer is established or resides (B2B reverse charge or B2C destination VAT via OSS).',
            ],
            [
                'q' => 'Are trade fair exhibitor booth fees treated the same as visitor admission tickets?',
                'a' => 'Generally no. Granting admission tickets falls under Article 53, whereas providing an exhibition stand together with ancillary services to a business exhibitor often falls under general B2B rules (Article 44) unless tied closely to immovable property.',
            ],
        ],
        'legal_refs' => ['Article 53', 'Article 54'],
        'sources' => [$placeSource],
    ],
];
