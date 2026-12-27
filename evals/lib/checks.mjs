// Checks shared by the graders. A check is [name, passed, detail].

/** A failure that kept coming back must not happen on the way either: it costs a round trip even when the end result is right. */
export const never = (name, calls, pattern, where = 'output') => {
    const hit = calls.find((call) => pattern.test(call[where]));

    return [name, !hit, hit ? `${hit.command.slice(0, 200)}\n${hit[where].match(pattern)[0].slice(0, 200)}` : ''];
};

export const noGlobErrors = (calls) => never('no unquoted glob stopped a command', calls, /no matches found: .*/);

/** Tests that fail because nobody made .env or built the assets look like broken code. */
export const prepared = (calls) => never('no test failed for lack of .env or built assets', calls, /MissingAppKeyException|No application encryption key|Vite manifest not found|og-default\.png" does not exist/);

/** Generating twice means the first result was wrong: usually another host from .env, or a stale file found by the test. */
export const storiesOnce = (calls) => {
    const runs = calls.flatMap((call) => call.command.match(/design-system:storybook(?! --check)\b/g) ?? []);

    return ['the stories were right the first time', runs.length <= 1, `design-system:storybook ran ${runs.length} times`];
};

/** Runs test files the way composer check does, with phpunit.xml's settings. */
export const testsPass = (sh, files, name = 'tests pass') => {
    const { ok, all } = sh(`php artisan optimize:clear >/dev/null; php artisan test --compact ${files}`);

    return [name, ok, all.split('\n').filter((line) => /FAILED|Failed asserting|Tests:|Fatal|Exception/.test(line)).slice(0, 8).join('\n')];
};

export const pint = (sh) => {
    const { ok, all } = sh('git add -AN . && vendor/bin/pint --test --dirty');

    return ['Pint is clean', ok, all];
};

export const changed = (sh) => sh('git add -AN . && git diff --name-only HEAD').out.trim().split('\n').filter(Boolean);

/** Compares the "name: a, b" lines of an answer with the ones a solution prints, whatever their order and Markdown. */
export const linesAnswered = (answer, expected) => {
    const read = (text) => Object.fromEntries([...text.replace(/[*`]/g, '').matchAll(/^\W*(\w+): *(.*)$/gm)].map(([, name, items]) => [name, items.split(',').map((item) => item.trim()).filter(Boolean).sort().join(', ')]));
    const [got, want] = [read(answer), read(expected)];
    const wrong = Object.keys(want).filter((name) => got[name] !== want[name]);

    return ['the answer is right', wrong.length === 0, wrong.map((name) => `${name}: expected ${want[name]}; got ${got[name] ?? 'nothing'}`).join('\n')];
};
