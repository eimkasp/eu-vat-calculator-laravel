#!/usr/bin/env node
// Runs the agent evals. See evals/README.md.
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { Halt, runClaude } from './lib/claude.mjs';
import { confined, parseVariant, template, work, workspace } from './lib/workspace.mjs';

const root = import.meta.dirname;
const config = JSON.parse(readFileSync(join(root, 'config.json'), 'utf8'));
const { values: options, positionals } = parseArgs({
    allowPositionals: true,
    options: {
        runs: { type: 'string', default: '3' }, jobs: { type: 'string', default: '1' }, variant: { type: 'string', multiple: true, default: ['.'] },
        model: { type: 'string', default: config.model }, effort: { type: 'string', default: config.effort },
        tuned: { type: 'boolean' }, 'held-back': { type: 'boolean' }, list: { type: 'boolean' }, check: { type: 'boolean' }, keep: { type: 'boolean' }, help: { type: 'boolean', short: 'h' },
    },
});

if (options.help) {
    console.log(readFileSync(join(root, 'README.md'), 'utf8').split('## Run')[1].split('\n## ')[0].trim());
    process.exit(0);
}
if (process.platform !== 'darwin') throw new Error('The evals rely on macOS: cp -c clones, sandbox-exec and zsh.');

// Everything is read up front, so editing a case during a run does not change it halfway.
const all = await Promise.all(readdirSync(join(root, 'cases')).sort().map(async (name) => {
    const dir = join(root, 'cases', name);
    const { default: grade } = await import(join(dir, 'grade.mjs'));

    return { name, dir, grade, ...JSON.parse(readFileSync(join(dir, 'case.json'), 'utf8')), prompt: readFileSync(join(dir, 'prompt.md'), 'utf8').trim() };
}));
const unknown = positionals.filter((name) => !all.some((item) => item.name === name));
if (unknown.length) throw new Error(`Unknown case: ${unknown.join(', ')}`);
const cases = all.filter((item) => (positionals.length === 0 || positionals.includes(item.name)) && !(options.tuned && item.heldBack) && !(options['held-back'] && !item.heldBack));

if (options.list) {
    for (const item of cases) console.log(`${item.name.padEnd(22)} ${item.heldBack ? 'held back' : 'tuned    '}  ${item.tests}`);
    process.exit(0);
}

const variants = options.variant.map(parseVariant);
const stamp = new Date().toISOString().slice(0, 19).replace(/[-:]/g, '').replace('T', '-');
const queue = Array.from({ length: options.check ? 1 : Number(options.runs) }, (_, run) => cases.flatMap((item) => variants.map((variant, v) => ({ item, variant, v, run: run + 1 })))).flat();
const results = [];
let halted = null;
// Leaving through exit() stops the agents too.
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) process.once(signal, () => process.exit(1));

for (const base of new Set(cases.map((item) => item.base ?? config.base))) template(base);

function save() {
    mkdirSync(join(root, 'results'), { recursive: true });
    writeFileSync(join(root, 'results', `${stamp}.json`), JSON.stringify({ model: options.model, effort: options.effort, halted, results }, null, 2));
}

async function prepare({ item, variant, name }) {
    const setup = join(item.dir, 'setup.sh');

    return workspace({ base: item.base ?? config.base, tooling: config.tooling, variant, setup: existsSync(setup) ? setup : null, name: `${stamp}-${name}` });
}

async function graded({ item, space, outcome }) {
    const read = (path) => (existsSync(join(space.dir, path)) ? readFileSync(join(space.dir, path), 'utf8') : '');
    const checks = await item.grade({ ...outcome, sh: confined(space), read, dir: space.dir, caseDir: item.dir });
    // The transcript and answer stay; the 300 MB copy goes.
    if (!options.keep) rmSync(space.dir, { recursive: true, force: true });

    return checks.map(([name, ok, detail = '']) => ({ name, ok: Boolean(ok), detail: ok ? '' : String(detail).trim().slice(-600) }));
}

