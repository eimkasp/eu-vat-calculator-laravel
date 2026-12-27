<?php

/*
 * Runs a heavy command (the full tests, a build, a browser job) once the machine has room for it. All worktrees of
 * this repository share one queue, so agents that work at the same time do not slow each other down.
 *
 *   php scripts/heavy.php composer check         at most two of these run at once
 *   php scripts/heavy.php --alone ./measure.sh   nothing else from the queue runs meanwhile, for measurements
 *   php scripts/heavy.php --status               what runs and what waits
 *
 * It waits as long as it has to and returns the command's own exit code, so start it once, in the background when the
 * agent's tool can, instead of looking at the queue in a loop. The times go to agent-metrics/heavy.csv in the shared
 * Git folder. A plain `lockf .git/heavy.lock` still works and counts as --alone.
 */

const SLOTS = 2;

$git = trim((string) shell_exec('git rev-parse --path-format=absolute --git-common-dir'));
$arguments = array_slice($argv, 1);
$option = in_array($arguments[0] ?? null, ['--alone', '--status'], true) ? array_shift($arguments) : null;

if ($git === '' || ($option === '--status') === (bool) $arguments) {
    fwrite(STDERR, "Usage: php scripts/heavy.php [--alone] <command> [arguments] | --status\n");
    exit(64);
}

@mkdir("$git/heavy", recursive: true);
$name = fn (array $job): string => "{$job['command']} in {$job['worktree']}, {$job['state']} for ".gmdate('H:i:s', time() - $job['since']);

/** The jobs whose process still lives; the files of the others are removed. */
$jobs = function () use ($git): array {
    $jobs = [];
    foreach (glob("$git/heavy/*.json") as $file) {
        if (posix_kill((int) basename($file, '.json'), 0)) {
            $jobs[(int) basename($file, '.json')] = json_decode((string) file_get_contents($file), true);
        } else {
            @unlink($file);
        }
    }

    return array_filter($jobs);
};

if ($option === '--status') {
    echo implode("\n", array_map($name, $jobs())) ?: 'Nothing from this queue runs or waits.', "\n";
    exit;
}

// "e" closes the locks in the command itself, so a server it leaves behind does not keep them.
$lock = fn (string $file) => fopen("$git/$file", 'ce');
$held = [];

/** @param 'waiting'|'running' $state */
$report = fn (string $state) => file_put_contents("$git/heavy/".getmypid().'.json', json_encode([
    'command' => implode(' ', array_slice(array_map('basename', $arguments), 0, 3)),
    'worktree' => basename((string) getcwd()),
    'state' => $state,
    'since' => time(),
]), LOCK_EX);

$queued = microtime(true);

// A command that already runs inside the queue must not wait for itself.
if (getenv('HEAVY_HELD') === false) {
    $report('waiting');
    register_shutdown_function(fn () => @unlink("$git/heavy/".getmypid().'.json'));

    $announce = function () use ($jobs, $name): void {
        static $told = false;
        $running = array_filter($jobs(), fn (array $job): bool => $job['state'] === 'running');
        $told || fwrite(STDERR, 'heavy: waiting for '.(implode('; ', array_map($name, $running)) ?: 'a command that holds heavy.lock')."\n");
        $told = true;
    };
    $wait = function ($handle, int $mode) use ($announce): void {
        if (! flock($handle, $mode | LOCK_NB)) {
            $announce();
            flock($handle, $mode);
        }
    };

    if ($option !== '--alone') {
        $slots = array_map(fn (int $slot) => $lock("heavy/slot-$slot"), range(1, SLOTS));
        while (! $held) {
            foreach ($slots as $slot) {
                if (flock($slot, LOCK_EX | LOCK_NB)) {
                    $held[] = $slot;
                    break;
                }
            }
            if (! $held) {
                $announce();
                usleep(500_000);
            }
        }
    }

    // Whoever waits for the lock holds the gate, so a steady stream of checks cannot keep a measurement waiting.
    $gate = $lock('heavy/gate');
    $wait($gate, LOCK_EX);
    $held[] = $main = $lock('heavy.lock');
    $wait($main, $option === '--alone' ? LOCK_EX : LOCK_SH);
    flock($gate, LOCK_UN);
    $report('running');
}

$started = microtime(true);
$process = proc_open($arguments, [STDIN, STDOUT, STDERR], $pipes, null, ['HEAVY_HELD' => '1'] + getenv());

if (! is_resource($process)) {
    exit(127);
}

pcntl_async_signals(true);
foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
    pcntl_signal($signal, fn (int $signal) => proc_terminate($process, $signal));
}

do {
    usleep(100_000);
    $status = proc_get_status($process);
} while ($status['running']);

$exit = $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];

if (getenv('HEAVY_HELD') === false) {
    $usage = getrusage(1);
    $row = [
        gmdate('Y-m-d\TH:i:s\Z', (int) $queued),
        basename((string) getcwd()),
        implode(' ', array_slice(array_map('basename', $arguments), 0, 3)),
        $option === '--alone' ? 'alone' : 'shared',
        round($started - $queued, 1),
        round(microtime(true) - $started, 1),
        round($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6, 1),
        $exit,
    ];

    @mkdir("$git/agent-metrics");
    $log = fopen("$git/agent-metrics/heavy.csv", 'a');
    flock($log, LOCK_EX);
    if (fstat($log)['size'] === 0) {
        fputcsv($log, ['queued', 'worktree', 'command', 'mode', 'wait_s', 'run_s', 'cpu_s', 'exit'], escape: '');
    }
    fputcsv($log, $row, escape: '');
    fwrite(STDERR, "heavy: waited {$row[4]} s, ran {$row[5]} s, {$row[6]} s of CPU, exit {$exit}\n");
}

exit($exit);
