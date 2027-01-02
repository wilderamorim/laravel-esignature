<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Drivers\Autentique;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use ElePHPant\ESignature\Data\RemoteRequest;
use ElePHPant\ESignature\Data\RequestReference;
use ElePHPant\ESignature\Data\SignerState;
use ElePHPant\ESignature\Enums\Role;
use ElePHPant\ESignature\Enums\SignerStatus;
use Exception;

/**
 * Turns a document of the API into a RemoteRequest. It never fails on a value of an unexpected type, because a
 * document that was created has to be reported as such.
 *
 * @internal
 */
final class ResponseMapper
{
    /**
     * @param  array<mixed>  $document  with a non-empty string "id"
     */
    public function map(array $document, string $connection): RemoteRequest
    {
        return $this->request($document, $connection, $this->signer(...));
    }

    /**
     * A document as a webhook sends it, which differs from the query in the signatures.
     *
     * @param  array<mixed>  $document  with a non-empty string "id"
     */
    public function webhookDocument(array $document, string $connection): RemoteRequest
    {
        return $this->request($document, $connection, $this->webhookSigner(...));
    }

    /**
     * A signature as a webhook sends it: the action and the dates are texts, the reason is beside them and the name
     * and the email are only in the user, which a signer by link may not have. It never has the signing link.
     *
     * @param  array<mixed>  $signature
     */
    public function webhookSigner(array $signature): SignerState
    {
        $user = $this->list($signature['user'] ?? null);
        $viewed = $signature['viewed'] ?? null;
        $signed = $signature['signed'] ?? null;
        $rejected = $signature['rejected'] ?? null;

        return new SignerState(
            id: $this->text($signature['public_id'] ?? null) ?? '',
            name: $this->text($user['name'] ?? null),
            email: $this->text($user['email'] ?? null),
            role: $this->role($signature['action'] ?? null),
            status: $this->signerStatus($viewed, $signed, $rejected),
            viewedAt: $this->date($viewed),
            signedAt: $this->date($signed),
            declinedAt: $this->date($rejected),
            declineReason: $this->text($signature['reason'] ?? null),
        );
    }

    /** Null for anything that is not a date as the API writes it. */
    public function date(mixed $value): ?DateTimeImmutable
    {
        // Only a calendar date: DateTimeImmutable also reads words such as "tomorrow".
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @param  array<mixed>  $document
     *
     * @phpstan-param  Closure(array<mixed>): SignerState  $signer
     */
    private function request(array $document, string $connection, Closure $signer): RemoteRequest
    {
        $signers = [];
        $deadline = $this->date($document['deadline_at'] ?? null);

        foreach ($this->list($document['signatures'] ?? null) as $signature) {
            // The owner of the account comes as one more signature, without an action, and is not counted.
            if (is_array($signature) && isset($signature['action'])) {
                $signers[] = $signer($signature);
            }
        }

        return new RemoteRequest(
            new RequestReference($connection, $this->text($document['id'] ?? null) ?? ''),
            $this->text($document['name'] ?? null),
            DocumentStatus::of($document, $deadline),
            null, // Autentique has no status field.
            $this->count($document, 'signatures_count') ?? 0,
            $this->count($document, 'signed_count') ?? 0,
            $this->count($document, 'rejected_count') ?? 0,
            $signers,
            $this->date($document['created_at'] ?? null),
            $deadline,
            $document,
        );
    }

    /**
     * @param  array<mixed>  $signature
     */
    private function signer(array $signature): SignerState
    {
        $user = $this->list($signature['user'] ?? null);
        $viewed = $signature['viewed'] ?? null;
        $signed = $signature['signed'] ?? null;
        $rejected = $signature['rejected'] ?? null;

        return new SignerState(
            id: $this->text($signature['public_id'] ?? null) ?? '',
            name: $this->text($signature['name'] ?? null) ?? $this->text($user['name'] ?? null),
            email: $this->text($signature['email'] ?? null) ?? $this->text($user['email'] ?? null),
            role: $this->role($this->list($signature['action'] ?? null)['name'] ?? null),
            status: $this->signerStatus($viewed, $signed, $rejected),
            signingUrl: $this->text($this->list($signature['link'] ?? null)['short_link'] ?? null),
            viewedAt: $this->date($this->list($viewed)['created_at'] ?? null),
            signedAt: $this->date($this->list($signed)['created_at'] ?? null),
            declinedAt: $this->date($this->list($rejected)['created_at'] ?? null),
            declineReason: $this->text($this->list($rejected)['reason'] ?? null),
        );
    }

    private function signerStatus(mixed $viewed, mixed $signed, mixed $rejected): SignerStatus
    {
        return match (true) {
            $rejected !== null => SignerStatus::Declined,
            $signed !== null => SignerStatus::Signed,
            $viewed !== null => SignerStatus::Viewed,
            default => SignerStatus::Pending,
        };
    }

    /** The query answers "SIGN" and the webhook "Sign", so case and underscores do not count. */
    private function role(mixed $action): ?Role
    {
        return match (is_string($action) ? strtolower(str_replace('_', '', $action)) : null) {
            'sign' => Role::Sign,
            'approve' => Role::Approve,
            'recognize' => Role::Recognize,
            'signasawitness' => Role::Witness,
            'acknowledgereceipt' => Role::AcknowledgeReceipt,
            default => null,
        };
    }

    /**
     * @param  array<mixed>  $document
     */
    private function count(array $document, string $key): ?int
    {
        $value = $document[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @return array<mixed>
     */
    private function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
