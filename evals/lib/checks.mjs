// Checks shared by the graders. A check is [name, passed, detail].

/** A failure that kept coming back must not happen on the way either: it costs a round trip even when the end result is right. */
export const never = (name, calls, pattern, where = 'output') => {
    const hit = calls.find((call) => pattern.test(call[where]));

    return [name, !hit, hit ? `${hit.command.slice(0, 200)}\n${hit[where].match(pattern)[0].slice(0, 200)}` : ''];
};

export const noGlobErrors = (calls) => never('no unquoted glob stopped a command', calls, /no matches found: .*/);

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
