<?php

$tests = glob(__DIR__ . '/*-test.php') ?: [];
$performance = __DIR__ . '/performance-regression.php';
if (is_file($performance)) {
   $tests[] = $performance;
}
sort($tests);

$failed = [];
foreach ($tests as $test) {
   echo "== " . basename($test) . " ==\n";
   $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
   passthru($command, $exitCode);
   if ($exitCode !== 0) {
      $failed[] = basename($test);
   }
   echo "\n";
}

if ($failed) {
   fwrite(STDERR, "FAILED: " . implode(', ', $failed) . "\n");
   exit(1);
}

echo "ALL TEST SUITES OK\n";
