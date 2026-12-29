<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Facades;

use ElePHPant\ESignature\ESignatureManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \ElePHPant\ESignature\Contracts\Driver connection(?string $name = null)
 * @method static \ElePHPant\ESignature\Contracts\Driver build(array<string, mixed> $config, string $name = 'on-demand')
 * @method static \ElePHPant\ESignature\ESignatureManager extend(string $driver, \Closure $factory)
 * @method static void validate(\ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\Submission submit(\ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\Submission resume(\ElePHPant\ESignature\Data\Submission $submission, \ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\RemoteRequest find(\ElePHPant\ESignature\Data\RequestReference $reference)
 * @method static string download(\ElePHPant\ESignature\Data\RequestReference $reference, \ElePHPant\ESignature\Enums\Artifact $artifact)
 *
 * @see ESignatureManager
 */
final class ESignature extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ESignatureManager::class;
    }
}
