// Run by tests/Feature/OssReturnTest.php, or on its own: node --test tests/js/oss.test.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { countryFinder, dateOrder, decodeText, decimalLocale, modeFromTitle, parseCsv, readAmount, readDate, readRate, readSales, readTable, summarize, toCsv } from '../../resources/js/oss.js';

const { countries, cases } = JSON.parse(readFileSync(new URL('../fixtures/oss-return.json', import.meta.url)));
const find = countryFinder(countries, 'de');
const read = (text, options = {}) => {
    const table = readTable(text, find);

    return readSales({ ...table, order: 'dmy', locale: 'en', ...options }, find);
};

for (const { name, sales, expected, ...options } of cases) {
    test(`return: ${name}`, () => assert.deepEqual(summarize(sales, { countries, ...options }), expected));
}

test('countries by code, name or accent, and places outside the EU', () => {
    assert.deepEqual(['FR', 'fra', 'Frankreich', 'Monaco', 'Vereinigte Staaten', 'Switzerland', 'IC', 'XI', 'Atlantis', ''].map(find), ['FR', 'FR', 'FR', 'FR', 'outside', 'outside', 'outside', null, null, null]);
});

test('amounts in every notation', () => {
    const cells = { '49.90': 49.9, '1.234,56': 1234.56, '1,234.56': 1234.56, "1'234.50": 1234.5, '1 234,50 €': 1234.5, '€12': 12, 'EUR 12.50': 12.5, '-3.20': -3.2, '−3.20': -3.2, '(3.20)': -3.2, '12,00 zł': 12, '.5': 0.5, '120,00 kr.': 120, 'kr. 120,00': 120, '–120.00': -120, '—120': -120, '120-': -120, '120,-': 120, '1\u00a0250,00 €': 1250 };

    for (const [cell, value] of Object.entries(cells)) {
        assert.equal(readAmount(cell)?.value, value, cell);
    }

    for (const cell of ['', 'n/a', 'Order 12', '2026-10-03', '12 34 AB12', 'VAT 19%', 'TAX 1']) {
        assert.equal(readAmount(cell), null, cell);
    }

    assert.equal(readAmount('12,00 zł').currency, 'PLN');
    assert.equal(readAmount('12.00 SEK').currency, 'SEK');
    assert.equal(readAmount('12.00').currency, null);
    assert.equal(readAmount('$12.00').currency, false);
    assert.equal(readAmount('12,00 kr.').currency, false);
    assert.equal(decimalLocale(['1.234', '120,00 kr.']), 'de');
    assert.equal(decimalLocale(['1.234', '12,50']), 'de');
    assert.equal(decimalLocale(['1.234', '12.5']), 'en');
    assert.equal(decimalLocale(['1.234', '2.345'], 'lt'), 'lt');
});

test('dates in every notation', () => {
    for (const cell of ['2026-10-03', '2026-10-03 23:59:01 +0200', '2026-10-03T10:00:00Z', '20261003', '03.10.2026', '3/10/2026', '03/10/26', '3 Oct 2026', '3-Oct-2026', 'Oct 3, 2026', 'October 3, 2026']) {
        assert.equal(readDate(cell), '2026-10-03', cell);
    }

    assert.equal(readDate('10/03/2026', 'mdy'), '2026-10-03');
    assert.equal(readDate('31.02.2026'), null);
    assert.equal(readDate('1234.50'), null);
    assert.equal(dateOrder(['03/10/2026', '10/31/2026']), 'mdy');
    assert.equal(dateOrder(['03/10/2026', '31/10/2026']), 'dmy');
    assert.equal(dateOrder(['03/10/2026']), null);
    assert.equal(dateOrder(['03.10.2026']), 'dmy');
});

test('rates as a percentage or a fraction', () => {
    assert.deepEqual(['19', '5.5%', '5,5 %', '0.19', '', 'n/a', '120'].map(readRate), [19, 5.5, 5.5, 19, null, false, false]);
});

test('quoted cells, line numbers and separators', () => {
    assert.deepEqual(parseCsv('\ufeffa;b\r\n"x; ""y""\nz";1\r\n\r\nc;2'), [{ line: 1, cells: ['a', 'b'] }, { line: 2, cells: ['x; "y"\nz', '1'] }, { line: 5, cells: ['c', '2'] }]);
    assert.deepEqual(parseCsv('sep=;\na;1,5')[0], { line: 2, cells: ['a', '1,5'] });
    assert.deepEqual(parseCsv('"Big pipe\tFR\t10\n"Small" pipe\tDE\t20\nTap\tPL\t30').map(({ line, cells }) => [line, cells[1]]), [[1, 'FR'], [2, 'DE'], [3, 'PL']]);
    assert.deepEqual(parseCsv('My sales, October\nFR;10\nPL;20')[1].cells, ['FR', '10']);
    assert.deepEqual(parseCsv('FR\t49,90\nDE\t10,00')[1].cells, ['DE', '10,00']);
});

test('a shop export with two countries and several amounts', () => {
    const text = [
        'Order ID,Created at,Billing Country,Shipping Country,Quantity,Subtotal,Tax rate,Total,Currency',
        '1001,2026-10-03 10:00:00 +0200,DE,FR,1,100.00,20%,120.00,EUR',
        '1002,2026-10-04 10:00:00 +0200,DE,PL,2,"1,000.00",23%,"1,230.00",PLN',
    ].join('\n');
    const table = readTable(text, find);

    assert.deepEqual(table.columns, { country: 3, amount: 7, date: 1, rate: 6, currency: 8 });
    assert.deepEqual(read(text), [
        { line: 2, country: 'FR', amount: 120, date: '2026-10-03', rate: 20, currency: 'EUR' },
        { line: 3, country: 'PL', amount: 1230, date: '2026-10-04', rate: 23, currency: 'PLN' },
    ]);
});

