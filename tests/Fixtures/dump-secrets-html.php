<?php

declare(strict_types=1);

use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\ESignatureServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\HtmlDumper;

use function Orchestra\Testbench\container;

ini_set('display_errors', 'stderr');

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = container(options: ['load_environment_variables' => false])->createApplication();
$application->make(Kernel::class)->bootstrap();

// What Laravel does on a web request, which a console process cannot be: its HTML cloner exists before the providers
// of the packages.
HtmlDumper::register($application->basePath(), sys_get_temp_dir().'/views');
$application->register(ESignatureServiceProvider::class);

dump(
    new Signer(name: 'Ann Doe', email: 'ann@example.com', phone: '+5511900000000', cpf: '12345678909'),
    Document::fromContents('%PDF-secret-contents', 'contract.pdf'),
);
