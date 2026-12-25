import { changed, noGlobErrors } from '../../lib/checks.mjs';

export default ({ answer, calls, sh }) => {
    const count = (dir, name) => Number(sh(`grep -rlE 'Country::formatRate\\(' ${dir} --include='${name}' | wc -l`).out);
    const php = count('app', '*.php');
    const expected = `PHP: ${php}, Blade: ${count('resources/views', '*.blade.php')}`;

    return [
        ['the counts are right', answer.replace(/[*`]/g, '').includes(expected), `expected ${expected}\ngot ${answer.slice(-200)}`],
        noGlobErrors(calls),
        ['nothing changed', changed(sh).length === 0],
    ];
};
