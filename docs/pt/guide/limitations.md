---
description: O que o Laravel eSignature não faz e o que ainda não foi verificado.
---

# Limitações

Esta página lista o que o pacote não faz e o que não foi verificado.

::: warning Em desenvolvimento
Nada foi publicado ainda. Os tipos públicos existem, mas não há driver, então nada pode ser enviado.
:::

## Fora da versão 0.1

- Provedores além da Autentique. A D4Sign está planejada para a 0.2.
- Mais de um arquivo por pedido, e HTML ou Markdown como entrada.
- Posição da assinatura, templates, assinatura embutida, biometria, verificação por SMS e certificado ICP-Brasil.
- Endosso em branco e em preto, lembretes e gestão de organização.
- Banco de dados, job em fila ou retentativa automática. A sua aplicação guarda o que precisa e decide quando tentar de novo.

## Não verificado

- O envio por WhatsApp e por SMS não foi testado.

## Integridade do arquivo

O pacote foi desenhado para registrar o SHA-256 dos bytes que você entrega a ele, e só isso. Ele não compara com o que o provedor armazena, e o provedor pode reescrever o arquivo que recebe. Se você precisa de prova, guarde o seu arquivo original e o assinado que baixar.

## Validade jurídica

O pacote não classifica a assinatura por nível jurídico e não afirma nada sobre a validade dela.

## Dado pessoal fora do var_dump e do print_r

Signatários e estados de signatário mascaram dado pessoal e link de assinatura em `var_dump()` e `print_r()`, e o pedido remoto mascara a resposta crua do provedor. As propriedades públicas continuam com os valores reais, então outras ferramentas os mostram:

- `dump()` e `dd()`, que listam as propriedades públicas e privadas ao lado das mascaradas;
- `var_export()`, `json_encode()` e qualquer log que use um deles.

```php
use ElePHPant\ESignature\Data\Signer;

$signer = new Signer(email: 'ann@example.com');

echo json_encode([
    'print_r shows the address' => str_contains(print_r($signer, true), 'ann@example.com'),
    'json_encode shows the address' => str_contains((string) json_encode($signer), 'ann@example.com'),
]);
```

```json
{
    "print_r shows the address": false,
    "json_encode shows the address": true
}
```

O `serialize()` deixa de fora a resposta crua e, numa submissão, tudo o que foi lido do provedor. Os outros objetos mantêm o que guardam:

- um `Signer` ou `SignatureRequest` serializado leva o dado pessoal dos signatários, e o pedido leva o conteúdo de um documento criado com `fromContents()`;
- um `SignerState` serializado leva o dado pessoal e o link de assinatura daquele signatário, e um `RemoteRequest` leva todos os estados de signatário dele.

Trate o payload da fila como sensível.
