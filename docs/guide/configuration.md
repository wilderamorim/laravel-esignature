---
description: Configure Laravel eSignature connections, build one at run time for each tenant and register your own driver.
---

# Configuration

A connection is a name, a driver and the settings of that driver, such as a token. Your application can use the connections of its configuration file or build one while it runs.

::: info
The outputs on this page come from a stand-in driver registered under the name `autentique`, so that no provider is needed to run them.
:::

## Publish the file

Laravel finds the service provider and the `ESignature` facade of the package by itself. To change the configuration, publish it:

```sh
php artisan vendor:publish --tag=esignature-config
```

This creates `config/esignature.php` with the content below. Tokens and secrets come from your environment.

<<< ../../config/esignature.php

The [D4Sign](./d4sign#settings) connection submits, resumes and reads documents so far. If you published the file before it existed, copy its block into `connections`.

`ESIGNATURE_CONNECTION` selects the default connection. For [Autentique](./autentique#settings), `reconcile_skew` sets the clock tolerance in seconds for `resume()`. Each connection has its own `webhook.secrets`. The top-level `webhooks` settings control whether Laravel registers the [route](./webhooks), its path and its middleware.

## Connections

<!-- php
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;

// A stand-in answers for the Autentique driver.
ESignature::extend('autentique', function ($app, array $config, string $name) {
    return new FixtureDriver($name, $config);
});
-->

`ESignature::connection()` returns the driver of the default connection, and `ESignature::connection('name')` the one of another. The driver is made on the first call and kept for the next ones. `connection()` does not read the configuration again, so when your application changes the settings while it runs, as tenancy packages do in a queue worker or under Octane, use `build()`.

```php
use ElePHPant\ESignature\Facades\ESignature;

$default = ESignature::connection();

echo json_encode([
    'name' => $default->connection(),
    'kept by name' => ESignature::connection('autentique') === $default,
]);
```

```json
{
    "name": "autentique",
    "kept by name": true
}
```

The operations of the facade pick the connection for you:

| Operation | Connection |
|---|---|
| `validate()`, `submit()` | The default one |
| `resume()` | The one recorded in the `Submission` |
| `find()`, `download()` | The one of the `RequestReference` |

To send through another connection, call it on the driver: `ESignature::connection('name')->submit($request)`.

## Build a connection at run time

`ESignature::build()` takes the settings as an array, so they can come from your database. Use it when each tenant has a token of its own. A built driver is never kept: two calls with different tokens do not share anything.

```php
use ElePHPant\ESignature\Facades\ESignature;

$config = [...config('esignature.connections.autentique'), 'token' => 'token-of-acme'];

$acme = ESignature::build($config, 'tenant-acme');

echo json_encode([
    'name' => $acme->connection(),
    'kept' => ESignature::build($config, 'tenant-acme') === $acme,
]);
```

```json
{
    "name": "tenant-acme",
    "kept": false
}
```

The second argument names the connection, and it is `on-demand` when you leave it out. The name goes into every submission of that driver.

The package cannot make a built connection again from its name. Store what you need to find the tenant, build the driver and call the operation on it:

```php
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017');
$submission = $acme->submit($request);

// Later, with the configuration of the same tenant.
$resumed = ESignature::build($config, $submission->connection)->resume($submission, $request);

echo $resumed->connection, PHP_EOL;

try {
    ESignature::resume($submission, $request);
} catch (InvalidConfiguration $exception) {
    echo $exception->getMessage();
}
```

```text
tenant-acme
The connection "tenant-acme" is not configured.
```

A built connection cannot have the name of a configured one, and `on-demand` counts too. `build()` raises `InvalidConfiguration` for such a name, because `ESignature::resume()`, `find()` and `download()` would then use the settings of the file instead of the settings of the tenant.

## Errors

An unknown connection or driver raises `InvalidConfiguration`. The message never shows a value of the settings.

```php
use ElePHPant\ESignature\Exceptions\InvalidConfiguration;
use ElePHPant\ESignature\Facades\ESignature;

try {
    ESignature::build(['driver' => 'acme', 'token' => 'secret-token']);
} catch (InvalidConfiguration $exception) {
    echo $exception->getMessage();
}
```

```text
The driver of the connection "on-demand" is not registered.
```

## Your own driver

`ESignature::extend()` registers a driver by the name that the `driver` setting uses. Call it in the `boot()` method of a service provider. The function receives the application, the settings of the connection and its name. See [Custom drivers](./custom-driver) for the rules a driver follows and the suite that checks them.

```php
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Contracts\Foundation\Application;

ESignature::extend('acme', function (Application $app, array $config, string $name): Driver {
    return new AcmeDriver($name, $config); // your class, which implements Driver
});
```
