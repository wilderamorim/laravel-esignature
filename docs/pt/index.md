---
layout: home
title: Laravel eSignature
description: Uma API única de assinatura eletrônica para Laravel. Em desenvolvimento, sem nada publicado ainda.
hero:
  name: Laravel eSignature
  text: Uma só API de assinatura eletrônica para Laravel
  tagline: Em desenvolvimento. Nada foi publicado ainda.
---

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
