---
description: Quais operações cada provedor do Laravel eSignature atende, geradas a partir das interfaces dos drivers.
---

# Capacidades

Todo driver implementa `Driver`. O que só alguns provedores fazem é uma interface à parte, que o driver implementa ou não. Esta tabela é escrita a partir do código.

<!--@include: ../../parts/pt/capabilities.md-->

A tabela mostra os métodos que um driver tem. O driver da [D4Sign](./d4sign) está em construção: `validate()`, `submit()`, `resume()` e `download()` dele ainda lançam `UnsupportedFeature`.

Pergunte antes de usar:

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Facades\ESignature;

echo ESignature::connection('autentique') instanceof ReceivesWebhooks ? 'webhooks' : 'no webhooks';
```

```text
webhooks
```

Um driver seu declara uma capacidade do mesmo jeito, implementando a interface dela. A rota de [webhooks](./webhooks) responde 404 para um driver sem `ReceivesWebhooks`. O [fake](./testing) não tem capacidades.
