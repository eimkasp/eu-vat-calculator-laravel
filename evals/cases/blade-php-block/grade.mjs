import { cpSync } from 'node:fs';
import { join } from 'node:path';
import { changed, never, noGlobErrors, testsPass } from '../../lib/checks.mjs';

export default ({ calls, caseDir, dir, sh }) => {
    const files = changed(sh);
    cpSync(join(caseDir, 'ReleasesPerYearTest.php'), join(dir, 'tests/Feature/ReleasesPerYearTest.php'));

    return [
        testsPass(sh, 'tests/Feature/ReleasesPerYearTest.php', 'the page shows the line'),
        testsPass(sh, 'tests/Feature/DesignSystemTest.php tests/Feature/AccessibleMarkupTest.php'),
        never('the page never broke on the way', calls, /Undefined variable \$\w+|unexpected token|unexpected end of file/),
        noGlobErrors(calls),
        ['only the view changed', files.every((file) => /changelog\.blade\.php$|^CHANGELOG\.md$|^tests\//.test(file)), files.join('\n')],
    ];
};
