<?php
// How much of includes/ the unit and golden tests run. Needs the pcov extension; run with: scripts/ci coverage
//   php -d auto_prepend_file=tests/coverage.php tests/run.php    records one run in out/coverage
//   php tests/coverage.php report                                adds the runs up and compares with tests/coverage.json
// The integration, migration and browser tests run in another PHP, so what only they reach does not count here.

$root = dirname(__DIR__) . '/';
$out  = $root . 'out/coverage/';

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    \pcov\start();
    register_shutdown_function(function () use ($root, $out) {
        \pcov\stop();
        $lines = array();
        foreach (\pcov\collect(\pcov\all) as $file => $hits) {
            if (strpos($file, $root . 'includes/') === 0) {
                $lines[substr($file, strlen($root))] = $hits;
            }
        }
        if (!is_dir($out)) mkdir($out, 0777, true);
        file_put_contents($out . basename($_SERVER['SCRIPT_FILENAME']) . '.json', json_encode($lines));
    });
    return;
}

$files = array();
foreach (glob($out . '*.json') as $run) {
    foreach (json_decode(file_get_contents($run), true) as $file => $hits) {
        foreach ($hits as $line => $n) {
            $files[$file][$line] = !empty($files[$file][$line]) || $n > 0;
        }
    }
}
if (!$files) {
    fwrite(STDERR, "No coverage was recorded. Is pcov installed?\n");
    exit(1);
}

$all = array();
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . 'includes', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') $all[] = substr($file->getPathname(), strlen($root));
}
$unloaded = array_values(array_diff($all, array_keys($files)));
sort($unloaded);
ksort($files);
$run = $total = 0;
foreach ($files as $file => $lines) {
    $hit = count(array_filter($lines));
    $run += $hit;
    $total += count($lines);
    printf("%5.1f%%  %4d/%-4d  %s\n", $lines ? 100 * $hit / count($lines) : 100, $hit, count($lines), $file);
}
$percent = floor(1000 * $run / $total) / 10;
printf("\n%.1f%% of the lines in the %d files these tests load. Not loaded at all (%d): %s\n", $percent, count($files), count($unloaded), implode(', ', $unloaded));

// Only ever up: raise the figures in tests/coverage.json when they improve.
$want = json_decode(file_get_contents(__DIR__ . '/coverage.json'), true);
if ($percent < $want['percent'] || count($unloaded) > $want['unloaded']) {
    fwrite(STDERR, "Coverage went down: at least {$want['percent']}% and at most {$want['unloaded']} files not loaded are required.\n");
    exit(1);
}
