<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Exceptions\InvalidRequest;
use SensitiveParameter;

final readonly class Signer
{
    /**
     * @throws InvalidRequest when name, email and phone are all empty
     */
    public function __construct(
        #[SensitiveParameter]
        public ?string $name = null,
        #[SensitiveParameter]
        public ?string $email = null,
        #[SensitiveParameter]
        public ?string $phone = null,            // E.164
        #[SensitiveParameter]
        public ?string $cpf = null,
        public Role $role = Role::Sign,
        public ?DeliveryChannel $channel = null, // inferred by the driver
        public ?int $order = null,               // 1-based; equal values sign in parallel
    ) {
        if (trim($name.$email.$phone) === '') {
            throw new InvalidRequest(
                'A signer needs a name, an email or a phone.',
                ['signer' => ['Give a name, an email or a phone.']],
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'name' => Mask::of($this->name),
            'email' => Mask::of($this->email),
            'phone' => Mask::of($this->phone),
            'cpf' => Mask::of($this->cpf),
            'role' => $this->role,
            'channel' => $this->channel,
            'order' => $this->order,
        ];
    }
}
