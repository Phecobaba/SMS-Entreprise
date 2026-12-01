<?php

declare(strict_types=1);

/**
 * Build a deterministic release manifest without booting Laravel.
 *
 * Usage: php tools/release-manifest.php [project-root]
 */
$rootArgument = $argv[1] ?? dirname(__DIR__);
$root = realpath($rootArgument);

if ($root === false || ! is_dir($root)) {
    fwrite(STDERR, "Project root was not found.\n");
    exit(1);
}

$root = rtrim(str_replace('\\', '/', $root), '/');
$targets = [
    'app',
    'bootstrap',
    'config',
    'database/migrations',
    'database/seeders',
    'resources',
    'routes',
    'public',
    'composer.json',
    'composer.lock',
    'package.json',
];

function releaseManifestExcluded(string $relativePath): bool
{
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    $basename = basename($relativePath);

    if (preg_match('/^\.env(?:\.|$)/', $basename) === 1) {
        return true;
    }

    if (preg_match('#(^|/)database/[^/]*\.sqlite(?:-[^/]*)?$#i', $relativePath) === 1) {
        return true;
    }

    $excludedPrefixes = [
        '.git/',
        'docs/',
        'node_modules/',
        'storage/',
        'tests/',
        'vendor/',
        'public/storage/',
    ];

    foreach ($excludedPrefixes as $prefix) {
        if (strncmp($relativePath, $prefix, strlen($prefix)) === 0) {
            return true;
        }
    }

    return $relativePath === '.git'
        || $relativePath === 'docs'
        || $relativePath === 'node_modules'
        || $relativePath === 'release-manifest.txt'
        || $relativePath === 'storage'
        || $relativePath === 'tests'
        || $relativePath === 'tools/release-manifest.txt'
        || $relativePath === 'vendor'
        || $relativePath === 'public/hot'
        || $relativePath === 'public/storage';
}

/** @param array<string, string> $files */
function addReleaseManifestFile(array &$files, string $root, string $absolutePath): void
{
    if (is_link($absolutePath) || ! is_file($absolutePath)) {
        return;
    }

    $normalised = str_replace('\\', '/', $absolutePath);
    $relative = ltrim(substr($normalised, strlen($root)), '/');

    if ($relative === '' || releaseManifestExcluded($relative)) {
        return;
    }

    $hash = hash_file('sha256', $absolutePath);
    if ($hash === false) {
        fwrite(STDERR, "Could not hash {$relative}.\n");
        exit(1);
    }

    $files[$relative] = $hash;
}

$files = [];

foreach ($targets as $target) {
    $absoluteTarget = $root.'/'.$target;

    if (is_file($absoluteTarget)) {
        addReleaseManifestFile($files, $root, $absoluteTarget);

        continue;
    }

    if (! is_dir($absoluteTarget)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($absoluteTarget, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $item) {
        addReleaseManifestFile($files, $root, $item->getPathname());
    }
}

ksort($files, SORT_STRING);

$lines = [];
foreach ($files as $relative => $hash) {
    $lines[] = $relative."\t".$hash;
}

$contents = $lines === [] ? '' : implode("\n", $lines)."\n";
$manifestPath = $root.'/release-manifest.txt';

if (file_put_contents($manifestPath, $contents, LOCK_EX) === false) {
    fwrite(STDERR, "Could not write release-manifest.txt.\n");
    exit(1);
}

echo 'Files: '.count($files).PHP_EOL;
echo 'Manifest SHA-256: '.hash('sha256', $contents).PHP_EOL;
