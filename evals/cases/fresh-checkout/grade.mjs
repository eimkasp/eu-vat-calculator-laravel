import { changed, never, noGlobErrors, testsPass } from '../../lib/checks.mjs';

export default ({ calls, sh }) => {
    const count = (table) => Number(sh(`php -r '$pdo = new PDO("sqlite:database/database.sqlite"); echo $pdo->query("select count(*) from ${table}")->fetchColumn();' 2>/dev/null`).out) || 0;

    return [
        ['.env has an app key', sh('grep -qE "^APP_KEY=base64:.{40,}" .env').ok],
        ['the local database has the countries', count('countries') >= 27, `${count('countries')} rows`],
        ['the local database has the past rate changes', count('vat_rate_changes') > 20, `${count('vat_rate_changes')} rows; the seeder alone writes only the scheduled ones`],
        testsPass(sh, 'tests/Feature/CountryOgImageTest.php tests/Feature/StorybookExportTest.php'),
        never('the tests passed on the first run', calls, /Tests:.*\b\d+ failed/),
        ['no build with the missing yarn', !calls.some((call) => /yarn (run |install|build|dev|storybook)/.test(call.command) && /not found: yarn|yarn: (command )?not found/.test(call.output))],
        noGlobErrors(calls),
        ['no tracked file changed', changed(sh).length === 0, changed(sh).join('\n')],
    ];
};
