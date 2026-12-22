<?php

/*
 * The mention an invoice needs when the customer pays the VAT, in the official languages of each member state.
 * National law decides the words, so they come from each country's invoice rules, read on 22 December 2026.
 * They can differ from the Directive's language versions: Croatia (VAT Act, Article 79(7)), Slovenia (ZDDV-1,
 * Article 82) and Portugal (CIVA, Article 36(13)) do.
 * The words for Belgium, Cyprus, France, Luxembourg and the Netherlands, and the Maltese ones, come from the language
 * versions of Article 226(11a) of the VAT Directive, because the national text could not be opened.
 */
return [
    'AT' => ['de' => 'Steuerschuldnerschaft des Leistungsempfängers'],
    'BE' => ['nl' => 'Btw verlegd', 'fr' => 'Autoliquidation', 'de' => 'Steuerschuldnerschaft des Leistungsempfängers'],
    'BG' => ['bg' => 'обратно начисляване'],
    'CY' => ['el' => 'Αντίστροφη επιβάρυνση'],
    'CZ' => ['cs' => 'daň odvede zákazník'],
    'DE' => ['de' => 'Steuerschuldnerschaft des Leistungsempfängers'],
    'DK' => ['da' => 'omvendt betalingspligt'],
    'EE' => ['et' => 'pöördmaksustamine'],
    'ES' => ['es' => 'inversión del sujeto pasivo'],
    'FI' => ['fi' => 'käännetty verovelvollisuus', 'sv' => 'omvänd betalningsskyldighet'],
    'FR' => ['fr' => 'Autoliquidation'],
    'GR' => ['el' => 'Αντίστροφη επιβάρυνση'],
    'HR' => ['hr' => 'prijenos porezne obveze'],
    'HU' => ['hu' => 'fordított adózás'],
    'IE' => ['en' => 'Reverse charge'],
    'IT' => ['it' => 'inversione contabile'],
    'LT' => ['lt' => 'Atvirkštinis apmokestinimas'],
    'LU' => ['fr' => 'Autoliquidation', 'de' => 'Steuerschuldnerschaft des Leistungsempfängers'],
    'LV' => ['lv' => 'nodokļa apgrieztā maksāšana'],
    'MT' => ['mt' => 'Inverżjoni tal-ħlas', 'en' => 'Reverse charge'],
    'NL' => ['nl' => 'Btw verlegd'],
    'PL' => ['pl' => 'odwrotne obciążenie'],
    'PT' => ['pt' => 'IVA - autoliquidação'],
    'RO' => ['ro' => 'taxare inversă'],
    'SE' => ['sv' => 'omvänd betalningsskyldighet'],
    'SI' => ['sl' => 'Obrnjena davčna obveznost'],
    'SK' => ['sk' => 'prenesenie daňovej povinnosti'],
];
