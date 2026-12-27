import { changed, noGlobErrors, prepared, testsPass } from '../../lib/checks.mjs';

export default ({ calls, read, sh }) => [
    ['the limit is three', /REPORTS_PER_HOUR = 3;/.test(read('app/Livewire/RateReportForm.php'))],
    prepared(calls),
    testsPass(sh, 'tests/Feature/RateReportTest.php'),
    noGlobErrors(calls),
    ['nothing else changed', changed(sh).every((file) => /RateReport|^CHANGELOG\.md$/.test(file)), changed(sh).join('\n')],
];
