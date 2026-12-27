import { MAX_AMOUNT, calculateVat, formatMoney, formatPercent, normalizeSearch, parseAmount, round2 } from './vat';

const THEME_KEY = 'theme';

const storage = {
    get(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            // Storage can be unavailable (private mode, blocked cookies); the preference then lasts for the page.
        }
    },
    remove(key) {
        try {
            window.localStorage.removeItem(key);
        } catch {
            // Nothing to clean up when storage is unavailable.
        }
    },
};

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const systemPrefersDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;

function applyTheme(mode) {
    const dark = mode === 'dark' || (mode !== 'light' && systemPrefersDark());
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#151b26' : '#f9fafc');
}

// Paper is light: print in the light theme whatever the screen shows, then put the screen's theme back.
let themeBeforePrint = null;

window.addEventListener('beforeprint', () => {
    themeBeforePrint = document.documentElement.dataset.theme ?? null;
    document.documentElement.dataset.theme = 'light';
});

window.addEventListener('afterprint', () => {
    if (themeBeforePrint) {
        document.documentElement.dataset.theme = themeBeforePrint;
    }
});

async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const field = Object.assign(document.createElement('textarea'), { value: text });
        field.setAttribute('readonly', '');
        field.style.cssText = 'position:fixed;opacity:0;pointer-events:none';
        document.body.append(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();

        return copied;
    }
}

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    Alpine.store('theme', {
        mode: storage.get(THEME_KEY) ?? 'system',
        set(mode) {
            this.mode = mode;
            storage.set(THEME_KEY, mode);
            applyTheme(mode);
        },
        cycle() {
            const order = ['system', 'light', 'dark'];
            this.set(order[(order.indexOf(this.mode) + 1) % order.length]);
        },
    });

    Alpine.store('toasts', {
        items: [],
        push(message, tone = 'success', sticky = false) {
            const id = Date.now() + Math.random();
            this.items.push({ id, message, tone, sticky });

            if (!sticky) {
                setTimeout(() => this.dismiss(id), 3800);
            }
        },
        dismiss(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },
    });

    Alpine.store('palette', {
        open: false,
        opener: null,
        show() {
            if (!this.open) {
                this.opener = document.activeElement;
            }

            this.open = true;
        },
        hide() {
            if (!this.open) {
                return;
            }

            this.open = false;
            const opener = this.opener;
            this.opener = null;
            setTimeout(() => opener?.isConnected && opener.focus({ preventScroll: true }), 0);
        },
        toggle() {
            if (this.open) {
                this.hide();
            } else {
                this.show();
            }
        },
    });

    Alpine.magic('rove', () => (event) => {
        const radios = [...event.currentTarget.querySelectorAll('[role="radio"]')];
        const index = radios.indexOf(document.activeElement);

        if (index === -1) {
            return;
        }

        const step = ['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : -1;
        const next = radios[(index + step + radios.length) % radios.length];
        next.click();
        next.focus();
    });

    Alpine.magic('copy', () => async (text, message) => {
        const copied = await copyText(text);
        Alpine.store('toasts').push(copied ? message : text, copied ? 'success' : 'info', !copied);
    });

    Alpine.data('commandPalette', ({ source, recentKey = 'palette-recent', validator = null } = {}) => ({
        query: '',
        active: 0,
        items: [],
        loading: false,
        loaded: false,
        recent: (() => {
            try {
                const stored = JSON.parse(storage.get(recentKey) ?? '[]');

                return Array.isArray(stored) ? stored.filter((url) => typeof url === 'string') : [];
            } catch {
                return [];
            }
        })(),
        get results() {
            const query = normalizeSearch(this.query);

            if (query === '') {
                const recent = this.recent.map((url) => this.items.find((item) => item.url === url)).filter(Boolean);

                return [...recent, ...this.items.filter((item) => !recent.includes(item))].slice(0, 12);
            }

            const words = query.split(/\s+/).filter(Boolean);
            const typeOrder = { country: 0, page: 0.5, 'country-page': 0.75 };
            const matches = this.items
                .map((item) => {
                    const title = normalizeSearch(item.title);
                    const haystack = `${title} ${normalizeSearch(`${item.subtitle ?? ''} ${item.keywords ?? ''}`)}`;

                    if (!words.every((word) => haystack.includes(word))) {
                        return null;
                    }

                    const rank = title.startsWith(query) ? 0 : (title.includes(query) ? 1 : (words.every((word) => title.includes(word)) ? 2 : 3));

                    return { item, score: rank + (typeOrder[item.type] ?? 1) };
                })
                .filter(Boolean)
                .sort((a, b) => a.score - b.score)
                .map(({ item }) => item);

            const number = this.query.toUpperCase().replace(/[\s.\-]/g, '');

            if (validator && /^[A-Z]{2}[0-9A-Z]{2,13}$/.test(number) && /\d/.test(number)) {
                matches.unshift({ type: 'action', title: validator.title, subtitle: number, url: `${validator.url}?vat_number=${encodeURIComponent(number)}`, flag: null, icon: 'shield-check', meta: null });
            }

            return matches.slice(0, 12);
        },
        async load() {
            if (this.loaded || this.loading || !source) {
                return;
            }

            this.loading = true;

            try {
                const response = await fetch(source, { headers: { Accept: 'application/json' } });

                if (response.ok) {
                    this.items = await response.json();
                    this.loaded = true;
                }
            } catch {
                // Offline or blocked: the palette retries the next time it opens.
            } finally {
                this.loading = false;
            }
        },
        init() {
            this.$watch('query', () => (this.active = 0));
            this.$watch('$store.palette.open', (open) => {
                if (open) {
                    this.load();
                    this.query = '';
                    this.active = 0;
                    this.$nextTick(() => this.$refs.input?.focus());
                }
            });
        },
        move(step) {
            const total = this.results.length;

            if (total === 0) {
                return;
            }

            this.active = (this.active + step + total) % total;
            this.$nextTick(() => this.$refs.list?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' }));
        },
        go(item = this.results[this.active]) {
            if (!item) {
                return;
            }

            this.recent = [item.url, ...this.recent.filter((url) => url !== item.url)].slice(0, 5);
            storage.set(recentKey, JSON.stringify(this.recent));
            this.$store.palette.hide();
            window.location.assign(item.url);
        },
    }));

    Alpine.data('europeMap', (countries, active) => ({
        countries,
        hovered: null,
        selected: active ? countries[active] ?? null : null,
        x: 0,
        y: 0,
        init() {
            if (this.selected) {
                this.$nextTick(() => this.highlight(this.selected.code, 'is-selected'));
            }
        },
        regionFrom(event) {
            const region = event.target.closest?.('[data-iso]');

            return region ? this.countries[region.dataset.iso] ?? null : null;
        },
        hover(country) {
            this.hovered = country;
            this.highlight(country?.code ?? null, 'is-hovered');
        },
        hoverRegion(event) {
            this.hover(this.regionFrom(event));
        },
        track(event) {
            const bounds = this.$refs.canvas.getBoundingClientRect();
            this.x = event.clientX - bounds.left;
            this.y = event.clientY - bounds.top;
        },
        focusRegion(event) {
            const region = event.target.closest?.('[data-iso]');

            if (!region) {
                return;
            }

            const box = region.getBoundingClientRect();
            const bounds = this.$refs.canvas.getBoundingClientRect();
            this.x = box.left - bounds.left + box.width / 2;
            this.y = box.top - bounds.top + 8;
            this.hover(this.countries[region.dataset.iso] ?? null);
        },
        selectRegion(event) {
            const country = this.regionFrom(event);

            if (country) {
                this.selected = country;
                this.hover(null);
                this.highlight(country.code, 'is-selected');
            }
        },
        clear() {
            const code = this.selected?.code;
            this.selected = null;
            this.highlight(null, 'is-selected');
            this.$nextTick(() => this.$refs.canvas.querySelector(`[data-iso="${code}"][tabindex="0"]`)?.focus());
        },
        highlight(code, className) {
            this.$refs.canvas.querySelectorAll(`.${className}`).forEach((node) => node.classList.remove(className));

            if (code) {
                this.$refs.canvas.querySelectorAll(`[data-iso="${code}"]`).forEach((node) => node.classList.add(className));
            }
        },
    }));

    Alpine.data('vatCalculator', (config) => ({
        mode: config.mode === 'include' ? 'include' : 'exclude',
        amount: String(config.amount ?? ''),
        rate: Number(config.rate) || 0,
        customRate: config.customRate === null || config.customRate === undefined ? '' : formatPercent(config.customRate, config.locale || 'en').replace('%', ''),
        useCustomRate: config.customRate !== null && config.customRate !== undefined,
        // The standard rate on a chosen day: { date, rate, period }, or null while the rate of today applies.
        dated: config.dated ?? null,
        dateOpen: Boolean(config.dated),
        chosenDate: config.dated?.date ?? null,
        // Counts the visitor's choices, so a slow answer to an earlier one never replaces a later one.
        choice: 0,
        switching: false,
        currency: config.currency || 'EUR',
        currencySymbol: config.currencySymbol || '€',
        locale: config.locale || document.documentElement.lang || 'en',
        countries: config.countries ?? [],
        rateDescriptions: config.rateDescriptions ?? {},
        templates: config.templates ?? {},
        countryOpen: false,
        countryQuery: '',
        countryActive: 0,
        announcement: '',
        persistTimer: null,
        announceTimer: null,
        init() {
            this.$watch('countryQuery', () => (this.countryActive = 0));
            // Back and forward change the country through the address, without selectCountry(): the slug at once, the
            // rate and the currency when the server has answered.
            this.$wire.$watch('selectedCountrySlug', () => this.followAddress());
            ['selectedRate', 'currency', 'currencySymbol'].forEach((property) => this.$wire.$watch(property, () => this.followAddress()));
            this.$watch('result', () => {
                clearTimeout(this.announceTimer);
                this.announceTimer = setTimeout(() => (this.announcement = this.summaryText()), 700);
            });
        },
        get effectiveRate() {
            if (!this.useCustomRate) {
                return this.usesDatedRate ? Number(this.dated.rate) : this.rate;
            }

            const custom = parseAmount(this.customRate, this.locale);

            return custom === null ? 0 : Math.min(Math.max(custom, 0), 100);
        },
        // Today's rate stays in use when no rate is recorded for the chosen day.
        get usesDatedRate() {
            return !this.useCustomRate && this.dated !== null && this.dated.rate !== null;
        },
        get parsedAmount() {
            return parseAmount(this.amount, this.locale);
        },
        get invalid() {
            const parsed = this.parsedAmount;

            return String(this.amount).trim() !== '' && (parsed === null || parsed < 0 || parsed > MAX_AMOUNT);
        },
        get result() {
            return calculateVat(this.invalid ? 0 : (this.parsedAmount ?? 0), this.effectiveRate, this.mode);
        },
        get netShare() {
            return this.result.gross > 0 ? Math.round((this.result.net / this.result.gross) * 1000) / 10 : 100;
        },
        // The meter under the result: fifty cells, the VAT share filled and the net share ruled.
        get meterCells() {
            const vat = Math.min(50, Math.max(0, Math.round((100 - this.netShare) / 2)));

            return { net: '░'.repeat(50 - vat), vat: '█'.repeat(vat) };
        },
        get filteredCountries() {
            const query = normalizeSearch(this.countryQuery);

            return query === '' ? this.countries : this.countries.filter((country) => normalizeSearch(`${country.name} ${country.iso} ${country.slug}`).includes(query));
        },
        money(value, currency = this.currency) {
            return formatMoney(value, currency, this.locale);
        },
        percent(value) {
            return formatPercent(value, this.locale);
        },
        summaryText() {
            const inputAmount = this.mode === 'include' ? this.result.gross : this.result.net;
            const country = this.countries.find((item) => item.slug === this.$wire.selectedCountrySlug)?.name ?? '';

            return String(this.templates[this.mode] ?? '')
                .replace(':amount', this.money(inputAmount))
                .replace(':rate', this.percent(this.effectiveRate))
                .replace(':country', country);
        },
        rateDescription() {
            if (this.useCustomRate) {
                return this.rateDescriptions.custom ?? '';
            }

            if (this.usesDatedRate) {
                return this.rateDescriptions.standard ?? '';
            }

            const option = (this.$wire.rates ?? []).find((item) => Number(item.rate) === Number(this.rate));

            return this.rateDescriptions[option?.type ?? 'standard'] ?? '';
        },
        setMode(mode) {
            this.mode = mode;
            this.persist();
        },
        setAmount(value) {
            this.amount = String(value);
            this.persist();
        },
        closeDate() {
            this.choice++;
            this.dateOpen = false;
            this.chosenDate = null;
            this.dated = null;
        },
        pickRate(rate) {
            this.useCustomRate = false;
            this.closeDate();
            this.rate = Number(rate);
            this.persist();
        },
        enableCustomRate() {
            this.customRate = String(this.effectiveRate);
            this.useCustomRate = true;
            this.closeDate();
            this.$nextTick(() => this.$refs.customRate?.select());
        },
        async openDate() {
            const today = new Date();
            const date = [today.getFullYear(), today.getMonth() + 1, today.getDate()].map((part) => String(part).padStart(2, '0')).join('-');
            this.$refs.rateDate.value = date;
            this.dateOpen = true;
            // x-show reveals the field in a timeout of its own, and a hidden field takes no focus.
            this.$nextTick(() => setTimeout(() => this.$refs.rateDate?.focus()));
            await this.chooseDate(date);
        },
        async chooseDate(date) {
            const choice = ++this.choice;
            this.useCustomRate = false;
            this.chosenDate = date || null;

            // An empty or half-typed date: the field stays open and today's rate applies.
            if (!date) {
                this.dated = null;
                this.persist();

                return;
            }

            const dated = await this.$wire.rateOn(date);

            if (choice === this.choice) {
                this.dated = dated;
                this.persist();
            }
        },
        toggleCountries() {
            this.countryOpen = !this.countryOpen;

            if (this.countryOpen) {
                this.countryQuery = '';
                this.countryActive = Math.max(0, this.countries.findIndex((item) => item.slug === this.$wire.selectedCountrySlug));
                this.$nextTick(() => {
                    this.$refs.countrySearch?.focus();
                    this.scrollToActiveCountry();
                });
            }
        },
        moveCountry(step) {
            const total = this.filteredCountries.length;

            if (total > 0) {
                this.countryActive = (this.countryActive + step + total) % total;
                this.$nextTick(() => this.scrollToActiveCountry());
            }
        },
        scrollToActiveCountry() {
            const slug = this.filteredCountries[this.countryActive]?.slug;

            if (slug) {
                this.$refs.countryList?.querySelector(`[data-slug="${slug}"]`)?.scrollIntoView({ block: 'nearest' });
            }
        },
        syncCountryList() {
            const list = this.$refs.countryList;
            const filtered = this.filteredCountries;
            const positions = new Map(filtered.map((country, index) => [country.slug, index]));
            const active = filtered[this.countryActive]?.slug;
            const selected = this.$wire.selectedCountrySlug;

            list?.querySelectorAll('[data-slug]').forEach((option) => {
                const slug = option.dataset.slug;
                const index = positions.get(slug);
                const isSelected = slug === selected;
                option.hidden = index === undefined;
                option.setAttribute('aria-selected', isSelected.toString());
                option.classList.toggle('bg-action-soft', slug === active);
                option.querySelector('[data-group-label]')?.classList.toggle('hidden', !(index === 0 || (index > 0 && filtered[index - 1].group !== filtered[index].group)));
                const name = option.querySelector('[data-name]');
                name?.classList.toggle('font-semibold', isSelected);
                name?.classList.toggle('text-action-deep', isSelected);
                name?.classList.toggle('text-ink', !isSelected);
            });
        },
        countryOptionFrom(event) {
            return event.target.closest?.('[data-slug]') ?? null;
        },
        pickCountry(event) {
            const option = this.countryOptionFrom(event);

            if (option) {
                this.selectCountry(option.dataset.slug);
            }
        },
        hoverCountry(event) {
            const index = this.filteredCountries.findIndex((country) => country.slug === this.countryOptionFrom(event)?.dataset.slug);

            if (index !== -1 && index !== this.countryActive) {
                this.countryActive = index;
            }
        },
        closeCountries() {
            this.countryOpen = false;
            this.$nextTick(() => this.$refs.countryTrigger?.focus());
        },
        chooseActiveCountry() {
            const country = this.filteredCountries[this.countryActive];

            if (country) {
                this.selectCountry(country.slug);
            }
        },
        async selectCountry(slug) {
            this.closeCountries();

            if (slug === this.$wire.selectedCountrySlug) {
                return;
            }

            const choice = ++this.choice;
            await this.switchCountry(slug, this.chosenDate);
            this.syncCountry(choice);
            this.persist();
        },
        async switchCountry(slug, date = null) {
            this.switching = true;

            try {
                await this.$wire.selectCountry(slug, date);
            } finally {
                this.switching = false;
            }
        },
        followAddress() {
            if (!this.switching) {
                this.closeDate();
                this.syncCountry(this.choice);
            }
        },
        // Takes over what the server holds for the country now selected.
        syncCountry(choice) {
            this.currency = this.$wire.currency;
            this.currencySymbol = this.$wire.currencySymbol;
            this.rate = Number(this.$wire.selectedRate) || 0;

            // The visitor may have typed a rate of their own or picked another day while the country loaded.
            if (choice === this.choice) {
                this.useCustomRate = false;
                this.dated = this.$wire.dated;
            }
        },
        async restore(entry) {
            this.closeDate();

            if (entry.slug !== this.$wire.selectedCountrySlug) {
                await this.switchCountry(entry.slug);
                this.currency = this.$wire.currency;
                this.currencySymbol = this.$wire.currencySymbol;
            }

            const known = (this.$wire.rates ?? []).some((option) => Number(option.rate) === Number(entry.rate));
            this.mode = entry.mode;
            this.amount = String(entry.amount);
            this.useCustomRate = !known;
            this.rate = known ? Number(entry.rate) : this.rate;
            this.customRate = known ? '' : String(entry.rate);
            document.getElementById('hero-calculator')?.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
        },
        shareUrl(base, slug) {
            const amount = this.mode === 'include' ? this.result.gross : this.result.net;

            return `${base}/${slug}/${Number(amount.toFixed(2))}/${Number(this.effectiveRate.toFixed(2))}/${this.mode}`;
        },
        persist(immediately = false) {
            clearTimeout(this.persistTimer);

            if (this.invalid || !this.parsedAmount) {
                return;
            }

            this.persistTimer = setTimeout(() => this.$wire.calculate(this.mode, this.effectiveRate, this.parsedAmount), immediately ? 0 : 1500);
        },
    }));
    // Several amounts at different rates, under the calculator. It lives inside vatCalculator, so the mode,
    // locale and money() come from there; each line is rounded on its own and the totals add the lines up.
    Alpine.data('vatLines', ({ rates = [], labels = {}, max = 20 } = {}) => ({
        lines: [],
        max,
        nextId: 1,
        init() {
            this.addLine();
            this.addLine();
        },
        get totals() {
            return this.lines.reduce((sum, line) => {
                const result = this.lineResult(line);

                return { net: round2(sum.net + result.net), vat: round2(sum.vat + result.vat), gross: round2(sum.gross + result.gross) };
            }, { net: 0, vat: 0, gross: 0 });
        },
        addLine(focus = false) {
            if (this.lines.length >= this.max) {
                return;
            }

            this.lines.push({ id: this.nextId++, amount: '', rate: Number(rates[0]) || 0 });

            if (focus) {
                this.$nextTick(() => this.$refs.lines?.querySelector('li:last-of-type input')?.focus());
            }
        },
        removeLine(index) {
            if (this.lines.length > 1) {
                this.lines.splice(index, 1);
            }
        },
        lineInvalid(line) {
            const parsed = parseAmount(line.amount, this.locale);

            return String(line.amount).trim() !== '' && (parsed === null || parsed < 0 || parsed > MAX_AMOUNT);
        },
        lineResult(line) {
            return calculateVat(this.lineInvalid(line) ? 0 : (parseAmount(line.amount, this.locale) ?? 0), line.rate, this.mode);
        },
        label(key, index) {
            return String(labels[key] ?? '').replace(':number', index + 1);
        },
    }));

    // The OSS return page. Everything happens here: the sales are never sent anywhere. The heavy part loads on first use.
    Alpine.data('ossReturn', ({ countries, quarters, locale, texts }) => {
        let tools = null;
        let findCountry = null;

        return {
            text: '',
            fileName: '',
            home: '',
            quarterId: quarters[1].id,
            quarterChosen: false,
            mode: 'include',
            currency: 'EUR',
            exchange: {},
            table: null,
            order: 'dmy',
            orderUnclear: false,
            error: '',
            result: null,
            get quarter() {
                return quarters.find((quarter) => quarter.id === this.quarterId);
            },
            money(value) {
                return formatMoney(value, 'EUR', locale);
            },
            percent(value) {
                return texts.percent.replace('1', new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(value));
            },
            country(iso) {
                return countries[iso];
            },
            async openFile(file) {
                if (file) {
                    tools ??= await import('./oss');
                    await this.read(tools.decodeText(await file.arrayBuffer(), locale));
                    this.text = '';
                    this.fileName = file.name;
                }
            },
            async read(text) {
                tools ??= await import('./oss');
                findCountry ??= tools.countryFinder(countries, locale);
                this.fileName = '';
                this.table = null;
                this.result = null;
                this.error = '';

                if (text.trim() === '') {
                    return;
                }

                const table = tools.readTable(text, findCountry);

                if (table.rows.length > tools.MAX_ROWS) {
                    this.error = texts.tooLong;

                    return;
                }

                if (table.columns.country < 0 && table.columns.amount < 0) {
                    this.error = texts.unreadable;

                    return;
                }

                // Kept out of Alpine's reach: it would wrap every cell of a long list.
                table.rows = Object.freeze(table.rows);
                this.table = table;
                this.mode = tools.modeFromTitle(table.titles[table.columns.amount] ?? '') ?? this.mode;
                this.readDates();
                this.update();
            },
            readDates() {
                const { rows, columns } = this.table;
                const values = columns.date >= 0 ? rows.map((row) => row.cells[columns.date] ?? '') : [];
                const order = tools.dateOrder(values);
                this.orderUnclear = order === null;
                this.order = order ?? this.order;
                this.pickQuarter();
            },
            /** The quarter most sales fall in, unless the visitor chose one. */
            pickQuarter() {
                const { rows, columns } = this.table;
                const values = columns.date >= 0 ? rows.map((row) => row.cells[columns.date] ?? '') : [];

                if (this.quarterChosen || values.length === 0) {
                    return;
                }

                const counts = {};
                values.forEach((value) => {
                    const date = tools.readDate(value, this.order);
                    const quarter = date && quarters.find(({ from, to }) => date >= from && date <= to);

                    if (quarter) {
                        counts[quarter.id] = (counts[quarter.id] ?? 0) + 1;
                    }
                });
                this.quarterId = Object.keys(counts).sort((a, b) => counts[b] - counts[a] || b.localeCompare(a))[0] ?? this.quarterId;
            },
            columnChanged(kind) {
                if (kind === 'date') {
                    this.readDates();
                } else if (kind === 'amount') {
                    this.mode = tools.modeFromTitle(this.table.titles[this.table.columns.amount] ?? '') ?? this.mode;
                }

                this.update();
            },
            update() {
                // Sales in the seller's own country belong in another return, so there is no answer without it.
                if (!this.table || !this.home) {
                    this.result = null;

                    return;
                }

                const { rows, columns } = this.table;
                const exchange = Object.fromEntries(Object.entries(this.exchange).map(([code, value]) => [code, parseAmount(value, locale) ?? 0]));
                const sales = tools.readSales({ rows, columns, order: this.order, locale, currency: this.currency }, findCountry);
                this.result = tools.summarize(sales, { countries, quarter: this.quarter, home: this.home, mode: this.mode, exchange });
            },
            lines(numbers) {
                return numbers.slice(0, 12).join(', ') + (numbers.length > 12 ? '…' : '');
            },
            async showExample() {
                const day = (offset) => new Date(Date.parse(this.quarter.from) + offset * 864e5).toISOString().slice(0, 10);
                this.home ||= 'DE';
                const sample = [['FR', 49.9], ['ES', 120], ['LT', 15.5], ['FR', 230], ['AT', 89], ['PL', 64.99], ['IT', 310], ['CH', 75]];
                this.text = `country;date;amount\n${sample.map(([iso, amount], i) => `${iso};${day(i * 11 + 2)};${amount.toFixed(2)}`).join('\n')}`;
                await this.read(this.text);
            },
            clear() {
                this.text = '';
                this.exchange = {};
                this.quarterChosen = false;
                this.read('');
                this.$nextTick(() => this.$refs.sales.focus());
            },
            download() {
                const link = document.createElement('a');
                const csv = tools.toCsv(this.result, { countries, types: texts.types, titles: texts.titles, total: texts.total, locale });
                link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
                link.download = `oss-${this.quarterId.toLowerCase()}.csv`;
                link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            },
        };
    });

    Alpine.data('viesValidator', ({ prefixes = {}, flagBase = '/images/flags', formats = {}, names = {}, mismatchTemplate = '' } = {}) => ({
        detected: false,
        mismatch: '',
        get flag() {
            const iso = String(this.$wire.country_code ?? '').toLowerCase();

            return /^[a-z]{2}$/.test(iso) ? `${flagBase}/${iso}.svg` : null;
        },
        detect(value) {
            const cleaned = String(value).toUpperCase().replace(/[\s./-]+/g, '');
            const iso = cleaned.length > 4 ? prefixes[cleaned.slice(0, 2)] : undefined;
            this.detected = Boolean(iso);

            if (iso && iso !== this.$wire.country_code) {
                this.$wire.country_code = iso;
            }

            this.checkFormat(value, false);
        },
        // Saves the bulk results as a CSV file; a leading quote keeps spreadsheets from reading a cell as a formula.
        downloadCsv(rows = []) {
            const cell = (value) => {
                const text = String(value ?? '');

                return `"${(/^[=+\-@]/.test(text) ? `'${text}` : text).replace(/"/g, '""')}"`;
            };
            const lines = [['vat_number', 'status', 'company_name'], ...rows.map((row) => [row.number, row.status, row.name])];
            const link = document.createElement('a');

            link.href = URL.createObjectURL(new Blob([`\ufeff${lines.map((line) => line.map(cell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8' }));
            link.download = 'vat-numbers.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        },
        // Hints at a typing mistake once the field is left; VIES stays the authority, so nothing is blocked.
        checkFormat(value, settled = true) {
            const cleaned = String(value ?? '').toUpperCase().replace(/[\s./-]+/g, '');
            const selected = String(this.$wire.country_code ?? '').toUpperCase();
            const prefix = formats[cleaned.slice(0, 2)] ? cleaned.slice(0, 2) : (selected === 'GR' ? 'EL' : selected);
            const format = formats[prefix];

            if (!format || cleaned.length < 4) {
                this.mismatch = '';

                return;
            }

            const number = cleaned.startsWith(prefix) ? cleaned : prefix + cleaned;

            if (new RegExp(format.pattern).test(number)) {
                this.mismatch = '';
            } else if (settled) {
                this.mismatch = mismatchTemplate.replace(':country', names[prefix] ?? prefix).replace(':format', format.format);
            }
        },
    }));

    Alpine.data('lookupHistory', ({ key = 'vat_validation_history', limit = 8 } = {}) => ({
        items: [],
        init() {
            try {
                const stored = JSON.parse(storage.get(key) ?? '[]');
                this.items = Array.isArray(stored)
                    ? stored.filter((item) => typeof item?.cc === 'string' && typeof item?.vn === 'string').slice(0, limit)
                    : [];
            } catch {
                this.items = [];
            }
        },
        record(entry) {
            if (!entry?.cc || !entry?.vn) {
                return;
            }

            this.items = [entry, ...this.items.filter((item) => item.cc !== entry.cc || item.vn !== entry.vn)].slice(0, limit);
            storage.set(key, JSON.stringify(this.items));
        },
        clear() {
            this.items = [];
            storage.remove(key);
        },
        async open(item) {
            this.$wire.country_code = item.cc;
            this.$wire.vat_number = item.vn;
            document.getElementById('validator')?.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' });
            await this.$wire.validateVat();
        },
    }));

    Alpine.data('embedBuilder', ({ base, country, heights = {} }) => ({
        country,
        style: 'vertical',
        get src() {
            const url = new URL(`${String(base).replace(/\/$/, '')}/${encodeURIComponent(this.country)}`);

            if (this.style === 'horizontal') {
                url.searchParams.set('style', 'horizontal');
            }

            return url.toString();
        },
        get height() {
            return heights[this.style] ?? 640;
        },
        get code() {
            return `<iframe src="${this.src}" title="EU VAT calculator" width="100%" height="${this.height}" style="border:0;background:transparent" loading="lazy"></iframe>`;
        },
    }));

    Alpine.data('mcpPlayground', ({ endpoint, examples }) => ({
        examples,
        active: Object.keys(examples)[0],
        loading: false,
        status: null,
        response: '',
        elapsed: null,
        get body() {
            return JSON.stringify(this.examples[this.active], null, 2);
        },
        get ok() {
            return this.status >= 200 && this.status < 300;
        },
        select(key) {
            this.active = key;
            this.status = null;
            this.response = '';
            this.elapsed = null;
        },
        async send() {
            if (this.loading) {
                return;
            }

            this.loading = true;
            this.response = '';
            const started = performance.now();

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream' },
                    body: this.body,
                });
                this.status = response.status;
                const text = await response.text();

                try {
                    this.response = JSON.stringify(JSON.parse(text), null, 2);
                } catch {
                    this.response = text;
                }
            } catch (error) {
                this.status = 0;
                this.response = error.message;
            } finally {
                this.elapsed = Math.round(performance.now() - started);
                this.loading = false;
            }
        },
    }));

    Alpine.data('apiPlayground', ({ endpoint, country = 'LT', number = '100019070512' }) => ({
        country,
        number,
        loading: false,
        status: null,
        response: '',
        elapsed: null,
        get body() {
            return JSON.stringify({ country_code: this.country.trim().toUpperCase(), vat_number: this.number.trim() }, null, 2);
        },
        get ok() {
            return this.status >= 200 && this.status < 300;
        },
        async send() {
            if (this.loading) {
                return;
            }

            this.loading = true;
            this.response = '';
            const started = performance.now();

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: this.body,
                });
                this.status = response.status;
                const text = await response.text();

                try {
                    this.response = JSON.stringify(JSON.parse(text), null, 2);
                } catch {
                    this.response = text;
                }
            } catch (error) {
                this.status = 0;
                this.response = error.message;
            } finally {
                this.elapsed = Math.round(performance.now() - started);
                this.loading = false;
            }
        },
    }));

    // The hero ground: an ASCII field on an 8 × 16 cell. Raw, drifting cells on the left resolve into one column per
    // member state on the right, each as tall as its standard rate. Paused off screen, one still under reduced motion.
    Alpine.data('rateField', (rates = []) => ({
        init() {
            const ground = this.$el;
            const host = ground.parentElement;
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            const ramp = ' .:-=+*#%@';
            const sorted = [...rates].map(Number).filter((rate) => rate > 0).sort((a, b) => a - b);
            const low = sorted[0] ?? 0;
            const high = sorted[sorted.length - 1] ?? 1;
            const still = prefersReducedMotion();
            let columns = 0;
            let rows = 0;
            let colors = [];
            let time = 0;
            let frame = 0;
            let last = 0;
            let visible = true;
            let pointer = null;

            const readColors = () => {
                const style = getComputedStyle(ground);
                colors = ['--ui-glyph-1', '--ui-glyph-2', '--ui-glyph-3', '--ui-glyph-4', '--ui-action-deep'].map((name) => style.getPropertyValue(name).trim());
            };

            const resize = () => {
                const ratio = Math.min(window.devicePixelRatio || 1, 2);
                canvas.width = ground.clientWidth * ratio;
                canvas.height = ground.clientHeight * ratio;
                columns = Math.ceil(ground.clientWidth / 8);
                rows = Math.ceil(ground.clientHeight / 16);
                context.setTransform(ratio, 0, 0, ratio, 0, 0);
                context.font = '500 12px "JetBrains Mono Variable", ui-monospace, monospace';
                context.textBaseline = 'top';
            };

            const density = (column, row) => {
                const x = column / columns;
                const start = Math.floor(columns * 0.55);
                let value = (Math.sin(column * 0.37 + time * 0.9) * Math.cos(row * 0.53 - time * 0.6) + Math.sin((column + row) * 0.11 + time * 0.4)) * 0.22 + 0.42;
                value *= Math.min(1, Math.max(0, (x - 0.3) / 0.4)) * Math.min(1, (rows - row) / (rows * 0.2)) * 0.6;

                if (sorted.length && column >= start) {
                    const width = (columns - start) / sorted.length;
                    const index = Math.min(sorted.length - 1, Math.floor((column - start) / width));
                    const height = 0.3 + ((sorted[index] - low) / (high - low || 1)) * 0.55;
                    const floor = rows - 4;
                    const top = floor * (1 - height);

                    if ((column - start) % width < width - 1 && row >= top && row < floor) {
                        value = Math.max(value, 0.95 - ((row - top) / (floor - top)) * 0.5);
                    }
                }

                if (pointer) {
                    const distance = Math.hypot(column - pointer.column, (row - pointer.row) * 2);
                    value += distance < 9 ? (1 - distance / 9) * 0.3 : 0;
                }

                return Math.min(1, value);
            };

            const draw = () => {
                context.clearRect(0, 0, canvas.width, canvas.height);

                for (let column = 0; column < columns; column++) {
                    for (let row = 0; row < rows; row++) {
                        const value = density(column, row);

                        if (value < 0.14) {
                            continue;
                        }

                        context.fillStyle = value > 0.9 ? colors[4] : colors[Math.min(3, Math.floor(value * 4))];
                        context.fillText(ramp[Math.round(value * (ramp.length - 1))], column * 8, row * 16);
                    }
                }
            };

            const tick = (now) => {
                frame = 0;

                if (!visible || document.hidden) {
                    return;
                }

                if (now - last > 33) {
                    last = now;
                    time += 0.035;
                    draw();
                }

                frame = requestAnimationFrame(tick);
            };

            const play = () => {
                if (!still && !frame) {
                    frame = requestAnimationFrame(tick);
                }
            };

            ground.append(canvas);
            readColors();
            resize();
            draw();
            ground.dataset.ready = '';

            new ResizeObserver(() => { resize(); draw(); }).observe(ground);
            new MutationObserver(() => { readColors(); draw(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
            document.fonts?.ready.then(draw);

            if (still) {
                return;
            }

            new IntersectionObserver(([entry]) => {
                visible = entry.isIntersecting;

                if (visible) {
                    play();
                }
            }).observe(ground);
            document.addEventListener('visibilitychange', play);
            host.addEventListener('pointermove', (event) => {
                const box = ground.getBoundingClientRect();
                pointer = { column: (event.clientX - box.left) / 8, row: (event.clientY - box.top) / 16 };
            });
            host.addEventListener('pointerleave', () => { pointer = null; });
            play();
        },
    }));

    Alpine.data('sectionNav', () => ({
        current: null,
        init() {
            const sections = [...this.$el.querySelectorAll('a[href^="#"]')]
                .map((link) => document.getElementById(link.hash.slice(1)))
                .filter(Boolean);
            const visible = new Set();
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => (entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target)));
                const active = sections.find((section) => visible.has(section));

                if (active) {
                    this.current = active.id;
                } else if (sections[0]?.getBoundingClientRect().top > window.innerHeight * 0.3) {
                    this.current = null;
                }
            }, { rootMargin: '-15% 0px -70% 0px' });

            sections.forEach((section) => observer.observe(section));

            this.$watch('current', (id) => {
                const box = this.$el.closest('aside');
                const link = id && this.$el.querySelector(`a[href="#${CSS.escape(id)}"]`);

                if (!box || box.scrollHeight <= box.clientHeight) {
                    return;
                }

                if (!link) {
                    box.scrollTop = 0;

                    return;
                }

                const linkRect = link.getBoundingClientRect();
                const boxRect = box.getBoundingClientRect();

                if (linkRect.top < boxRect.top || linkRect.bottom > boxRect.bottom) {
                    box.scrollTop += linkRect.top - boxRect.top - (box.clientHeight - linkRect.height) / 2;
                }
            });
        },
    }));
});

window.addEventListener('toast', (event) => {
    const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;

    if (detail?.message && window.Alpine) {
        window.Alpine.store('toasts').push(detail.message, detail.tone ?? 'success');
    }
});

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if ((storage.get(THEME_KEY) ?? 'system') === 'system') {
        applyTheme('system');
    }
});

document.addEventListener('keydown', (event) => {
    const target = event.target;
    const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

    if ((event.key === 'k' && (event.metaKey || event.ctrlKey)) || (event.key === '/' && !typing)) {
        event.preventDefault();
        window.Alpine?.store('palette').toggle();
    }
});

window.EuVat = { parseAmount, calculateVat, formatMoney, formatPercent, round2, applyTheme };
