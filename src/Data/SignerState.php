<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use DateTimeImmutable;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;

/**
 * A signer as the provider reports it.
 */
final readonly class SignerState
{
    public function __construct(
        public string $id,                 // provider signer id
        public ?string $name,
        public ?string $email,
        public ?Role $role,                // null when the provider value is not known
        public SignerStatus $status,
        public ?string $signingUrl = null, // secret
        public ?DateTimeImmutable $viewedAt = null,
        public ?DateTimeImmutable $signedAt = null,
        public ?DateTimeImmutable $declinedAt = null,
        public ?string $declineReason = null,
    ) {}

    /**
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'name' => Mask::of($this->name),
            'email' => Mask::of($this->email),
            'signingUrl' => Mask::of($this->signingUrl),
            'declineReason' => Mask::of($this->declineReason),
        ] + get_object_vars($this);
    }
}