test('titles that look like a country or a rate', () => {
    assert.deepEqual(read('ID;Land;Datum;Netto\n1;FR;03.10.2026;100,00\n2;FR;04.10.2026;100,00').map(({ line, country, amount }) => [line, country, amount]), [[2, 'FR', 100], [3, 'FR', 100]]);
    assert.deepEqual(readTable('No,Accepts Marketing,Country,VAT 19%,Total\n1,no,FR,19.00,119.00\n2,no,PL,19.00,119.00', find).columns, { country: 2, amount: 4, date: -1, rate: -1, currency: -1 });
    assert.equal(readTable('Sales, October;;\nCountry;Amount;\nFR;10;', find).titles[1], 'Amount');
});

test('the country the goods go to and the amount of the sale', () => {
    const pick = (titles, cells) => {
        const table = readTable(`${titles}\n${cells}\n${cells}`, find);

        return [table.titles[table.columns.country], table.titles[table.columns.amount]];
    };

    assert.deepEqual(pick('DEPARTURE_COUNTRY,ARRIVAL_COUNTRY,Tax amount,Amount', 'DE,FR,20.00,120.00'), ['ARRIVAL_COUNTRY', 'Amount']);
    assert.deepEqual(pick('Land (Rechnung);Land (Versand);Betrag', 'DE;FR;10,00'), ['Land (Versand)', 'Betrag']);
    assert.deepEqual(pick('País de facturación;País de envío;Importe', 'DE;FR;10,00'), ['País de envío', 'Importe']);
    assert.deepEqual(pick('Kraj faktury;Kraj dostawy;Kwota VAT;Kwota', 'DE;FR;2,00;10,00'), ['Kraj dostawy', 'Kwota']);
    assert.deepEqual(pick('Ship from country,Ship to country,Discount amount,Amount', 'DE,FR,1.00,10.00'), ['Ship to country', 'Amount']);
});

test('a currency that could be several, and codes that are no currency', () => {
    assert.deepEqual(read('FR;$120.00\nSE;120,00 kr\nPL;10,00 zł').map((sale) => sale.currency), [false, false, 'PLN']);
    assert.deepEqual(read('SE;120,00 kr', { currency: 'SEK' })[0].currency, 'SEK');
    assert.equal(readTable('Carrier,Country,Amount\nDHL,FR,10.00\nUPS,PL,10.00', find).columns.currency, -1);
});

test('files in older encodings', () => {
    assert.equal(decodeText(Uint8Array.from([0xd6, 0x73, 0x74, 0x3b, 0x80]).buffer, 'de'), 'Öst;€');
    assert.equal(decodeText(Uint8Array.from([0xb3]).buffer, 'pl'), 'ł');
    assert.equal(decodeText(Uint8Array.from([0xff, 0xfe, 0x46, 0x00, 0x52, 0x00]).buffer), 'FR');
    assert.equal(decodeText(new TextEncoder().encode('Österreich').buffer), 'Österreich');
});

test('a German list without titles', () => {
    assert.deepEqual(read('Frankreich;03.10.2026;1.249,90\nPolen;04.10.2026;10,00'), [
        { line: 1, country: 'FR', amount: 1249.9, date: '2026-10-03', rate: null, currency: 'EUR' },
        { line: 2, country: 'PL', amount: 10, date: '2026-10-04', rate: null, currency: 'EUR' },
    ]);
});

test('titles that say whether VAT is included', () => {
    assert.deepEqual(['Total', 'Subtotal', 'Betrag (netto)', 'Price incl. VAT', 'Amount'].map(modeFromTitle), ['include', 'exclude', 'exclude', 'include', null]);

    for (const title of ['Total ex VAT', 'Total exkl. moms', 'Gesamt ohne MwSt.', 'Total HT', 'Suma be PVM', 'Total (excl. btw)', 'Importe sin IVA', 'Kwota bez VAT']) {
        assert.equal(modeFromTitle(title), 'exclude', title);
    }

    for (const title of ['Total TTC', 'Gesamt inkl. MwSt.', 'Kwota brutto', 'Total ohne Versand']) {
        assert.equal(modeFromTitle(title), 'include', title);
    }
});

test('the least a list can hold', () => {
    assert.deepEqual(readTable('FR\t10', find).columns, { country: 0, amount: 1, date: -1, rate: -1, currency: -1 });
    assert.deepEqual(readTable('hello world', find).columns, { country: -1, amount: -1, date: -1, rate: -1, currency: -1 });
    assert.deepEqual(readTable('', find).rows, []);
});

test('the file for a spreadsheet', () => {
    const result = { rows: [{ country: 'FR', type: 'reduced', rate: 5.5, sales: 1, net: 1000, vat: 55 }], net: 1000, vat: 55 };
    const labels = { countries, types: { reduced: 'Reduced' }, titles: ['Code', 'Country', 'Type', 'Rate', 'Net', 'VAT'], total: 'Total' };

    assert.equal(toCsv(result, { ...labels, locale: 'en' }), '\ufeffCode,Country,Type,Rate,Net,VAT\r\nFR,France,Reduced,5.5,1000.00,55.00\r\n,Total,,,1000.00,55.00\r\n');
    assert.equal(toCsv(result, { ...labels, locale: 'de' }).split('\r\n')[1], 'FR;France;Reduced;5,5;1000,00;55,00');
});
