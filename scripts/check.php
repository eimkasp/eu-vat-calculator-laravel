<?php

/*
 * Runs the checks that do not need each other side by side, for `composer check`. Every check runs to its end, so one
 * run shows every problem; the exit code is 1 when any of them failed.
 *
 * A check added here must not write a file that another one reads.
 */

use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';

chdir(dirname(__DIR__));

$run = static fn (string ...$command): Process => new Process($command, timeout: null);

// The tests read public/images. The build publishes the same files, and leaves them alone when they are already there.
$images = $run('node', 'scripts/public-images.mjs');

if ($images->run() !== 0) {
    fwrite(STDERR, $images->getOutput().$images->getErrorOutput());
    exit(1);
}

$storybook = 'public/storybook/iframe.html';

// Starting extra processes only pays off when Pint has to read every file, which is once per checkout.
$pint = ['vendor/bin/pint', '--test', ...(is_file('storage/framework/cache/pint.json') ? [] : ['--parallel'])];

$checks = [
    'Style' => $run(PHP_BINARY, ...$pint),
    'Tests' => $run(PHP_BINARY, 'artisan', 'test', '--parallel'),
    'Site build' => $run('npm', 'run', 'build:site'),
    'Storybook' => $run('npm', 'run', 'build:storybook'),
];

$started = microtime(true);
$failed = [];

foreach ($checks as $check) {
    $check->start();
}

echo 'Running side by side: '.implode(', ', array_keys($checks)).PHP_EOL;

while ($checks !== []) {
    usleep(50_000);

    foreach ($checks as $name => $check) {
        if ($check->isRunning()) {
            continue;
        }

        unset($checks[$name]);

        $output = trim($check->getOutput().$check->getErrorOutput());
        $passed = $check->isSuccessful() && ($name !== 'Storybook' || is_file($storybook));
        $seconds = number_format(microtime(true) - $started, 1);

        if (! $passed) {
            $failed[] = $name;
        }

        echo PHP_EOL.($passed ? "✓ {$name} passed" : "✗ {$name} FAILED (exit code {$check->getExitCode()})")." after {$seconds}s".PHP_EOL;
        echo $passed ? implode(PHP_EOL, array_slice(array_filter(explode(PHP_EOL, $output), 'trim'), -3)) : $output;
        echo PHP_EOL;
    }
}

echo PHP_EOL.($failed === [] ? 'All checks passed.' : 'Failed: '.implode(', ', $failed).'. The output is above.').PHP_EOL;

exit($failed === [] ? 0 : 1);
