<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\D4Sign;

use DateTimeImmutable;
use DateTimeInterface;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;

/**
 * Turns a document of the API into a RemoteRequest. It never fails on a value of an unexpected type.
 *
 * @internal
 */
final class ResponseMapper
{
    /** By the "type" of a signer. */
    private const ROLES = [
        1 => Role::Sign,
        2 => Role::Approve,
        3 => Role::Recognize,
        5 => Role::Witness,
        7 => Role::AcknowledgeReceipt,
    ];

    /**
     * @param  array<mixed>  $document  with a non-empty string "uuidDoc"
     */
    public function map(array $document, string $connection): RemoteRequest
    {
        // "list" is null in a document without signers.
        $rows = is_array($document['list'] ?? null) ? array_values(array_filter($document['list'], is_array(...))) : [];
        $signers = array_map($this->signer(...), $rows);
        $statusId = $document['statusId'] ?? null;

        return new RemoteRequest(
            new RequestReference($connection, $this->text($document['uuidDoc'] ?? null) ?? ''),
            $this->title($document['nameDoc'] ?? null),
            DocumentStatus::of($statusId),
            is_int($statusId) ? (string) $statusId : $this->text($statusId),
            count($signers),
            count(array_filter($signers, static fn (SignerState $signer): bool => $signer->status === SignerStatus::Signed)),
            0, // A refusal cancels the document.
            $signers,
            null, // The answer has no date of creation or deadline.
            null,
            $document,
        );
    }

    /** The name of the file that was sent, with its dots turned into spaces: "Contract pdf". */
    private function title(mixed $name): ?string
    {
        $name = $this->text($name) ?? '';

        return $this->text(str_ends_with($name, ' pdf') ? substr($name, 0, -4) : $name);
    }

    /**
     * @param  array<mixed>  $row
     */
    private function signer(array $row): SignerState
    {
        $info = is_array($row['sign_info'] ?? null) ? $row['sign_info'] : [];
        $signed = in_array($row['signed'] ?? null, ['1', 1], true);

        return new SignerState(
            id: $this->text($row['key_signer'] ?? null) ?? '',
            name: $this->text($row['user_name'] ?? null),
            email: $this->text($row['email'] ?? null),
            role: $this->role($row['type'] ?? null),
            status: $signed ? SignerStatus::Signed : SignerStatus::Pending,
            signedAt: $this->date($info['date_signed_atom'] ?? null),
        );
    }

    private function role(mixed $type): ?Role
    {
        return is_int($type) || is_string($type) ? self::ROLES[$type] ?? null : null;
    }

    /** Null for anything that is not a real ATOM date. A NUL byte would make PHP throw. */
    private function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || str_contains($value, "\0")) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);

        // PHP turns 30 February into March, and only says so in a warning.
        return $date !== false && DateTimeImmutable::getLastErrors() === false ? $date : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
