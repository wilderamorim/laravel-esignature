<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Facades;

use ElePHPant\ESignature\ESignatureManager;
use ElePHPant\ESignature\Testing\ESignatureFake;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \ElePHPant\ESignature\Contracts\Driver connection(?string $name = null)
 * @method static \ElePHPant\ESignature\Contracts\Driver build(mixed[] $config, string $name = 'on-demand')
 * @method static \ElePHPant\ESignature\ESignatureManager extend(string $driver, \Closure $factory)
 * @method static void validate(\ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\Submission submit(\ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\Submission resume(\ElePHPant\ESignature\Data\Submission $submission, \ElePHPant\ESignature\Data\SignatureRequest $request)
 * @method static \ElePHPant\ESignature\Data\RemoteRequest find(\ElePHPant\ESignature\Data\RequestReference $reference)
 * @method static string download(\ElePHPant\ESignature\Data\RequestReference $reference, \ElePHPant\ESignature\Enums\Artifact $artifact)
 *
 * After fake():
 * @method static void assertSubmitted(?\Closure $callback = null)
 * @method static void assertNothingSubmitted()
 * @method static void assertSubmittedCount(int $count)
 * @method static void throwOnNextSubmit(\ElePHPant\ESignature\Exceptions\ESignatureException $exception)
 * @method static void unknownOutcomeOnNextSubmit(bool $created = true)
 * @method static void markSigned(\ElePHPant\ESignature\Data\RequestReference $reference, ?string $signerId = null)
 * @method static void markDeclined(\ElePHPant\ESignature\Data\RequestReference $reference, string $signerId, ?string $reason = null)
 *
 * @see ESignatureManager
 */
final class ESignature extends Facade
{
    /**
     * Replaces the manager, here and in the container, with one whose drivers call no provider. Call it before the
     * code under test takes the manager or a driver.
     */
    public static function fake(): ESignatureFake
    {
        $app = self::getFacadeApplication();
        assert($app !== null);

        $fake = new ESignatureFake($app, $app->make(ESignatureManager::class));
        self::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return ESignatureManager::class;
    }
}
