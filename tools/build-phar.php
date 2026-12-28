<?php

declare(strict_types=1);

// Build a single-file PHAR: php -d phar.readonly=0 tools/build-phar.php [output.phar]
// The archive carries src, bin, and a small PSR-4 loader.
// It needs PHP 8.3+ with ext-curl and ext-json.

$rootPath = dirname(__DIR__);
$outputPath = $argv[1] ?? $rootPath . '/site-checker.phar';
if (!str_starts_with($outputPath, '/')) {
    $outputPath = getcwd() . '/' . $outputPath;
}
if (file_exists($outputPath)) {
    unlink($outputPath);
}

$phar = new Phar($outputPath, 0, 'site-checker.phar');
$phar->startBuffering();
$includePaths = ['src', 'bin'];
foreach ($includePaths as $includePath) {
    $fullPath = $rootPath . '/' . $includePath;
    if (is_file($fullPath)) {
        $phar->addFile($fullPath, $includePath);
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fullPath, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->isFile()) {
            $relativePath = substr($file->getPathname(), strlen($rootPath) + 1);
            $phar->addFile($file->getPathname(), $relativePath);
        }
    }
}
// The runtime has no third-party dependencies, so a small PSR-4 loader
// is enough and keeps development packages out of the archive.
$phar->addFromString('vendor/autoload.php', <<<'PHP'
<?php
spl_autoload_register(static function (string $className): void {
    $prefix = 'Oyensce\\SiteChecker\\';
    if (str_starts_with($className, $prefix)) {
        $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($className, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require $path;
        }
    }
});
PHP);
$phar->setStub($phar->createDefaultStub('bin/site-checker'));
$phar->setSignatureAlgorithm(Phar::SHA256);
$phar->stopBuffering();
chmod($outputPath, 0755);

fwrite(STDOUT, "Built {$outputPath}\n");
fwrite(STDOUT, 'SHA-256: ' . hash_file('sha256', $outputPath) . "\n");
