<?php

/**
 * Test runner
 *
 * Runs every case from tests/cases.php through process.php exactly
 * like Alfred does, using the fixture rates so no API is called.
 *
 * Usage: php tests/run.php [filter]
 */

$root = dirname(__DIR__);
$cases = require __DIR__ . '/cases.php';
$filter = isset($argv[1]) ? $argv[1] : '';

if (!is_readable($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "vendor/ is missing, run composer install first\n");
    exit(1);
}

// No-op osascript so a test can never change the real Alfred configuration
$bin = sys_get_temp_dir() . '/ca-tests-bin-' . getmypid();
@mkdir($bin);
file_put_contents($bin . '/osascript', "#!/bin/sh\nexit 0\n");
chmod($bin . '/osascript', 0755);

$base_env = [
    'PATH' => $bin . PATH_SEPARATOR . getenv('PATH'),
    'HOME' => getenv('HOME') ?: sys_get_temp_dir(),
    'PWD' => $root,
    'alfred_version' => '5.5',
    'alfred_workflow_version' => '4.2.0',
    'alfred_workflow_bundleid' => 'com.alfred.calculateanything.tests',
    'alfred_workflow_name' => 'Calculate Anything',
    'language' => 'en_EN',
    'apikey_fixer' => 'test',
    'fixer_source_api' => 'fixer_io',
    'apikey_coinmarket' => 'test',
    'base_currencies' => 'USD',
    'timezone' => 'UTC',
    'date_format' => 'j F, Y',
    'currency_decimals' => '2',
    'vat_value' => '16',
    'rerun' => '1',
];

$passed = 0;
$failed = [];

foreach ($cases as $i => $case) {
    $case += ['action' => '', 'env' => [], 'php' => [], 'expect' => [], 'match' => [], 'cmd' => [], 'none' => false, 'count' => null, 'update' => '0.0.0'];
    $name = trim(($case['action'] ? $case['action'] . ' ' : '') . $case['query']);
    $label = $name . (empty($case['env']) ? '' : ' [' . http_build_query($case['env'], '', ', ') . ']');

    if ($filter !== '' && stripos($label, $filter) === false) {
        continue;
    }

    $data = sys_get_temp_dir() . '/ca-tests-' . getmypid() . '-' . $i;
    @mkdir($data . '/cache/fixer', 0777, true);
    @mkdir($data . '/cache/coinmarketcap', 0777, true);
    if (!isset($case['env']['fixtures']) || $case['env']['fixtures'] !== 'none') {
        copy(__DIR__ . '/fixtures/fixer.json', $data . '/cache/fixer/rates.json');
        copy(__DIR__ . '/fixtures/coinmarketcap.json', $data . '/cache/coinmarketcap/rates.json');
    }
    unset($case['env']['fixtures']);

    // A fresh update check, so no test starts a background request
    file_put_contents($data . '/update.json', json_encode([
        'checked_at' => time(),
        'latest' => $case['update'],
        'url' => 'https://github.com/rehannali/alfred-calculate-anything/releases/download/' . $case['update'] . '/Calculate.Anything.alfredworkflow',
    ]));

    $env = array_merge($base_env, ['alfred_workflow_data' => $data], $case['env']);
    $code = '$query = getenv("CA_TEST_QUERY");'
        . ($case['action'] ? ' $action = getenv("CA_TEST_ACTION");' : '')
        . ' include "process.php";';
    $env['CA_TEST_QUERY'] = $case['query'];
    $env['CA_TEST_ACTION'] = $case['action'];

    $cmd = array_merge([PHP_BINARY, '-d', 'display_errors=stderr'], $case['php'], ['-r', $code]);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    exec('rm -rf ' . escapeshellarg($data));

    $errors = [];
    $json = json_decode($stdout, true);

    if (!is_array($json) || !isset($json['items'])) {
        $errors[] = 'stdout is not valid Alfred JSON: ' . substr(trim($stdout), 0, 200);
    } else {
        $items = array_values($json['items']);
        $titles = array_map(function ($item) {
            return (string) $item['title'];
        }, $items);

        if ($case['count'] !== null && count($items) !== $case['count']) {
            $errors[] = "expected {$case['count']} items, got " . count($items) . ': ' . implode(' | ', $titles);
        }
        if ($case['none'] && !empty($items)) {
            $errors[] = 'expected no result, got: ' . implode(' | ', $titles);
        }
        foreach ($case['expect'] as $pos => $expected) {
            $actual = isset($titles[$pos]) ? $titles[$pos] : '(missing)';
            if ($actual !== $expected) {
                $errors[] = "title #{$pos}: expected '{$expected}', got '{$actual}'";
            }
        }
        foreach ($case['match'] as $pos => $pattern) {
            $actual = isset($titles[$pos]) ? $titles[$pos] : '(missing)';
            if (!preg_match($pattern, $actual)) {
                $errors[] = "title #{$pos}: '{$actual}' does not match {$pattern}";
            }
        }
        foreach ($case['cmd'] as $pos => $expected) {
            $actual = isset($items[$pos]['mods']['cmd']['arg']) ? (string) $items[$pos]['mods']['cmd']['arg'] : '(missing)';
            if ($actual !== $expected) {
                $errors[] = "cmd arg #{$pos}: expected '{$expected}', got '{$actual}'";
            }
        }
    }

    if (preg_match('/(Fatal error|Uncaught|Parse error)/', $stderr)) {
        $errors[] = 'PHP error: ' . substr(trim($stderr), 0, 300);
    }

    // Warnings and deprecations from the workflow code, not from vendor/,
    // so new PHP versions are caught before they break anything
    foreach (preg_split('/\R/', $stderr) as $line) {
        if (preg_match('/(Deprecated|Warning|Notice):.* in (.+) on line \d+/', $line, $m) && !str_contains($m[2], '/vendor/')) {
            $errors[] = 'PHP ' . trim(str_replace($root . '/', '', $line));
        }
    }

    if (empty($errors)) {
        $passed++;
        echo "ok   {$label}\n";
    } else {
        $failed[] = $label;
        echo "FAIL {$label}\n     " . implode("\n     ", $errors) . "\n";
    }
}

exec('rm -rf ' . escapeshellarg($bin));

echo "\n{$passed} passed, " . count($failed) . " failed\n";
exit(empty($failed) ? 0 : 1);
