---
layout: home
title: Laravel eSignature
description: A unified electronic signature API for Laravel. In development, with nothing released yet.
hero:
  name: Laravel eSignature
  text: One electronic signature API for Laravel
  tagline: In development. Nothing is released yet.
---

## Providers

| Provider | Country | Version | State |
|---|---|---|---|
| [Autentique](https://www.autentique.com.br) | Brazil | 0.1 | Implemented, not released |
| [D4Sign](https://d4sign.com.br) | Brazil | 0.2 | Not implemented yet (researched and tried in its sandbox in December 2026) |
| [Clicksign](https://www.clicksign.com) | Brazil | To be decided | Not implemented |
| [ZapSign](https://zapsign.com.br) | Brazil | To be decided | Not implemented |
| [DocuSign](https://www.docusign.com) | United States | To be decided | Not implemented |
| [Dropbox Sign](https://sign.dropbox.com) | United States | To be decided | Not implemented |
| [Adobe Acrobat Sign](https://www.adobe.com/acrobat/business/sign.html) | United States | To be decided | Not implemented |
| [PandaDoc](https://www.pandadoc.com) | United States | To be decided | Not implemented |
| [signNow](https://www.signnow.com) | United States | To be decided | Not implemented |
| [Yousign](https://yousign.com) | France | To be decided | Not implemented |
| [Universign](https://www.universign.com) | France | To be decided | Not implemented |
| [ValidSign](https://www.validsign.eu) | Netherlands | To be decided | Not implemented |

Autentique comes first and D4Sign second. The order of the others is not a promise, and a third provider comes before 1.0.

You can register your own driver with `ESignature::extend()`.
