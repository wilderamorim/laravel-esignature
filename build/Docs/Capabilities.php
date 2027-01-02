<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Build\Docs;

use ElePHPant\ESignature\Contracts\Capabilities\CancelsRequests;
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Drivers\Autentique\AutentiqueDriver;
use ElePHPant\ESignature\Drivers\D4Sign\D4SignDriver;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * The capability matrix of the documentation: what every driver does, from the methods of Driver, and what only some
 * do, from the capability interfaces, against the classes of the drivers of the package.
 */
final readonly class Capabilities
{
    private const SOURCE = __DIR__.'/../../src';

    /** The label of each operation and capability, in English and in Portuguese. One without a label fails. */
    private const LABELS = [
        'validate' => ['Validate a request', 'Validar um pedido'],
        'submit' => ['Send a document for signature', 'Enviar um documento para assinatura'],
        'resume' => ['Resume an unanswered submission', 'Retomar um envio sem resposta'],
        'find' => ['Read the state of a request', 'Consultar o estado de um pedido'],
        'download' => ['Download the files', 'Baixar os arquivos'],
        CancelsRequests::class => ['Cancel a request (`CancelsRequests`)', 'Cancelar um pedido (`CancelsRequests`)'],
        ReceivesWebhooks::class => ['Receive webhooks (`ReceivesWebhooks`)', 'Receber webhooks (`ReceivesWebhooks`)'],
    ];

    /**
     * @param  array<string, class-string<Driver>>  $drivers  by the name of the provider
     */
    public function __construct(private array $drivers = ['Autentique' => AutentiqueDriver::class, 'D4Sign' => D4SignDriver::class]) {}

    public function markdown(string $language): string
    {
        [$position, $header, $yes, $no] = $language === 'pt'
            ? [1, 'Operação', 'Sim', 'Não']
            : [0, 'Operation', 'Yes', 'No'];
        $rows = [
            '| '.implode(' | ', [$header, ...array_keys($this->drivers)]).' |',
            '|'.str_repeat('---|', count($this->drivers) + 1),
        ];

        foreach ($this->features() as $feature => $interface) {
            $label = self::LABELS[$feature][$position]
                ?? throw new RuntimeException('Give '.$feature.' a label in '.self::class.'.');
            $cells = array_map(
                static fn (string $driver): string => is_a($driver, $interface, true) ? $yes : $no,
                array_values($this->drivers),
            );
            $rows[] = '| '.implode(' | ', [$label, ...$cells]).' |';
        }

        return implode("\n", $rows)."\n";
    }

    /**
     * The interface each row asks a driver for.
     *
     * @return array<string, class-string>
     */
    private function features(): array
    {
        $features = [];

        foreach ((new ReflectionClass(Driver::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            // The name of the connection is not an operation of the provider.
            if ($method->name !== 'connection') {
                $features[$method->name] = Driver::class;
            }
        }

        foreach (glob(self::SOURCE.'/Contracts/Capabilities/*.php') ?: [] as $file) {
            /** @var class-string $interface */
            $interface = 'ElePHPant\ESignature\Contracts\Capabilities\\'.basename($file, '.php');
            $features[$interface] = $interface;
        }

        return $features;
    }
}
