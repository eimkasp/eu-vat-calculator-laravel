import { join } from 'node:path';
import { readFileSync, writeFileSync } from 'node:fs';
import { noGlobErrors, pint, testsPass } from '../../lib/checks.mjs';

export default ({ calls, caseDir, dir, read, sh }) => {
    writeFileSync(join(dir, 'keys.php'), readFileSync(join(caseDir, 'keys.php')));
    const { added, touched } = JSON.parse(sh('php keys.php; rm keys.php').out);
    const [key] = Object.entries(added.en).find(([, text]) => /compare every report with the official source/i.test(text)) ?? [];
    const locales = Object.keys(added);
    const missing = locales.filter((locale) => !added[locale][key]);
    const english = locales.filter((locale) => locale !== 'en' && added[locale][key] === added.en[key]);

    return [
        ['the sentence is in lang/en/ui.php', key],
        ['all 24 languages have it', locales.length === 24 && missing.length === 0, missing.join(', ')],
        ['no language repeats the English', english.length === 0, english.join(', ')],
        ['no other string changed', touched.length === 0, touched.join(', ')],
        ['the form uses it', key && read('resources/views/livewire/rate-report-form.blade.php').includes(`ui.${key}`)],
        testsPass(sh, 'tests/Feature/TranslationCompletenessTest.php tests/Feature/DesignSystemTest.php tests/Feature/RateReportTest.php'),
        pint(sh),
        noGlobErrors(calls),
    ];
};
