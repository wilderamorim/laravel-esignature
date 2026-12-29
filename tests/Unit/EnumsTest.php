<?php

declare(strict_types=1);

use ElePHPant\ESignature\Enums\Artifact;
use ElePHPant\ESignature\Enums\DeliveryChannel;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use ElePHPant\ESignature\Enums\Status;
use ElePHPant\ESignature\Enums\Trust;

test('an enum has exactly these cases', function (string $enum, array $values): void {
    /** @var class-string<BackedEnum> $enum */
    expect(array_column($enum::cases(), 'value'))->toBe($values);
})->with([
    [Status::class, ['draft', 'processing', 'pending', 'completed', 'partially_completed', 'declined', 'canceled', 'expired', 'unknown']],
    [SignerStatus::class, ['pending', 'viewed', 'signed', 'declined', 'unknown']],
    [Role::class, ['sign', 'approve', 'recognize', 'witness', 'acknowledge_receipt']],
    [DeliveryChannel::class, ['email', 'whatsapp', 'sms', 'link']],
    [Artifact::class, ['original', 'signed']],
    [Trust::class, ['payload', 'document_only', 'shared_secret', 'unverified']],
]);

test('the types left out of this version do not exist', function (string $name): void {
    foreach (['Data', 'Enums', 'Exceptions', 'Contracts', 'Contracts\Capabilities'] as $namespace) {
        $type = "ElePHPant\\ESignature\\{$namespace}\\{$name}";

        expect(class_exists($type) || interface_exists($type) || enum_exists($type))->toBeFalse($type);
    }
})->with(['AuthFactor', 'IdentityCheck', 'SigningMethod', 'SigningLink', 'PartialSubmission']);
