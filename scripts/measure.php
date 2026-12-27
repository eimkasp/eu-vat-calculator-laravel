<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;

/*
 * Measures what a page or a command costs, in CPU instructions. Other work on the machine changes how long something
 * takes, but hardly how many instructions it needs, so this gives the same answer on a busy machine: it needs no lock
 * and no quiet moment, and several agents can measure at the same time.
 *
 *   php scripts/measure.php /vat-calculator/germany                      one warm GET request of a page or an API address
 *   php scripts/measure.php --against=../other-worktree /vat-calculator  the same page in this and in another checkout
 *   php scripts/measure.php --runs=9 php artisan sitemap:generate        a command
 *
 * Each figure is the middle one of the runs, which alternate between the checkouts. A difference smaller than the spread can
 * be chance. A checkout uses its own .env and database, so give both the same data. Instructions are counted on macOS
 * only and leave out processes that a command starts itself; the CPU time includes those, but moves with the load.
 */

const WARM_REQUESTS = 10;

/** The CPU instructions this process has used so far; 0 where the system does not say. */
function instructions(): int
{
    static $system = null;

    if (PHP_OS_FAMILY !== 'Darwin' || ! extension_loaded('ffi')) {
        return 0;
    }

    // struct rusage_info_v4 of <libproc.h>: a 16-byte id, then 64-bit numbers. The 30th is ri_instructions.
    $system ??= FFI::cdef('typedef struct { uint8_t id[16]; uint64_t numbers[64]; } usage; int proc_pid_rusage(int pid, int flavor, usage *buffer);');
    $usage = $system->new('usage');
    $system->proc_pid_rusage(getmypid(), 4, FFI::addr($usage));

    return $usage->numbers[29];
}

function cpu(int $who = 0): float
{
    $usage = getrusage($who);

    return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
}

/** @param  list<float|int>  $values */
function middle(array $values): float
{
    sort($values);

    return $values[intdiv(count($values), 2)];
}

/** Answers a path in one process, the way public/index.php does, and prints the figures of the warm requests as JSON. */
function answer(string $path): void
{
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    $queries = 0;
    $app->make('events')->listen(QueryExecuted::class, function () use (&$queries): void {
        $queries++;
    });

    $figures = [];

    // The first two requests also load classes and fill caches.
    for ($i = -2; $i < WARM_REQUESTS; $i++) {
        [$queries, $instructions, $cpu] = [0, instructions(), cpu()];
        $request = Request::create($app->make('config')->get('app.url').$path);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $app->forgetScopedInstances();
        $figures[max($i, -1)] = ['queries' => $queries, 'instructions' => instructions() - $instructions, 'cpu' => cpu() - $cpu];

        if ($response->getStatusCode() !== 200) {
            fwrite(STDERR, "{$path} answered with status {$response->getStatusCode()}.\n");
            exit(1);
        }
    }

    unset($figures[-1]);
    echo json_encode(array_map(fn (string $figure): float => middle(array_column($figures, $figure)), ['queries' => 'queries', 'instructions' => 'instructions', 'cpu' => 'cpu']));
}

/**
 * @param  list<string>  $command
 * @return array{instructions: float, cpu: float, output: string}
 */
function run(array $command, string $directory): array
{
    $report = tempnam(sys_get_temp_dir(), 'measure');
    $output = tempnam(sys_get_temp_dir(), 'measure');
    $mac = PHP_OS_FAMILY === 'Darwin';
    $cpu = cpu(1);

    $exit = proc_close(proc_open(
        [...($mac ? ['/usr/bin/time', '-l', '-o', $report] : []), ...$command],
        [['file', '/dev/null', 'r'], ['file', $output, 'w'], ['file', $output, 'a']],
        $pipes,
        $directory,
    ));

    $cpu = cpu(1) - $cpu;
    $text = (string) file_get_contents($output);
    preg_match('/(\d+)\s+instructions retired/', (string) file_get_contents($report), $instructions);
    array_map('unlink', [$report, $output]);

    if ($exit !== 0) {
        fwrite(STDERR, implode(' ', $command)." failed in {$directory} (exit code {$exit}):\n{$text}\n");
        exit(1);
    }

    return ['instructions' => (float) ($instructions[1] ?? 0), 'cpu' => $cpu, 'output' => $text];
}

$arguments = array_slice($argv, 1);

if (($arguments[0] ?? '') === '--answer') {
    answer($arguments[1]);
    exit;
}

$options = ['runs' => 3, 'against' => null];
while (preg_match('/^--(runs|against)=(.+)$/', $arguments[0] ?? '', $match)) {
    $options[$match[1]] = $match[2];
    array_shift($arguments);
}

$checkouts = array_map('realpath', array_filter(['.', $options['against']]));

if ($arguments === [] || (int) $options['runs'] < 1 || in_array(false, $checkouts, true)) {
    fwrite(STDERR, "Usage: php scripts/measure.php [--runs=3] [--against=<checkout>] </path | command [arguments]>\n");
    exit(64);
}

// A path that is also a file is a command.
$path = count($arguments) === 1 && str_starts_with($arguments[0], '/') && ! is_file($arguments[0]) ? $arguments[0] : null;
$command = $path === null ? $arguments : [PHP_BINARY, '-d', 'memory_limit=1G', __FILE__, '--answer', $path];
$figures = [];

for ($run = 0; $run < (int) $options['runs']; $run++) {
    foreach ($run % 2 ? array_reverse($checkouts) : $checkouts as $checkout) {
        $total = run($command, $checkout);
        if ($path !== null) {
            $total = json_decode(strrchr($total['output'], '{'), true);
            $figures[$checkout]['queries'][] = $total['queries'];
        }
        if ($total['instructions'] > 0) {
            $figures[$checkout]['million instructions'][] = $total['instructions'] / 1e6;
        }
        $figures[$checkout]['ms of CPU'][] = $total['cpu'] * 1000;
    }
}

echo $path === null ? implode(' ', $arguments) : "{$path}, one warm request", ", middle of {$options['runs']} runs\n";

foreach ($checkouts as $checkout) {
    echo '  ', str_pad(basename($checkout), 32);
    foreach ($figures[$checkout] as $figure => $values) {
        $middle = middle($values);
        $spread = $middle > 0 ? round((max($values) - min($values)) / $middle * 100, 1) : 0;
        echo $figure === 'queries' ? "{$middle} queries   " : number_format($middle, $middle < 100 ? 1 : 0)." {$figure} (spread {$spread}%)   ";
    }
    echo "\n";
}

if (count($checkouts) === 2) {
    [$here, $there] = array_map(fn (string $checkout): float => middle($figures[$checkout]['million instructions'] ?? $figures[$checkout]['ms of CPU']), $checkouts);
    printf("  This checkout needs %.0f%% of what %s needs.\n", $here / $there * 100, basename($checkouts[1]));
}
