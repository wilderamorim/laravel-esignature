---
description: Quais provedores de assinatura o Laravel eSignature atende hoje, o que o driver da Autentique faz e o que vem depois.
---

# Escolher um provedor

Hoje há um provedor para enviar: a [Autentique](./autentique). O driver da [D4Sign](./d4sign) está em construção.

<!--@include: ../../parts/pt/capabilities.md-->

A Autentique convida por e-mail, link, [WhatsApp ou SMS](./autentique#whatsapp-e-sms). A retomada nunca adota um documento: você confirma o candidato. Veja em [Capacidades](./capabilities) como perguntar a um driver o que ele faz.

A D4Sign está planejada para a versão 0.2: por enquanto ela só consulta um documento com `find()`, e as outras operações da tabela lançam `UnsupportedFeature`. Nenhum outro provedor está implementado. Para um que não está aqui, você pode [escrever o seu driver](./custom-driver).
