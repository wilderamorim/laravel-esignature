---
layout: home
title: Laravel eSignature
description: Uma API única de assinatura eletrônica para Laravel. Em desenvolvimento, sem nada publicado ainda.
hero:
  name: Laravel eSignature
  text: Uma só API de assinatura eletrônica para Laravel
  tagline: Envie um PDF para assinatura, acompanhe quem assinou e receba webhooks. Ainda não publicado.
  actions:
    - theme: brand
      text: Primeiros passos
      link: /pt/guide/getting-started
    - theme: alt
      text: O que é?
      link: /pt/guide/what-is-it
features:
  - title: Sem segundo documento por acidente
    details: Um envio sem resposta lança `UnknownOutcome` e nunca é reenviado sozinho.
  - title: Webhooks como eventos
    details: A assinatura é conferida e cada evento tem uma `dedupKey`.
  - title: Testes sem o provedor
    details: O `ESignature::fake()` não chama ninguém.
  - title: Sandbox sempre explícito
    details: Não há valor padrão, então um documento real nunca vem de uma configuração esquecida.
---

## Em 30 segundos

<!-- php
ElePHPant\ESignature\Facades\ESignature::fake();
-->

```php
use ElePHPant\ESignature\Data\Document;
use ElePHPant\ESignature\Data\SignatureRequest;
use ElePHPant\ESignature\Data\Signer;
use ElePHPant\ESignature\Facades\ESignature;

$request = SignatureRequest::make('Service agreement 2030-017')
    // Stand-in bytes: pass your own PDF, for example with Document::fromPath().
    ->document(Document::fromContents('%PDF-1.7 contract', 'contract.pdf'))
    ->signer(new Signer(name: 'Ann Doe', email: 'ann@example.com'));

$submission = ESignature::submit($request); // store it

$remote = ESignature::find($submission->reference());

echo "{$remote->status->value}: {$remote->signedCount} of {$remote->signerCount} signed";
```

```text
pending: 0 of 1 signed
```

## Provedores

| Provedor | País | Versão | Situação |
|---|---|---|---|
| [Autentique](https://www.autentique.com.br) | Brasil | 0.1 | Implementado, não publicado |
| [D4Sign](https://d4sign.com.br) | Brasil | 0.2 | Ainda não implementado (pesquisado e testado no sandbox dele em dezembro de 2026) |
| [Clicksign](https://www.clicksign.com) | Brasil | A definir | Não implementado |
| [ZapSign](https://zapsign.com.br) | Brasil | A definir | Não implementado |
| [DocuSign](https://www.docusign.com) | Estados Unidos | A definir | Não implementado |
| [Dropbox Sign](https://sign.dropbox.com) | Estados Unidos | A definir | Não implementado |
| [Adobe Acrobat Sign](https://www.adobe.com/acrobat/business/sign.html) | Estados Unidos | A definir | Não implementado |
| [PandaDoc](https://www.pandadoc.com) | Estados Unidos | A definir | Não implementado |
| [signNow](https://www.signnow.com) | Estados Unidos | A definir | Não implementado |
| [Yousign](https://yousign.com) | França | A definir | Não implementado |
| [Universign](https://www.universign.com) | França | A definir | Não implementado |
| [ValidSign](https://www.validsign.eu) | Holanda | A definir | Não implementado |

A Autentique vem primeiro e a D4Sign em seguida. A ordem dos outros não é promessa, e um terceiro provedor entra antes da 1.0.

Você pode registrar o seu próprio driver com `ESignature::extend()`.
