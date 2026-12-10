<?php

declare(strict_types=1);

if ($argc !== 2 || !is_readable($argv[1])) {
    fwrite(STDERR, "Usage: php tests/summarize_load_report.php report.jsonl\n");
    exit(2);
}

$stages = 0;
$unexpected = 0;
foreach (new SplFileObject($argv[1]) as $line) {
    $row = json_decode($line, true);
    if (!is_array($row['statuses'] ?? null)) continue;
    $codes = $row['statuses'];
    $ok = (int) ($codes[200] ?? 0);
    $limited = (int) ($codes[429] ?? 0);
    $errors = 0;
    foreach ($codes as $status => $count) {
        if ((int) $status !== 200 && (int) $status !== 429) $errors += (int) $count;
    }
    ++$stages;
    $unexpected += $errors;
    printf("%d workers | 200: %d | 429 expected: %d | unexpected: %d | accepted req/s: %.2f\n",
        (int) ($row['concurrency'] ?? 0), $ok, $limited, $errors, (float) ($row['successful_rps'] ?? 0));
}

if ($stages === 0) {
    fwrite(STDERR, "No benchmark stages were found.\n");
    exit(2);
}

exit($unexpected === 0 ? 0 : 1);
