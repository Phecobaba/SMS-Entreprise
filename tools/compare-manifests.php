<?php

declare(strict_types=1);

/**
 * Compare two release manifests.
 *
 * Usage: php tools/compare-manifests.php A B
 */
if ($argc !== 3) {
    fwrite(STDERR, "Usage: php tools/compare-manifests.php A B\n");
    exit(2);
}

/** @return array<string, string> */
function readReleaseManifest(string $path): array
{
    if (! is_file($path) || ! is_readable($path)) {
        fwrite(STDERR, "Cannot read manifest: {$path}\n");
        exit(2);
    }

    $entries = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        fwrite(STDERR, "Cannot read manifest: {$path}\n");
        exit(2);
    }

    foreach ($lines as $lineNumber => $line) {
        $parts = explode("\t", $line, 2);
        if (count($parts) !== 2 || $parts[0] === '' || preg_match('/^[a-f0-9]{64}$/i', $parts[1]) !== 1) {
            $number = $lineNumber + 1;
            fwrite(STDERR, "Invalid manifest line {$number} in {$path}.\n");
            exit(2);
        }

        if (isset($entries[$parts[0]])) {
            fwrite(STDERR, "Duplicate path {$parts[0]} in {$path}.\n");
            exit(2);
        }

        $entries[$parts[0]] = strtolower($parts[1]);
    }

    ksort($entries, SORT_STRING);

    return $entries;
}

/** @param list<string> $paths */
function printManifestGroup(string $heading, array $paths): void
{
    echo $heading.' ('.count($paths).')'.PHP_EOL;
    foreach ($paths as $path) {
        echo '  '.$path.PHP_EOL;
    }
}

$a = readReleaseManifest($argv[1]);
$b = readReleaseManifest($argv[2]);

$onlyA = array_values(array_diff(array_keys($a), array_keys($b)));
$onlyB = array_values(array_diff(array_keys($b), array_keys($a)));
$different = [];

foreach (array_intersect(array_keys($a), array_keys($b)) as $path) {
    if ($a[$path] !== $b[$path]) {
        $different[] = $path;
    }
}

sort($onlyA, SORT_STRING);
sort($onlyB, SORT_STRING);
sort($different, SORT_STRING);

printManifestGroup('Only in A', $onlyA);
printManifestGroup('Only in B', $onlyB);
printManifestGroup('Different', $different);

$differenceCount = count($onlyA) + count($onlyB) + count($different);
echo $differenceCount === 0 ? 'IDENTICAL'.PHP_EOL : "DIFFERENT ({$differenceCount})".PHP_EOL;

exit($differenceCount === 0 ? 0 : 1);
