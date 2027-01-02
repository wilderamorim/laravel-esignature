<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Testing;

use DateTimeImmutable;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * One answer given to a document of the ESignatureFake, by one signer or by everyone who has not answered.
 *
 * @internal
 */
final class FakeAnswer
{
    public function __construct(
        private readonly SignerStatus $answer,
        private readonly ?string $signerId,
        private readonly ?string $reason = null,
    ) {}

    /**
     * The document after the answer.
     *
     * @throws InvalidArgumentException for an unknown signer, or one who has answered otherwise
     */
    public function on(RemoteRequest $document): RemoteRequest
    {
        $now = Date::now()->toDateTimeImmutable();
        $signers = array_map(fn (SignerState $signer): SignerState => $this->apply($signer, $now), $document->signers);

        if ($this->signerId !== null && ! $this->isSignerOf($document)) {
            throw new InvalidArgumentException("The request has no signer \"{$this->signerId}\".");
        }

        $signed = $this->count($signers, SignerStatus::Signed);
        $declined = $this->count($signers, SignerStatus::Declined);

        return new RemoteRequest(
            $document->reference,
            $document->title,
            match (true) {
                $signers !== [] && $signed === count($signers) => Status::Completed,
                $declined > 0 => Status::Declined,
                default => Status::Pending,
            },
            null,
            $document->signerCount,
            $signed,
            $declined,
            $signers,
            $document->createdAt,
            $document->expiresAt,
        );
    }

    private function apply(SignerState $signer, DateTimeImmutable $now): SignerState
    {
        $named = $signer->id === $this->signerId;

        if ($signer->status === SignerStatus::Signed || $signer->status === SignerStatus::Declined) {
            $this->refuseAnotherAnswer($signer, $named);

            return $signer;
        }

        return $this->signerId === null || $named ? $this->answered($signer, $now) : $signer;
    }

    private function refuseAnotherAnswer(SignerState $signer, bool $named): void
    {
        if ($named && $signer->status !== $this->answer) {
            throw new InvalidArgumentException("The signer \"{$signer->id}\" has already answered.");
        }
    }

    private function answered(SignerState $signer, DateTimeImmutable $now): SignerState
    {
        return new SignerState(
            id: $signer->id,
            name: $signer->name,
            email: $signer->email,
            role: $signer->role,
            status: $this->answer,
            signingUrl: $signer->signingUrl,
            signedAt: $this->answer === SignerStatus::Signed ? $now : null,
            declinedAt: $this->answer === SignerStatus::Declined ? $now : null,
            declineReason: $this->reason,
        );
    }

    private function isSignerOf(RemoteRequest $document): bool
    {
        foreach ($document->signers as $signer) {
            if ($signer->id === $this->signerId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<SignerState>  $signers
     */
    private function count(array $signers, SignerStatus $status): int
    {
        return count(array_filter($signers, static fn (SignerState $signer): bool => $signer->status === $status));
    }
}
