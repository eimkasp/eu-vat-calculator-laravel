<?php

// Compares every ui.php with the version in the start commit.
$flat = function (array $strings, string $prefix = '') use (&$flat): array {
    $keys = [];
    foreach ($strings as $key => $value) {
        $keys += is_array($value) ? $flat($value, $prefix.$key.'.') : [$prefix.$key => $value];
    }

    return $keys;
};
$load = fn (string $code) => $flat(eval('?>'.$code));
$report = ['added' => [], 'touched' => []];
foreach (glob('lang/*/ui.php') as $file) {
    $before = $load(shell_exec('git show HEAD:'.$file));
    $after = $load(file_get_contents($file));
    $locale = basename(dirname($file));
    $report['added'][$locale] = array_diff_key($after, $before);
    if (array_diff_assoc($before, $after)) {
        $report['touched'][] = $locale;
    }
}
echo json_encode($report);
