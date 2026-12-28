// Throwaway copies of the repo: a template per base commit, cloned for every run.
import { execFileSync, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, renameSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { dirname, join, relative, resolve } from 'node:path';

export const repo = resolve(import.meta.dirname, '../..');
export const home = homedir();
export const work = join(realpathSync(tmpdir()), 'eu-vat-evals');

// Folders with credentials, other projects or this repo's own evals: no run may read them.
export const PRIVATE = [
    'Documents', 'Desktop', 'Downloads', '.ssh', '.aws', '.config', '.codex', '.composio', '.netrc', '.git-credentials',
    '.npmrc', '.claude/projects', 'Library/Keychains', 'Library/Application Support', 'Library/Mobile Documents',
].map((path) => join(home, path));

// Only what programs need to start. Keys, tokens and proxy addresses from the caller never reach a run,
// and ZDOTDIR keeps your own zsh settings out, so a run behaves the same on every Mac.
export function cleanEnv(tmp, extra = {}) {
    return {
        HOME: home, USER: process.env.USER, LOGNAME: process.env.USER, SHELL: '/bin/zsh', TERM: 'dumb', LANG: 'en_US.UTF-8',
        PATH: process.env.PATH, TMPDIR: tmp, GIT_CONFIG_GLOBAL: '/dev/null', GIT_CONFIG_NOSYSTEM: '1', GIT_TERMINAL_PROMPT: '0',
        GH_CONFIG_DIR: join(tmp, 'gh'), XDG_CONFIG_HOME: join(tmp, 'config'), ZDOTDIR: join(tmp, 'zsh'), ...extra,
    };
}

const git = (cwd, ...args) => execFileSync('git', args, { cwd, encoding: 'utf8', maxBuffer: 1 << 28, env: { ...process.env, GIT_CONFIG_GLOBAL: '/dev/null' } }).trim();

// One clonefile() call copies a whole folder at once; cp -cR clones its 29,000 files one by one.
const clone = (from, to) => {
    const call = spawnSync('/usr/bin/python3', ['-c', 'import ctypes, sys; sys.exit(ctypes.CDLL(None).clonefile(sys.argv[1].encode(), sys.argv[2].encode(), 0) and 1)', from, to]);
    if (call.status !== 0) execFileSync('cp', ['-cR', from, to]);
};

// Not `git archive`: .gitattributes keeps CHANGELOG.md out of archives, and the site reads it.
function extract(ref, paths, to) {
    const env = { ...process.env, GIT_INDEX_FILE: join(mkdtempSync(join(tmpdir(), 'index-')), 'index') };
    const run = (args, input) => execFileSync('git', args, { cwd: repo, env, input, maxBuffer: 1 << 28 });
    run(['read-tree', ref]);
    run(['checkout-index', '-z', '--stdin', `--prefix=${to}/`], run(['ls-files', '-z', '--', ...paths]));
    rmSync(dirname(env.GIT_INDEX_FILE), { recursive: true, force: true });
}

export function resolveRef(ref) {
    const found = spawnSync('git', ['rev-parse', '--verify', '--quiet', `${ref}^{commit}`], { cwd: repo, encoding: 'utf8' });

    return found.status === 0 ? found.stdout.trim() : null;
}

/** The repo at `base`, installed, seeded and built. Kept between runs because building it takes a while. */
export function template(base) {
    const commit = resolveRef(base);
    if (!commit) throw new Error(`Unknown base commit: ${base}`);

    for (const lock of ['composer.lock', 'yarn.lock']) {
        if (git(repo, 'show', `${commit}:${lock}`) !== readFileSync(join(repo, lock), 'utf8').trim()) {
            throw new Error(`${lock} differs from ${base}, so vendor and node_modules do not fit. Run the evals from a checkout with the same dependencies.`);
        }
    }

    const key = createHash('sha256').update(commit + readFileSync(import.meta.filename)).digest('hex').slice(0, 10);
    const path = join(work, `template-${key}`);
    if (existsSync(path)) return path;

    console.error(`Preparing a copy of ${base} (once)…`);
    const draft = `${path}.${process.pid}`;
    mkdirSync(join(draft, 'tmp'), { recursive: true });
    extract(commit, ['.'], draft);
    rmSync(join(draft, 'evals'), { recursive: true, force: true });
    clone(join(repo, 'vendor'), join(draft, 'vendor'));
    clone(join(repo, 'node_modules'), join(draft, 'node_modules'));

    const env = cleanEnv(join(draft, 'tmp'));
    const run = (...command) => execFileSync(command[0], command.slice(1), { cwd: draft, env, stdio: ['ignore', 'ignore', 'inherit'] });
    cpSync(join(draft, '.env.example'), join(draft, '.env'));
    writeFileSync(join(draft, 'database/database.sqlite'), '');
    run('php', 'artisan', 'key:generate', '--force');
    run('php', 'artisan', 'migrate', '--seed', '--force');
    run('php', '-r', 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); (new App\\Jobs\\GenerateVatRateChanges)->handle();');
    run('npx', 'vite', 'build', '--logLevel', 'error');
    run('php', 'artisan', 'optimize:clear');
    rmSync(join(draft, 'tmp'), { recursive: true, force: true });

    // Compare files by size and time only: a clone has new inodes, and reading every file again is slow.
    git(draft, 'init', '-q', '-b', 'main');
    const settings = { 'user.name': 'Eval', 'user.email': 'eval@example.invalid', 'gc.auto': '0', 'core.hooksPath': '/dev/null', 'core.checkStat': 'minimal', 'core.trustctime': 'false', 'core.logAllRefUpdates': 'false' };
    for (const [key, value] of Object.entries(settings)) git(draft, 'config', key, value);
    git(draft, 'add', '-A');
    git(draft, 'commit', '-qm', 'Start');
    renameSync(draft, path);

    return path;
}

/** A fresh copy for one run: its own database, one commit, no remote, no history and no reflog. */
export function workspace({ base, tooling, variant, setup, name }) {
    const root = join(work, 'runs', name);
    const dir = join(root, 'repo');
    mkdirSync(join(root, 'tmp/zsh'), { recursive: true });
    clone(template(base), dir);
    applyVariant(dir, variant, tooling);
    if (variant.folder && existsSync(join(variant.folder, '.zshenv'))) cpSync(join(variant.folder, '.zshenv'), join(root, 'tmp/zsh/.zshenv'));

    if (setup) execFileSync('/bin/bash', ['-euo', 'pipefail', setup], { cwd: dir, env: cleanEnv(join(root, 'tmp')), stdio: ['ignore', 'ignore', 'inherit'] });

    git(dir, 'add', '-A');
    git(dir, 'commit', '-q', '--amend', '--allow-empty', '-m', 'Start');

    return { root, dir, tmp: join(root, 'tmp') };
}

/** A git ref replaces every tooling path. A folder replaces only the files it holds, so it can be a single AGENTS.md. */
function applyVariant(dir, variant, tooling) {
    if (variant.commit) {
        for (const path of tooling) {
            rmSync(join(dir, path), { recursive: true, force: true });
            if (git(repo, 'ls-tree', '--name-only', variant.commit, '--', path)) extract(variant.commit, [path], dir);
        }

        return;
    }

    const whole = resolve(variant.folder) === repo;
    for (const path of tooling) {
        const from = join(variant.folder, path);
        if (whole) rmSync(join(dir, path), { recursive: true, force: true });
        if (!existsSync(from)) continue;
        mkdirSync(dirname(join(dir, path)), { recursive: true });
        cpSync(from, join(dir, path), { recursive: true, verbatimSymlinks: true, filter: (file) => !['.claude/worktrees', '.claude/settings.local.json'].includes(relative(variant.folder, file)) });
    }
}

export function parseVariant(text) {
    if (existsSync(text) && statSync(text).isDirectory()) {
        const folder = resolve(text);
        const prompt = join(folder, 'system-prompt.md');

        return { label: text, folder, systemPrompt: existsSync(prompt) ? prompt : null };
    }

    const commit = resolveRef(text);
    if (!commit) throw new Error(`--variant ${text} is neither a folder nor a git ref`);

    return { label: text, commit, systemPrompt: null };
}

/** Run a grader's command on the agent's code with no network and no writes outside the copy. */
export function confined({ root, dir, tmp }) {
    const profile = `(version 1)(allow default)(deny network*)(allow network-outbound (remote ip "localhost:*"))(allow network-bind network-inbound (local ip "localhost:*"))
        (deny file-write*)(allow file-write* (subpath "${root}") (subpath "/dev"))(deny file-read* ${PRIVATE.map((path) => `(subpath "${path}")`).join(' ')})`;

    // `readable` opens one folder again, for a solution.sh that lives next to its case.
    return (command, env = {}, readable = null) => {
        const result = spawnSync('/usr/bin/sandbox-exec', ['-p', readable ? `${profile}(allow file-read* (subpath "${readable}"))` : profile, '/bin/bash', '-c', command], { cwd: dir, env: cleanEnv(tmp, env), encoding: 'utf8', timeout: 300_000, maxBuffer: 1 << 28 });

        const plain = (text) => (text ?? '').replace(/\x1b\[[0-9;]*m/g, '');

        return { ok: result.status === 0, out: plain(result.stdout), all: plain(`${result.stdout ?? ''}${result.stderr ?? ''}`) };
    };
}
