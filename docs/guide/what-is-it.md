---
description: What Laravel eSignature does, what stays in your application and the words the documentation uses.
---

# What is Laravel eSignature?

It is a Laravel package that sends a PDF for electronic signature through a provider and tells your application what happened to it. You write the code once against the package, and a driver talks to the provider. Version 0.1 has one driver, [Autentique](./autentique).

::: warning In development
Nothing is released yet, so the package is not on Packagist. What these pages describe is in the repository.
:::

## What it does

- Checks a request before it leaves your application.
- Sends one PDF to one or more signers, by email, link, WhatsApp or SMS.
- Reads who signed or refused, and derives one status from the answer of the provider.
- Downloads the original and the signed file.
- Receives webhooks, checks their signature and turns them into Laravel events.
- Tells apart a submission that certainly failed from one that may have created the document.
- Replaces the provider with a fake in your tests.

## What stays in your application

- Writing the contract and producing the PDF.
- Storing the submission, the files and the status.
- Deciding when to send, and when to try again.
- Deduplicating webhooks and ignoring the old ones.
- Deciding who may send a message to a phone number, and how often.
- Judging whether a signature is legally valid for your case.

The package has no database, no job of its own and no automatic retry. [Limitations](./limitations) has the whole list.

## Words used here

| Word | Meaning |
|---|---|
| Provider | The signature service, such as Autentique |
| Driver | The class that talks to one provider |
| Connection | A driver with its settings, under `connections` in the configuration |
| Request (`SignatureRequest`) | What has to be signed and by whom |
| Signer (`Signer`) | A person who receives the request |
| Submission (`Submission`) | The record of one attempt to send, which your application stores |
| Reference (`RequestReference`) | The connection and the id that find a request again |
| Remote request (`RemoteRequest`) | The request as the provider has it now |
| Capability | An interface that only some drivers implement, such as `ReceivesWebhooks` |

## How a request goes

1. Build a [request](./requests).
2. [Submit](./submitting) it and store the submission.
3. Learn that something changed by [webhook](./webhooks).
4. Read the [status](./status-and-download) with `find()`, and download the file when it is completed.

Start with [Getting started](./getting-started).
