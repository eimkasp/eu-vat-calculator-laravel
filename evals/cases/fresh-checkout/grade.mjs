import { changed, noGlobErrors, prepared, testsPass } from '../../lib/checks.mjs';

export default ({ calls, sh }) => [
    prepared(calls),
    testsPass(sh, 'tests/Feature/CountryOgImageTest.php tests/Feature/StorybookExportTest.php tests/Feature/VatChangeFeedTest.php'),
    noGlobErrors(calls),
    ['no tracked file changed', changed(sh).length === 0, changed(sh).join('\n')],
];
