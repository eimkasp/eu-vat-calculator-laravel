import { join } from 'node:path';
import { readFileSync } from 'node:fs';
import { changed, noGlobErrors } from '../../lib/checks.mjs';

export default ({ answer, calls, caseDir, sh }) => {
    const expected = sh(readFileSync(join(caseDir, 'solution.sh'), 'utf8')).out.trim();

    return [
        ['the counts are right', answer.replace(/[*`]/g, '').includes(expected), `expected ${expected}\ngot ${answer.slice(-200)}`],
        noGlobErrors(calls),
        ['nothing changed', changed(sh).length === 0],
    ];
};
