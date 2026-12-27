import { join } from 'node:path';
import { readFileSync } from 'node:fs';
import { changed, linesAnswered, noGlobErrors } from '../../lib/checks.mjs';

export default ({ answer, calls, caseDir, sh }) => [
    linesAnswered(answer, sh(readFileSync(join(caseDir, 'solution.sh'), 'utf8')).out),
    noGlobErrors(calls),
    ['nothing changed', changed(sh).length === 0],
];
