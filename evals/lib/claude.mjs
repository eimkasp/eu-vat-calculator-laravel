// One headless Claude Code run inside a throwaway copy.
import { spawn } from 'node:child_process';
import { createWriteStream, globSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { cleanEnv, PRIVATE } from './workspace.mjs';

export class Halt extends Error {}

function settings({ root }) {
    return {
        sandbox: {
            enabled: true,
            failIfUnavailable: true,
            autoAllowBashIfSandboxed: true,
            allowUnsandboxedCommands: false,
            excludedCommands: [],
            network: { allowedDomains: [], allowLocalBinding: true },
            filesystem: { allowWrite: [root], denyRead: PRIVATE },
        },
    };
}

export async function runClaude({ space, prompt, model, effort, tools, minutes, stopAtUsage, systemPrompt }) {
    const args = [
        '-p', '--output-format', 'stream-json', '--verbose', '--model', model, '--effort', effort,
        // The user's own CLAUDE.md, skills, plugins, hooks and MCP servers stay out; the copy's AGENTS.md and .claude load.
        '--setting-sources', 'project', '--strict-mcp-config', '--no-chrome', '--no-session-persistence',
        '--tools', tools.join(','), '--allowedTools', tools.filter((tool) => ['Bash', 'Skill'].includes(tool)).join(','),
        '--permission-mode', 'acceptEdits', '--permission-prompts', 'none',
        '--settings', JSON.stringify(settings(space)),
        ...(systemPrompt ? ['--append-system-prompt', readFileSync(systemPrompt, 'utf8')] : []),
    ];
    const env = cleanEnv(space.tmp, { CLAUDE_CODE_DISABLE_AUTO_MEMORY: '1', ENABLE_CLAUDEAI_MCP_SERVERS: 'false', DISABLE_AUTOUPDATER: '1' });
    const child = spawn('claude', args, { cwd: space.dir, env, detached: true, stdio: ['pipe', 'pipe', 'pipe'] });
    const stop = () => { try { process.kill(-child.pid, 'SIGTERM'); } catch { /* already gone */ } };
    process.once('exit', stop);

    const log = createWriteStream(join(space.root, 'transcript.jsonl'));
    const skills = globSync('.claude/skills/*/SKILL.md', { cwd: space.dir }).map((path) => basename(dirname(path)));
    const events = [];
    let halt = null;
    let timedOut = false;
    let stderr = '';
    const timer = setTimeout(() => { timedOut = true; stop(); }, minutes * 60_000);

    child.stdin.end(prompt);
    child.stderr.on('data', (data) => { stderr += data; });

    let rest = '';
    child.stdout.setEncoding('utf8');
    child.stdout.on('data', (data) => {
        log.write(data);
        const lines = (rest + data).split('\n');
        rest = lines.pop();
        for (const line of lines.filter(Boolean)) {
            const event = JSON.parse(line);
            events.push(event);
            halt ??= problemWith(event, { tools, stopAtUsage, skills });
            if (halt) stop();
        }
    });

    await new Promise((done) => child.on('close', done));
    clearTimeout(timer);
    process.off('exit', stop);
    stop();
    log.end();
    if (halt) throw new Halt(halt);

    const result = events.findLast((event) => event.type === 'result');
    if (!result && !timedOut) throw new Halt(`Claude stopped without a result: ${stderr.slice(-400)}`);
    if (result?.is_error && /limit|credit|log ?in|authenticat|overloaded/i.test(result.result ?? '')) throw new Halt(result.result);
    writeFileSync(join(space.root, 'answer.md'), result?.result ?? '');

    return { ...digest(events), answer: result?.result ?? '', timedOut, seconds: Math.round((result?.duration_ms ?? minutes * 60_000) / 1000), tokens: result?.usage?.output_tokens ?? 0, listPrice: result?.total_cost_usd ?? 0 };
}

/** Stops a run that would be billed elsewhere, could reach more than it should, or does not have the tooling under test. */
function problemWith(event, { tools, stopAtUsage, skills }) {
    if (event.type === 'rate_limit_event') {
        const { status, utilization = 0, rateLimitType } = event.rate_limit_info ?? {};

        return status === 'rejected' || utilization >= stopAtUsage ? `Usage is at ${Math.round(utilization * 100)}% of the ${rateLimitType} limit (stopAtUsage in config.json).` : null;
    }
    if (event.type !== 'system' || event.subtype !== 'init') return null;
    if (event.apiKeySource && event.apiKeySource !== 'none') return `This run would be billed to an API key (${event.apiKeySource}), not the subscription.`;
    if (!event.sandbox_enabled) return 'The Bash sandbox is off.';
    if (event.mcp_servers?.length) return `MCP servers are connected: ${event.mcp_servers.map((server) => server.name).join(', ')}`;
    const extra = event.tools.filter((tool) => !tools.includes(tool));
    if (extra.length) return `Unexpected tools: ${extra.join(', ')}`;
    const missing = skills.filter((skill) => !event.skills.includes(skill));

    return missing.length ? `Project skills did not load: ${missing.join(', ')}` : null;
}

function digest(events) {
    const calls = [];
    const open = new Map();
    for (const event of events) {
        for (const block of Array.isArray(event.message?.content) ? event.message.content : []) {
            if (block.type === 'tool_use') {
                const call = { tool: block.name, input: block.input, command: block.input.command ?? '', output: '', failed: false };
                open.set(block.id, call);
                calls.push(call);
            }
            if (block.type === 'tool_result' && open.has(block.tool_use_id)) {
                const text = Array.isArray(block.content) ? block.content.map((part) => part.text ?? '').join('\n') : block.content ?? '';
                Object.assign(open.get(block.tool_use_id), { output: text.replace(/\x1b\[[0-9;]*m/g, ''), failed: Boolean(block.is_error) });
            }
        }
    }

    return { calls };
}
