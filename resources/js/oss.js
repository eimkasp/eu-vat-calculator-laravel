import { MAX_AMOUNT, calculateVat, normalizeSearch, parseAmount, round2 } from './vat.js';

/** Why a sale is not in the return, in the order they are checked. The same list is in App\Support\Vat\OssReturn. */
const REASONS = ['country', 'outside', 'home', 'date', 'quarter', 'amount', 'rate', 'unclear', 'currency', 'refunds'];

export const MAX_ROWS = 50000;

/** The Windows code page a language's spreadsheets save a plain CSV file in; western European ones use 1252. */
const CODE_PAGES = { bg: 1251, cs: 1250, el: 1253, et: 1257, hr: 1250, hu: 1250, lt: 1257, lv: 1257, pl: 1250, ro: 1250, sk: 1250, sl: 1250 };

/** A file's text: UTF-8, or UTF-16 with its mark, or the code page an older export in that language uses. */
export function decodeText(buffer, locale = 'en') {
    const bytes = new Uint8Array(buffer);

    if (bytes[0] === 0xff && bytes[1] === 0xfe) {
        return new TextDecoder('utf-16le').decode(bytes);
    }

    try {
        return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    } catch {
        return new TextDecoder(`windows-${CODE_PAGES[locale] ?? 1252}`).decode(bytes);
    }
}

/**
 * Splits CSV or pasted spreadsheet cells into records, each with the line it starts on. Quoted cells may hold
 * separators, doubled quotes and line breaks.
 */
export function parseCsv(text) {
    let source = String(text ?? '').replace(/^\ufeff/, '');
    const hint = source.match(/^sep=(.)\r?\n/i);
    let line = 1;

    if (hint) {
        source = source.slice(hint[0].length);
        line = 2;
    }

    const delimiter = hint?.[1] ?? guessDelimiter(source);
    const records = [];
    let cells = [];
    let cell = '';
    let start = line;
    let closed = true;

    const endRecord = () => {
        cells.push(cell.trim());

        if (cells.some((value) => value !== '')) {
            records.push({ line: start, cells });
        }

        cells = [];
        cell = '';
    };

    for (let i = 0; i < source.length; i++) {
        const char = source[i];

        if (char === '"' && cell.trim() === '' && closed) {
            const end = closingQuote(source, i + 1, delimiter);

            // Without a closing quote it is part of the text, such as an inch mark, and must not swallow the next lines.
            closed = end !== -1;

            if (closed) {
                cell = source.slice(i + 1, end).replaceAll('""', '"').replace(/\r\n?/g, '\n');
                line += cell.split('\n').length - 1;
                i = end;

                continue;
            }
        }

        if (char === delimiter) {
            cells.push(cell.trim());
            cell = '';
        } else if (char === '\n' || (char === '\r' && source[i + 1] !== '\n')) {
            line++;
            endRecord();
            start = line;
        } else if (char !== '\r') {
            cell += char;
        }
    }

    endRecord();

    return records;
}

/** Where a quoted cell ends: at a quote that a separator, a line break or the end follows. */
function closingQuote(source, from, delimiter) {
    for (let i = source.indexOf('"', from); i !== -1; i = source.indexOf('"', i + 1)) {
        if (source[i + 1] === '"') {
            i++;

            continue;
        }

        const next = source.slice(i + 1, i + 9).replace(/^ +/, '')[0];

        if (next === undefined || next === delimiter || next === '\r' || next === '\n') {
            return i;
        }
    }

    return -1;
}

