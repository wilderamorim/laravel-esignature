<?php

declare(strict_types=1);

use Saloon\Enums\Method;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Connector;
use Saloon\Http\Request;

test('a request without a mock does not leave the machine', function (): void {
    $connector = new class extends Connector
    {
        public function resolveBaseUrl(): string
        {
            return 'https://api.example.com';
        }
    };
    $request = new class extends Request
    {
        protected Method $method = Method::GET;

        public function resolveEndpoint(): string
        {
            return '/';
        }
    };

    $connector->send($request);
})->throws(StrayRequestException::class);
