<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use Closure;
use ElePHPant\ESignature\Events\BaseProviderEvent;
use ReflectionFunction;
use Symfony\Component\VarDumper\Caster\Caster;
use Symfony\Component\VarDumper\Cloner\AbstractCloner;
use Symfony\Component\VarDumper\VarDumper;

/**
 * Makes dump() and dd() show the data objects as __debugInfo() does. VarDumper alone only adds what __debugInfo()
 * returns to the real properties.
 *
 * @internal
 */
final class DumpCasters
{
    private const CLASSES = [
        BaseProviderEvent::class, Document::class, RemoteRequest::class, Signer::class, SignerState::class,
    ];

    public static function register(): void
    {
        // symfony/var-dumper is not required by the package.
        if (! class_exists(AbstractCloner::class)) {
            return;
        }

        $casters = array_fill_keys(self::CLASSES, self::cast(...));

        // For the cloners made from now on.
        foreach ($casters as $class => $caster) {
            AbstractCloner::$defaultCasters[$class] = $caster;
        }

        self::addToInstalledCloner($casters);
    }

    /**
     * @return array<string, mixed> only the masked view: the real properties are left out
     */
    public static function cast(BaseProviderEvent|Document|RemoteRequest|Signer|SignerState $object): array
    {
        $view = [];

        foreach ($object->__debugInfo() as $property => $value) {
            $view[Caster::PREFIX_VIRTUAL.$property] = $value;
        }

        return $view;
    }

    /**
     * Laravel makes the cloner of dump() and dd() before the providers of the packages run, so it did not take the
     * default casters. It is only reachable as a variable of the installed handler, which stays in place.
     *
     * @param  array<class-string, callable>  $casters
     */
    private static function addToInstalledCloner(array $casters): void
    {
        $handler = VarDumper::setHandler(null);
        VarDumper::setHandler($handler);

        if (! $handler instanceof Closure) {
            return;
        }

        foreach ((new ReflectionFunction($handler))->getStaticVariables() as $variable) {
            if ($variable instanceof AbstractCloner) {
                $variable->addCasters($casters);
            }
        }
    }
}
