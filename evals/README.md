# Agent evals

Small tasks that coding agents kept getting wrong in this repository, with a grader each. Use them to test a change to `AGENTS.md`, a skill or a script before trusting it.

## Run

```bash
node evals/run.mjs --list                             # the cases
node evals/run.mjs --check                            # no model: every grader fails the start and passes solution.sh
node evals/run.mjs styleguide-example --runs 1        # one case, once
node evals/run.mjs --runs 3 --jobs 3                  # everything, three times
node evals/run.mjs --variant main --variant .         # compare main's tooling with this working copy
node evals/run.mjs --tuned                            # leave the held-back cases out (--held-back runs only those)
```

Each line shows whether a run passed and which check failed; the table at the end shows passes per case, the median number of tool calls and the median time. `--model` and `--effort` override `config.json`. Transcripts stay in the temporary folder the runner prints; `--keep` keeps the copy the agent worked in too. Every number also goes to `evals/results/`, which git ignores.

It needs macOS, an installed checkout (`vendor`, `node_modules`) and Claude Code signed in to a Claude subscription.

## Variants

A variant is the tooling under test: the paths listed under `tooling` in `config.json`. The code of the task never changes with it.

- A git ref (`--variant main`, `--variant 5a2b3d9`) takes those paths as they were there.
- A folder replaces only the files it holds, so a folder with one `AGENTS.md` is enough. A `system-prompt.md` in it is added to the system prompt, and a `.zshenv` sets up the shell.
- `.` is this working copy, with uncommitted changes. It is the default.

## Cases

`cases/<name>/` holds:

| File | What it is |
|---|---|
| `case.json` | What it tests; optional `base` (commit), `minutes` and `heldBack` |
| `prompt.md` | The task, as someone would ask it |
| `setup.sh` | Optional: changes the prepared copy before the agent starts |
| `grade.mjs` | Returns the checks: `[name, passed, detail]`. The run passes when all of them do |
| `solution.sh` | A known-good solution, so `--check` can prove the grader |

Every copy starts from `base` with its own `.env`, a seeded SQLite database and built assets. Checks look at the result first. Some also look for the old failure on the way, because it costs a round trip even when the end result is right.

Held-back cases repeat a failure in another shape. Do not tune against them: if only the tuned cases improve, the change is overfitted.

To add a case, copy a folder, write the task from scratch (never paste from a real session) and run `--check` on it. Then run it with the tooling that caused the failure (`--variant <old commit>`). Keep it only if it fails there, and let it check its own failure, not every slip on the way.

## What a run can reach

Each run gets a throwaway clone with one commit and no remote. Claude Code loads the copy's `AGENTS.md` and `.claude`, and none of your own instructions, skills, plugins, hooks, memory, MCP servers or zsh settings. Shell commands run in Claude Code's sandbox: no network or local ports, no writes outside the copy, and no reading of `~/Documents`, SSH keys, GitHub or other credentials. That sandbox opens the temporary folder that all Claude Code sessions share (`/tmp/claude-<uid>`), so the runner closes everything in it again and gives the run a `TMPDIR` of its own. Keep both when you change `lib/claude.mjs`: an agent that tidied up `$TMPDIR` once deleted the scratch files of every open session. The environment is built from scratch, so no API key reaches the run, and the runner stops when a run would be billed to one. It also stops at a usage limit and does not count unfinished runs. Graders run the agent's code in a sandbox of their own.
