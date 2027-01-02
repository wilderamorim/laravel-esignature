<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\D4Sign;

/**
 * Synthetic answers of D4Sign, in the shapes seen in its sandbox. No value comes from a real account.
 */
final class Payloads
{
    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    public static function document(array $with = []): array
    {
        return $with + [
            'uuidDoc' => '00000000-0000-4000-8000-000000000001',
            'nameDoc' => 'Service agreement 2030-017 pdf',
            'type' => 'application/pdf',
            'uuidSafe' => '00000000-0000-4000-8000-0000000000aa',
            'statusId' => '3',
            'statusName' => 'Waiting',
            'list' => [self::signer()],
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    public static function signer(array $with = []): array
    {
        return $with + [
            'key_signer' => 'signer-key-1',
            'user_name' => null,
            'user_document' => null,
            'email' => 'ann@example.com',
            'signed' => '0',
            'type' => '1',
        ];
    }
}