/** The separator that splits most of the first lines into the same number of cells; a comma last, because amounts use it too. */
function guessDelimiter(source) {
    const lines = source.split(/\r\n|\r|\n/, 20).filter((line) => line.trim() !== '').map((line) => line.replace(/"[^"]*"/g, ''));
    let best = { delimiter: ',', score: 0 };

    for (const delimiter of ['\t', ';', '|', ',']) {
        const tally = {};
        lines.map((line) => line.split(delimiter).length - 1).filter(Boolean).forEach((count) => (tally[count] = (tally[count] ?? 0) + 1));
        const score = Math.max(0, ...Object.values(tally));

        if (score > best.score) {
            best = { delimiter, score };
        }
    }

    return best.delimiter;
}

const CURRENCY_SIGNS = { '€': 'EUR', '£': 'GBP', 'zł': 'PLN', 'kč': 'CZK', ft: 'HUF', lei: 'RON', лв: 'BGN' };
const CURRENCY_CODES = new Set(Intl.supportedValuesOf?.('currency') ?? []);

const isCurrency = (code) => /^[A-Z]{3}$/.test(code) && (CURRENCY_CODES.size === 0 || CURRENCY_CODES.has(code));

/** The ISO code of a written currency; null when nothing is written and false when it could be several, such as "$" or "kr". */
function readCurrency(text) {
    const sign = String(text ?? '').trim().replace(/\.$/, '');

    return sign === '' || sign === '%' ? null : isCurrency(sign.toUpperCase()) ? sign.toUpperCase() : (CURRENCY_SIGNS[sign.toLowerCase()] ?? false);
}

/** A number with an optional sign, currency or percent sign, and nothing else. */
const DASH = '\\-\\u2010-\\u2015\\u2212';
const SIGN = `[^\\d\\s\\w.,()'’${DASH}]{1,2}`;
const NUMBER = new RegExp(`^(?<open>[(+${DASH}]?)\\s*(?<before>[A-Z]{3}|(?:kr|kč|zł|ft|lei|лв)\\.?|${SIGN})?\\s*(?<minus>[${DASH}]?)\\s*(?<digits>\\d[\\d.,\\s'’]*|\\.\\d+)\\s*(?<after>\\p{L}{1,3}\\.?|${SIGN})?\\s*(?<close>[${DASH})]?)$`, 'iu');

/** The amount and the currency written with it, as readCurrency() gives it; null when the cell holds something else. */
export function readAmount(value, locale = 'en') {
    const { open, before, minus, digits, after, close } = String(value ?? '').trim().match(NUMBER)?.groups ?? {};
    const written = readCurrency(before);

    // "VAT 19" is a title, not an amount.
    if (!digits || (written === false && /^[a-z]{3}$/i.test(before))) {
        return null;
    }

    const number = parseAmount(digits.replace(/[^\d.,]/g, ''), locale);

    if (number === null || number > MAX_AMOUNT) {
        return null;
    }

    // "120-" is negative, and "120,-" is a round amount.
    const negative = (open && open !== '+') || minus || (close && !/[.,]\s*$/.test(digits));

    return { value: negative ? -number : number, currency: written ?? readCurrency(after) };
}

/** "1.234" is ambiguous on its own, so the whole column decides which separator marks the decimals. */
export function decimalLocale(values, fallback = 'en') {
    for (const value of values) {
        const text = (String(value).match(/\d[\d.,\s'’]*/)?.[0] ?? '').replace(/[^\d.,]/g, '').replace(/[.,]$/, '');
        const last = Math.max(text.lastIndexOf('.'), text.lastIndexOf(','));

        if (last !== -1 && ((text.includes('.') && text.includes(',')) || text.length - last - 1 !== 3)) {
            const other = text[last] === '.' ? ',' : '.';

            // "1.234.567" has thousands only.
            if (text.split(text[last]).length === 2 || text.includes(other)) {
                return text[last] === '.' ? 'en' : 'de';
            }
        }
    }

    return fallback;
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

/** A date as 2026-10-03, whatever way the cell writes it; null when it holds none. Times and time zones are ignored. */
export function readDate(value, order = 'dmy') {
    const text = String(value ?? '').trim();
    let match = text.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?!\d)/) ?? text.match(/^(\d{4})(\d{2})(\d{2})(?:\D|$)/);
    let parts = match && [match[1], match[2], match[3]];

    if (!parts && (match = text.match(/^(\d{1,2})([-/.])\s?(\d{1,2})\2\s?(\d{4}|\d{2})(?!\d)/))) {
        parts = order === 'mdy' && match[2] !== '.' ? [match[4], match[1], match[3]] : [match[4], match[3], match[1]];
    }

    if (!parts && (match = text.match(/^(\d{1,2})[\s-]([a-z]{3})[a-z]*\.?,?[\s-](\d{4})/i))) {
        parts = [match[3], MONTHS.indexOf(match[2].toLowerCase()) + 1, match[1]];
    }

    if (!parts && (match = text.match(/^([a-z]{3})[a-z]*\.?\s(\d{1,2}),?\s(\d{4})/i))) {
        parts = [match[3], MONTHS.indexOf(match[1].toLowerCase()) + 1, match[2]];
    }

    if (!parts) {
        return null;
    }

    const [year, month, day] = [Number(parts[0]) + (String(parts[0]).length === 2 ? 2000 : 0), Number(parts[1]), Number(parts[2])];
    const date = new Date(Date.UTC(year, month - 1, day));

    return date.getUTCMonth() === month - 1 && date.getUTCDate() === day && month > 0 ? date.toISOString().slice(0, 10) : null;
}

/** Whether 03/10/2026 is 3 October ("dmy") or 10 March ("mdy") in this column; null when every date could be both. */
export function dateOrder(values) {
    let slashes = false;

    for (const value of values) {
        const match = String(value).trim().match(/^(\d{1,2})[-/](\d{1,2})[-/]\d/);

        if (match && Number(match[1]) > 12) {
            return 'dmy';
        }

        if (match && Number(match[2]) > 12) {
            return 'mdy';
        }

        slashes ||= Boolean(match && match[1] !== match[2]);
    }

    return slashes ? null : 'dmy';
}

/** A rate as "19", "19 %" or "0.19"; false when the cell holds something else, null when it is empty. */
export function readRate(value) {
    if (String(value ?? '').trim() === '') {
        return null;
    }

    const number = readAmount(value, 'en')?.value ?? null;

    if (number === null || number < 0 || number > 100) {
        return false;
    }

    return round2(number > 0 && number < 1 ? number * 100 : number);
}

/** Finds a country by its code or its name: the ISO code of a member state, "outside", or null. */
export function countryFinder(countries, locale = 'en') {
    const places = new Map();

    for (const language of new Set(['en', locale])) {
        const names = new Intl.DisplayNames([language], { type: 'region', fallback: 'none' });

        for (let i = 0; i < 676; i++) {
            const code = String.fromCharCode(65 + Math.floor(i / 26), 65 + (i % 26));
            const name = ['EU', 'EZ', 'UN', 'ZZ', 'XA', 'XB'].includes(code) ? null : names.of(code);

            if (name) {
                const place = Object.hasOwn(countries, code) ? code : 'outside';
                places.set(code.toLowerCase(), place).set(normalizeSearch(name), place);
            }
        }
    }

    for (const [iso, country] of Object.entries(countries)) {
        country.names.forEach((name) => places.set(name, iso));
    }

    return (text) => places.get(normalizeSearch(text)) ?? null;
}

const HEADERS = {
    country: /ship|deliver|destin|liefer|livrais|envio|entrega|consegn|spediz|dostaw|pristatym|country|land|pays|pais|paese|kraj|salis|zeme|riik|maa|orszag|tara|drzava|страна|χωρα/,
    amount: /total|amount|gross|price|sum|betrag|brutto|montant|prix|importe|precio|totale|importo|prezzo|bedrag|prijs|kwota|cena|suma|kaina|valor|preco|belopp|pris|hinta|osszeg|ar\b|сума|цена|ποσο|τιμη|net/,
    date: /date|datum|fecha|data|dato|paivamaara|kuupaev|kelt|дата|ημερομηνια|paid|created|time/,
    rate: /rate|%|percent|satz|taux|tipo|aliquota|tarief|stawka|tarifas|sats|sazba|sadzba|kulcs|cota|stopa|ставка|συντελεστης/,
    currency: /currency|wahrung|devise|moneda|valuta|waluta|mena|valiut|moeda|valuutta|penznem|валута|νομισμα/,
};

/** Titles that decide between two countries: where the goods go, and where the invoice goes or the goods come from. */
const DESTINATION = /ship|deliver|destin|arriv|recipient|consignee|liefer|versand|empfang|livrais|expedition|envio|entrega|consegn|spediz|dostaw|wysy[lł]k|pristat|gavej|leverans|levering|toimitus|tarne|saaja|piegad|sanem|dodac|doruc|dostav|isporuk|szallit|livrar|seachad|παραδοσ|αποστολ|доставк|получат/;
const ORIGIN = /bill|invoice|depart|origin|from|sender|seller|rechnung|absend|abgang|factur|fattur|faktur|fatur|saskait|lasku|arve|rekin|szamla|racun|τιμολογ|αποστολε|фактур|изпращ/;

const VAT_TITLE = / (vat|tax|taxes|mwst|ust|mehrwertsteuer|umsatzsteuer|steuern?|tva|taxe|iva|imposto|impuesto|btw|moms|momsen|pvm|dph|pdv|ddv|afa|alv|km|kaibemaks|pvn|ptu|cbl|φπα|ддс) /;
const WITHOUT = / (without|ex|excl|exclusive|excluding|before|ohne|exkl|exklusive|zzgl|plus|vor|hors|sans|sin|mas|senza|escl|esclusa|zonder|uden|ekskl|eks|utan|bez|be|fara|sem|ilman|ilma|nelkul|kivul|gan|pirms|excluid[ao]|χωρις|без) /;
const OTHER_AMOUNT = /discount|rabat|remise|descuent|descont|sconto|korting|shipping|versand|porto|livraison|fee|refund|quantity|menge|qty|balance|outstanding/;

const words = (title) => ` ${normalizeSearch(title).replace(/[^\p{L}]+/gu, ' ')} `;

/**
 * The records of a pasted list: its column titles, its rows, and which column holds what (-1 when none does). The cells
 * decide, and the titles choose between columns that could both be it, such as two countries.
 */
export function readTable(text, findCountry) {
    const records = parseCsv(text);
    const width = records.reduce((most, record) => Math.max(most, record.cells.length), 0);
    // A two-letter word in small letters is a word ("no"), not a code.
    const isCountry = (cell) => (cell.length !== 2 || cell === cell.toUpperCase()) && findCountry(cell) !== null;
    const isDate = (cell) => readDate(cell) !== null || readDate(cell, 'mdy') !== null;
    const kindOf = (cell = '') => (cell === '' ? null : isCountry(cell) ? 'country' : isDate(cell) ? 'date' : readAmount(cell) ? 'number' : null);

    // A heading above the list is not a sale.
    while (width > 1 && records.length > 1 && records[0].cells.filter(Boolean).length === 1 && kindOf(records[0].cells.find(Boolean)) === null) {
        records.shift();
    }

    // The first record holds titles unless one of its cells is what the cells below it are: "ID" is a title above 1001.
    const below = records.slice(1, 101);
    const likeBelow = (cell, i) => {
        const kind = kindOf(cell);

        return kind !== null && below.filter((row) => kindOf(row.cells[i]) === kind).length * 2 >= below.filter((row) => row.cells[i]).length;
    };
    const titled = below.length > 0 && !records[0].cells.some(likeBelow);
    const titles = Array.from({ length: width }, (_, i) => (titled && records[0].cells[i]) || '');
    const rows = titled ? records.slice(1) : records;
    const sample = rows.slice(0, 200);

    const score = (kind, test, weigh = () => 0) => titles.map((title, i) => {
        const cells = sample.map((row) => row.cells[i] ?? '').filter((cell) => cell !== '');
        const share = cells.filter(test).length / Math.max(cells.length, 1);
        const name = normalizeSearch(title);

        return share < 0.6 || cells.length < sample.length * 0.3 ? 0 : Math.max(0.01, share + (HEADERS[kind].test(name) ? 1 : 0) + weigh(name, i));
    });
    const best = (scores, taken = []) => scores.reduce((top, value, i) => (value > (scores[top] ?? 0) && !taken.includes(i) ? i : top), -1);

    const country = best(score('country', isCountry, (name) => (DESTINATION.test(name) ? 1 : 0) - (ORIGIN.test(name) ? 1.2 : 0)));
    const date = best(score('date', isDate), [country]);
    const currency = best(score('currency', (cell) => Boolean(readCurrency(cell))), [country, date]);
    // A column of small numbers is a rate only when its title or its percent signs say so.
    // "VAT 19%" is the VAT at that rate, and an exchange rate is none.
    const rate = best(score('rate', (cell) => readRate(cell) !== false, (name) => (/\d|exchange|kurs|\bfx\b|change/.test(name) ? -1 : 0)).map((value, i) => (value > 1 || sample.some((row) => /%$/.test(row.cells[i] ?? '')) ? value : 0)), [country, date, currency]);
    const amount = best(score('amount', (cell) => readAmount(cell) !== null, (name, i) => {
        const whole = /(?<!sub)total|gross|brutto/.test(name);
        const other = !whole && (OTHER_AMOUNT.test(name) || (VAT_TITLE.test(words(name)) && modeFromTitle(name) === null));

        return (sample.some((row) => /[.,]\d{2}\D*$/.test(row.cells[i] ?? '')) ? 0.5 : 0) + (whole ? 0.25 : 0) - (other ? 1 : 0);
    }), [country, date, currency, rate]);

    return { titles, rows, columns: { country, amount, date, rate, currency } };
}

/** Whether a column's title says its amounts include VAT; null when it does not say. */
export function modeFromTitle(title) {
    const text = words(title);

    if (/ (net|nett|netto|neto|subtotal|ht|excl|exkl|ekskl|excluding) /.test(text) || (WITHOUT.test(text) && VAT_TITLE.test(text))) {
        return 'exclude';
    }

    return / (gross|brutto|bruto|brut|incl|inkl|including|inclusive|ttc|total) /.test(text) ? 'include' : null;
}

/** The sales in a table's rows, as summarize() takes them. "currency" is the one to assume when no column holds it. */
export function readSales({ rows, columns, order, locale, currency = 'EUR' }, findCountry) {
    const cell = (row, kind) => (columns[kind] >= 0 ? (row.cells[columns[kind]] ?? '') : '');
    const decimals = decimalLocale(rows.slice(0, 500).map((row) => cell(row, 'amount')), locale);

    return rows.map((row) => {
        const amount = readAmount(cell(row, 'amount'), decimals);
        const written = readCurrency(cell(row, 'currency')) ?? amount?.currency ?? null;

        return {
            line: row.line,
            country: findCountry(cell(row, 'country')),
            amount: amount?.value ?? null,
            date: columns.date >= 0 ? (readDate(cell(row, 'date'), order) ?? false) : null,
            rate: readRate(cell(row, 'rate')),
            // "$" and "kr" stay unclear until the visitor names the currency.
            currency: written === null || (written === false && currency !== 'EUR') ? currency : written,
        };
    });
}

/** The rate between two days; null when there is none, false when the standard rate changed in between. */
function matchRate(country, rate, from, to) {
    const found = (rate === null ? ['standard'] : ['standard', 'reduced']).flatMap((type) => country[type]
        .filter((period) => (period.from ?? '') <= to && (period.to ?? to) >= from && (rate === null || (rate !== false && Math.abs(period.rate - rate) < 0.001)))
        .map((period) => ({ type, rate: Number(period.rate) })));

    return rate === null && new Set(found.map((match) => match.rate)).size > 1 ? false : (found[0] ?? null);
}

/**
 * The figures of a One Stop Shop return: the same as App\Support\Vat\OssReturn::summarize(), which explains each step.
 * tests/Feature/OssReturnTest.php runs both on tests/fixtures/oss-return.json.
 */
export function summarize(sales, { countries, quarter, home = null, mode = 'include', exchange = {} }) {
    const groups = {};
    const leftOut = {};
    const currencies = new Set();
    const line = (sale, index) => sale.line ?? index + 1;

    sales.forEach((sale, index) => {
        const { country: iso = null, date = null, rate = null } = sale;
        const currency = sale.currency ?? 'EUR';
        const country = Object.hasOwn(countries, iso ?? '') ? countries[iso] : null;
        const match = country && matchRate(country, rate, date || quarter.from, date || quarter.to);
        let reason = null;

        if (iso === null) reason = 'country';
        else if (!country) reason = 'outside';
        else if (iso === home) reason = 'home';
        else if (date === false) reason = 'date';
        else if (date !== null && (date < quarter.from || date > quarter.to)) reason = 'quarter';
        else if ((sale.amount ?? null) === null) reason = 'amount';
        else if (match === false) reason = 'date';
        else if (!match) reason = 'rate';
        else if (currency === false) reason = 'unclear';
        else if (currency !== 'EUR') {
            currencies.add(currency);
            reason = exchange[currency] > 0 ? null : 'currency';
        }

        if (reason) {
            (leftOut[reason] ??= []).push(line(sale, index));

            return;
        }

        const sign = sale.amount < 0 ? -1 : 1;
        const result = calculateVat(Math.abs(sale.amount), match.rate, mode);
        const group = ((groups[iso] ??= {})[`${match.type} ${match.rate}`] ??= { ...match, lines: [], sums: {} });
        const sums = (group.sums[currency] ??= { net: 0, vat: 0 });
        group.lines.push(line(sale, index));
        sums.net = round2(sums.net + sign * result.net);
        sums.vat = round2(sums.vat + sign * result.vat);
    });

    const rows = [];
    const total = (list, key) => list.reduce((sum, row) => round2(sum + row[key]), 0);

    for (const iso of Object.keys(countries)) {
        const own = [];

        for (const group of Object.values(groups[iso] ?? {})) {
            const row = { country: iso, type: group.type, rate: group.rate, sales: group.lines.length, net: 0, vat: 0 };

            for (const [currency, sums] of Object.entries(group.sums)) {
                const divisor = currency === 'EUR' ? 1 : exchange[currency];
                row.net = round2(row.net + round2(sums.net / divisor));
                row.vat = round2(row.vat + round2(sums.vat / divisor));
            }

            if (row.net < 0) {
                (leftOut.refunds ??= []).push(...group.lines);
            } else {
                own.push(row);
            }
        }

        rows.push(...own.sort((a, b) => b.rate - a.rate));
    }

    return {
        rows,
        net: total(rows, 'net'),
        vat: total(rows, 'vat'),
        left_out: REASONS.filter((reason) => leftOut[reason]).map((reason) => ({ reason, sales: leftOut[reason].sort((a, b) => a - b) })),
        currencies: [...currencies].sort(),
    };
}

/** The return as a file for a spreadsheet, with the separators that language's spreadsheets expect. */
export function toCsv({ rows, net, vat }, { countries, types, titles, total, locale }) {
    const comma = new Intl.NumberFormat(locale).formatToParts(1.1).find((part) => part.type === 'decimal')?.value === ',';
    const number = (value, digits = 2) => (digits === null ? String(value) : value.toFixed(digits)).replace('.', comma ? ',' : '.');
    const cell = (value) => (/[",;\n]/.test(value) ? `"${value.replaceAll('"', '""')}"` : value);
    const lines = [
        titles,
        ...rows.map((row) => [row.country, countries[row.country].name, types[row.type], number(row.rate, null), number(row.net), number(row.vat)]),
        ['', total, '', '', number(net), number(vat)],
    ];

    return `\ufeff${lines.map((cells) => cells.map((value) => (/^-?[\d.,]+$/.test(value) ? value : cell(value))).join(comma ? ';' : ',')).join('\r\n')}\r\n`;
}