function report(heading, checks) {
    console.log(heading);
    for (const check of checks.filter((entry) => !entry.ok)) console.log(`      ✗ ${check.name}${check.detail ? `\n        ${check.detail.split('\n').slice(-6).join('\n        ')}` : ''}`);
}

/** No model: the untouched start must fail and the case's own solution must pass, or the grader is wrong. */
async function checkCase({ item, variant, v }) {
    const start = await graded({ item, space: await prepare({ item, variant, name: `${item.name}-v${v + 1}-start` }), outcome: { calls: [], answer: '' } });
    const space = await prepare({ item, variant, name: `${item.name}-v${v + 1}-solution` });
    const solved = confined(space)(`set -euo pipefail; source "${join(item.dir, 'solution.sh')}"`, {}, item.dir);
    const checks = await graded({ item, space, outcome: { calls: [], answer: solved.out } });
    if (!solved.ok) checks.push({ name: 'solution.sh runs', ok: false, detail: solved.all });
    const passed = checks.every((check) => check.ok) && start.some((check) => !check.ok);
    if (start.every((check) => check.ok)) checks.push({ name: 'the untouched start fails', ok: false, detail: '' });
    results.push({ case: item.name, variant: variant.label, passed, calls: 0, seconds: 0 });
    report(`${passed ? 'ok   ' : 'WRONG'} ${item.name}`, checks);
}

async function runCase({ item, variant, v, run }) {
    const space = await prepare({ item, variant, name: `${item.name}-v${v + 1}-${run}` });
    const { calls, answer, ...metrics } = await runClaude({ space, prompt: item.prompt, model: options.model, effort: options.effort, tools: config.tools, minutes: item.minutes ?? config.minutes, stopAtUsage: config.stopAtUsage, systemPrompt: variant.systemPrompt });
    const checks = [...await graded({ item, space, outcome: { calls, answer } }), { name: 'finished in time', ok: !metrics.timedOut, detail: '' }];
    const passed = checks.every((check) => check.ok);
    results.push({ case: item.name, variant: variant.label, run, passed, checks, calls: calls.length, failedCalls: calls.filter((call) => call.failed).length, ...metrics, folder: space.root });
    save();
    report(`${passed ? 'pass' : 'FAIL'}  ${item.name}  [${variant.label}] run ${run}  ${calls.length} calls, ${metrics.seconds}s`, checks);
}

await Promise.all(Array.from({ length: Math.max(1, Number(options.jobs)) }, async () => {
    while (queue.length && !halted) {
        const job = queue.shift();
        try {
            await (options.check ? checkCase(job) : runCase(job));
        } catch (error) {
            if (!(error instanceof Halt)) throw error;
            halted = error.message;
        }
    }
}));

const median = (numbers) => numbers.sort((a, b) => a - b)[Math.floor(numbers.length / 2)] ?? 0;
const cell = (rows) => (rows.length ? `${rows.filter((row) => row.passed).length}/${rows.length} · ${median(rows.map((row) => row.calls))} calls · ${median(rows.map((row) => row.seconds))}s` : '–');
const table = [
    `| Case | ${variants.map((variant) => variant.label).join(' | ')} |`, `|---|${variants.map(() => '---|').join('')}`,
    ...cases.map((item) => `| ${item.name}${item.heldBack ? ' (held back)' : ''} | ${variants.map((variant) => cell(results.filter((row) => row.case === item.name && row.variant === variant.label))).join(' | ')} |`),
].join('\n');

if (options.check) process.exit(results.every((row) => row.passed) ? 0 : 1);

save();
console.log(`\nPasses/runs, then the median tool calls and time (${options.model}, ${options.effort} effort)\n\n${table}\n\nTranscripts: ${join(work, 'runs')}/${stamp}-*`);
if (halted) {
    console.error(`\nStopped early, unfinished runs are not counted: ${halted}`);
    process.exit(2);
}
