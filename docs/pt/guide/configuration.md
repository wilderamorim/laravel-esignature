---
description: Configure as conexões do Laravel eSignature, monte uma em tempo de execução para cada tenant e registre o seu driver.
---

# Configuração

Uma conexão é um nome, um driver e as opções desse driver, como o token. A sua aplicação pode usar as conexões do arquivo de configuração ou montar uma enquanto roda.

::: info
As saídas desta página vêm de um driver substituto registrado com o nome `autentique`, para rodarem sem provedor.
:::

## Publicar o arquivo

O Laravel encontra sozinho o service provider e a facade `ESignature` do pacote. Para mudar a configuração, publique o arquivo:

```sh
php artisan vendor:publish --tag=esignature-config
```

O comando cria o `config/esignature.php` com o conteúdo abaixo. Tokens e segredos vêm do seu ambiente.

<<< ../../../config/esignature.php

A conexão da [D4Sign](./d4sign#configuracao) por enquanto envia, retoma e consulta documentos. Se você publicou o arquivo antes de ela existir, copie o bloco dela para `connections`.

`ESIGNATURE_CONNECTION` escolhe a conexão padrão. Na [Autentique](./autentique#opcoes), `reconcile_skew` define quantos segundos de diferença entre relógios o `resume()` tolera. Cada conexão tem seus próprios segredos em `webhook.secrets`. A chave `webhooks` na raiz da configuração controla o registro da [rota](./webhooks), o caminho e os middlewares.

## Conexões

<!-- php
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Facades\ESignature;
use ElePHPant\ESignature\Tests\Fixtures\FixtureDriver;

// A stand-in answers for the Autentique driver.
ESignature::extend('autentique', function ($app, array $config, string $name) {
    return new FixtureDriver($name, $config);
});
-->

`ESignature::connection()` devolve o driver da conexão padrão, e `ESignature::connection('nome')` o de outra. O driver é criado na primeira chamada e guardado para as seguintes. O `connection()` não relê a configuração. Se a sua aplicação troca as opções enquanto roda, como fazem os pacotes de tenancy num worker de fila ou no Octane, use o `build()`.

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

As operações da facade escolhem a conexão por você:

| Operação | Conexão |
|---|---|
| `validate()`, `submit()` | A padrão |
| `resume()` | A registrada na `Submission` |
| `find()`, `download()` | A da `RequestReference` |

Para enviar por outra conexão, chame no driver: `ESignature::connection('nome')->submit($request)`.

## Montar uma conexão em tempo de execução

O `ESignature::build()` recebe as opções num array, então elas podem vir do seu banco. Use quando cada tenant tem o próprio token. O driver montado nunca é guardado: duas chamadas com tokens diferentes não compartilham nada.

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

O segundo argumento dá nome à conexão, e é `on-demand` quando você não o informa. O nome vai para toda submissão desse driver.

O pacote não consegue recriar, só pelo nome, uma conexão montada. Guarde o que precisa para achar o tenant, monte o driver e chame a operação nele:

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

A conexão montada não pode ter o nome de uma conexão configurada, e isso vale também para `on-demand`. O `build()` lança `InvalidConfiguration` para esse nome, porque o `ESignature::resume()`, o `find()` e o `download()` usariam as opções do arquivo, e não as do tenant.

## Erros

Uma conexão ou um driver desconhecido lança `InvalidConfiguration`. A mensagem nunca mostra um valor das opções.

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

## O seu driver

O `ESignature::extend()` registra um driver com o nome que a opção `driver` usa. Chame no método `boot()` de um service provider. A função recebe a aplicação, as opções da conexão e o nome dela. Veja [Drivers próprios](./custom-driver) para as regras de um driver e a suíte que as confere.

```php
use ElePHPant\ESignature\Contracts\Driver;
use ElePHPant\ESignature\Facades\ESignature;
use Illuminate\Contracts\Foundation\Application;

ESignature::extend('acme', function (Application $app, array $config, string $name): Driver {
    return new AcmeDriver($name, $config); // your class, which implements Driver
});
```
