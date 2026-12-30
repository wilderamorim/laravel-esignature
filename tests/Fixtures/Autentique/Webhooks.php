<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\Autentique;

use Illuminate\Http\Request;

/**
 * Synthetic webhooks in the shape of Autentique, signed here. No id, address, person or secret comes from a real
 * account.
 */
final class Webhooks
{
    public const DOCUMENT_SECRET = 'document-endpoint-secret';

    public const SIGNATURE_SECRET = 'signature-endpoint-secret';

    /** The path stands for the secret one an application may register. */
    public const ENDPOINT = 'https://example.test/hooks/private-path-0000';

    /**
     * @param  array<mixed>  $data
     * @param  array<string, mixed>  $event  overrides of the event
     * @return array<string, mixed>
     */
    public static function payload(string $type, array $data, array $event = []): array
    {
        return [
            'id' => 'webhook-1',
            'name' => 'Endpoint',
            'object' => 'webhook',
            'format' => 'json',
            'url' => self::ENDPOINT,
            'event' => $event + [
                'id' => 'event-1',
                'object' => 'event',
                'type' => $type,
                'data' => $data,
                'previous_attributes' => [],
                'created_at' => '2030-01-02T03:04:05.000000Z',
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
            'object' => 'signature',
            'document' => 'document-1',
            'user' => ['name' => 'Ann Doe', 'email' => 'ann@example.com', 'cpf' => '00000000000', 'birthday' => '1990-01-01'],
            'action' => 'Sign',
            'viewed' => null,
            'signed' => null,
            'rejected' => null,
            'reason' => null,
            'events' => [['type' => 'viewed', 'ip' => '203.0.113.7', 'geolocation' => ['city' => 'Sample City']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function document(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'document-1',
            'object' => 'document',
            'name' => 'Service agreement 2030-017',
            'stop_on_rejected' => true,
            'created_at' => '2030-01-02T03:04:05.000000Z',
            'deadline_at' => null,
            'deleted_at' => null,
            'signatures_count' => 1,
            'signed_count' => 0,
            'rejected_count' => 0,
            'signatures' => [
                self::signature(['public_id' => 'owner', 'action' => null]),
                self::signature(),
            ],
        ];
    }

    /**
     * @param  array<mixed>|string  $payload  a string is sent as it is
     * @param  ?string  $secret  null sends no signature
     */
    public static function request(array|string $payload, ?string $secret = self::SIGNATURE_SECRET): Request
    {
        $body = is_string($payload) ? $payload : (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($secret !== null) {
            $server['HTTP_X_AUTENTIQUE_SIGNATURE'] = hash_hmac('sha256', $body, $secret);
        }

        return Request::create('/esignature/webhooks/autentique', 'POST', server: $server, content: $body);
    }
}
