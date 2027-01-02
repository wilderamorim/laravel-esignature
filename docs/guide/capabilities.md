---
description: Which operations each provider of Laravel eSignature supports, generated from the interfaces of the drivers.
---

# Capabilities

Every driver implements `Driver`. What only some providers can do is a separate interface, which a driver implements or does not. This table is written from the code.

<!--@include: ../parts/en/capabilities.md-->

The table shows the methods a driver has. The [D4Sign](./d4sign) driver is being built: its `validate()`, `submit()`, `resume()` and `download()` still raise `UnsupportedFeature`.

Ask before you use one:

```php
use ElePHPant\ESignature\Contracts\Capabilities\ReceivesWebhooks;
use ElePHPant\ESignature\Facades\ESignature;

echo ESignature::connection('autentique') instanceof ReceivesWebhooks ? 'webhooks' : 'no webhooks';
```

```text
webhooks
```

A driver you write declares a capability the same way, by implementing its interface. The route of [webhooks](./webhooks) answers 404 for a driver without `ReceivesWebhooks`. [The fake](./testing) has no capabilities.
