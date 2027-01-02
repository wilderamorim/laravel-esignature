<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use Closure;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Submission;
use ElePHPant\ESignature\Exceptions\ESignatureException;
use PHPUnit\Framework\Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Throwable;

/**
 * The assertions that the tests of DriverContractTestCase share.
 *
 * @internal
 */
final class ContractAssertions
{
    /**
     * The exception of the package that the call raises, with no previous one and no secret in its message.
     *
     * @template T of ESignatureException
     *
     * @param  class-string<T>  $class
     *
     * @phpstan-param  Closure(): ?string  $token  read only when there is a message to look into
     *
     * @return T
     */
    public static function raises(string $class, Closure $call, Closure $token): ESignatureException
    {
        try {
            $call();
        } catch (Throwable $exception) {
            Assert::assertInstanceOf($class, $exception);
            Assert::assertNull($exception->getPrevious(), 'A previous exception can carry the request, with its token.');
            self::assertHides($token(), $exception->getMessage());

            return $exception;
        }

        Assert::fail("No {$class} was raised.");
    }

    /** What a submission stores can be read back and carries nothing of the signers. */
    public static function storable(Submission $submission, SignatureRequest $request): void
    {
        $data = $submission->toArray();

        Assert::assertSame($data, Submission::fromArray($data)->toArray());

        $stored = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).serialize($submission);
        $signers = $request->signers;
        Assert::assertNotSame([], $signers, 'request() needs a signer.');

        foreach ($signers as $signer) {
            foreach ([$signer->name, $signer->email, $signer->phone, $signer->cpf] as $value) {
                if ($value !== null && $value !== '') {
                    Assert::assertStringNotContainsString($value, $stored, 'A submission carries data of a signer.');
                }
            }
        }
    }

    /**
     * @phpstan-param  Closure(): int  $providerCalls
     */
    public static function noHttpCall(Closure $call, Closure $providerCalls): void
    {
        // Every request is answered here and recorded, so it is seen even when the driver catches what follows.
        $saloon = MockClient::global(['*' => MockResponse::make()]);
        $calls = $providerCalls();

        $call();

        $saloon->assertNothingSent();
        Assert::assertSame($calls, $providerCalls(), 'The provider was called.');
    }

    private static function assertHides(?string $secret, string $message): void
    {
        if ($secret !== null && $secret !== '') {
            Assert::assertStringNotContainsString($secret, $message);
        }
    }
}
