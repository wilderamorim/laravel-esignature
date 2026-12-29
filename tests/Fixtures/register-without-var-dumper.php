<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use ElePHPant\ESignature\ESignatureServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Symfony\Component\VarDumper\Cloner\AbstractCloner;

// What PHP reports while loading an old dependency is not the answer of this script.
ini_set('display_errors', 'stderr');

require dirname(__DIR__, 2).'/vendor/autoload.php';

// The package is installed where symfony/var-dumper is not: its classes cannot be loaded.
// Filtering the loader works with an optimized autoloader too, whose class map comes before the PSR-4 prefixes.
foreach (ClassLoader::getRegisteredLoaders() as $loader) {
    $loader->unregister();
    spl_autoload_register(static function (string $class) use ($loader): void {
        if (! str_starts_with($class, 'Symfony\\Component\\VarDumper\\')) {
            $loader->loadClass($class);
        }
    });
}

if (class_exists(AbstractCloner::class, false) || class_exists(AbstractCloner::class)) {
    exit('var-dumper is still there');
}

$application = new Application(sys_get_temp_dir());
$application->instance('config', new Repository);

(new ESignatureServiceProvider($application))->register();

echo 'registered without var-dumper';
