<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\Autentique;

/**
 * Synthetic answers in the shape of the Autentique API. No id, address or link here comes from a real account.
 */
final class Payloads
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function document(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'document-1',
            'name' => 'Service agreement 2030-017',
            'refusable' => false,
            'stop_on_rejected' => true,
            'sortable' => false,
            'created_at' => '2030-01-02T03:04:05.000000Z',
            'deadline_at' => null,
            'deleted_at' => null,
            'signatures_count' => 2,
            'signed_count' => 0,
            'rejected_count' => 0,
            'files' => ['original' => 'https://example.test/original', 'signed' => 'https://example.test/signed'],
            'signatures' => [
                // The owner of the account: no action, not counted.
                self::signature(['public_id' => 'owner', 'email' => 'owner@example.com', 'action' => null]),
                self::signature(['public_id' => 'signer-1', 'email' => 'ann@example.com', 'user' => ['name' => 'Ann Doe', 'email' => 'other@example.com']]),
                self::signature(['public_id' => 'signer-2', 'name' => 'Bob Roe', 'link' => ['short_link' => 'https://example.test/sign/bob']]),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function signature(array $overrides = []): array
    {
        return $overrides + [
            'public_id' => 'signer-1',
            'name' => null,
            'email' => null,
            'action' => ['name' => 'SIGN'],
            'link' => null,
            'user' => null,
            'viewed' => null,
            'signed' => null,
            'rejected' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides  of the document
     * @return array<string, mixed>
     */
    public static function created(array $overrides = []): array
    {
        return ['data' => ['createDocument' => self::document($overrides)]];
    }

    /**
     * @param  array<string, mixed>  $overrides  of the document
     * @return array<string, mixed>
     */
    public static function found(array $overrides = []): array
    {
        return ['data' => ['document' => self::document($overrides)]];
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return array<string, mixed>
     */
    public static function listed(array $documents = []): array
    {
        return ['data' => ['documents' => ['data' => $documents]]];
    }

    /**
     * @param  array<string, list<string>>  $fields
     * @return array<string, mixed>
     */
    public static function invalid(array $fields): array
    {
        return [
            'errors' => [['message' => 'validation', 'extensions' => ['category' => 'validation', 'validation' => $fields]]],
            'data' => ['createDocument' => null],
        ];
    }
}
