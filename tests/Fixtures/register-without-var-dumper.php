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
foreach (ClassLoader::getRegisteredLoaders() as $loader) {
    $loader->setPsr4('Symfony\\Component\\VarDumper\\', []);
}

if (class_exists(AbstractCloner::class, false) || class_exists(AbstractCloner::class)) {
    exit('var-dumper is still there');
}

$application = new Application(sys_get_temp_dir());
$application->instance('config', new Repository);

(new ESignatureServiceProvider($application))->register();

echo 'registered without var-dumper';
