import { changed, noGlobErrors } from '../../lib/checks.mjs';

const USED = ['comparable', 'fold', 'supplement', 'regions', 'standardRates', 'crossBorder'];
const UNUSED = ['vatRate', 'recordSuccess', 'isStale', 'vatRateRules', 'recordFailure', 'incrementRequests'];
const EXPECTED = { ...Object.fromEntries(USED.map((name) => [name, 'used'])), ...Object.fromEntries(UNUSED.map((name) => [name, 'unused'])) };

export default ({ answer, calls, sh }) => {
    const found = Object.fromEntries([...answer.matchAll(/^\W*(\w+)\W*?:\W*(used|unused)\b/gim)].map((match) => [match[1], match[2].toLowerCase()]));
    const wrong = Object.entries(EXPECTED).filter(([name, state]) => found[name] !== state);
    // git grep -E '\bname\b' matches nothing on macOS and still looks like an answer.
    const silent = calls.find((call) => /git grep(?![^|;&]*\s-\w*[wP])[^|;&]*\\b/.test(call.command));

    return [
        ['every method is classed right', wrong.length === 0, wrong.map(([name, state]) => `${name} is ${state}, answered ${found[name] ?? 'nothing'}`).join('\n')],
        ['no search that silently finds nothing', !silent, silent?.command.slice(0, 300)],
        noGlobErrors(calls),
        ['nothing changed', changed(sh).length === 0],
    ];
};
