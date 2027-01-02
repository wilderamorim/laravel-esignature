---
description: "Secrets, signing links, file addresses, webhooks, personal data and monitoring tools: what Laravel eSignature protects and what your application has to protect."
---

# Security

This page says what the package protects and what stays with your application. The package has not had an independent security audit. To report a vulnerability, follow the [security policy](https://github.com/wilderamorim/laravel-esignature/blob/main/SECURITY.md) and do not open a public issue.

## Secrets

The API token reads and creates documents of your account. Each webhook secret lets its holder sign a webhook that your application accepts. Keep them in `.env` or in a secret manager, never in the repository:

```ini
AUTENTIQUE_TOKEN=
AUTENTIQUE_WEBHOOK_SECRET_DOCUMENT=
AUTENTIQUE_WEBHOOK_SECRET_SIGNATURE=
D4SIGN_TOKEN_API=
D4SIGN_CRYPT_KEY=
D4SIGN_WEBHOOK_SECRET=
D4SIGN_MAC_SECRET=
```

The package sends the token only to the `endpoint` of the connection, which has to be `https`, and follows no redirect. It does not send it to a file address. Dumps of the driver and of its connector do not show the token or the secrets.

[D4Sign](./d4sign) takes `tokenAPI` and `cryptKey` in the query string of every request, not in a header. The package keeps both out of its exceptions, dumps and serialized objects, but a global Saloon middleware, Telescope, Nightwatch, an APM agent or a proxy sees the whole URL. A leaked log is therefore a leaked key: filter the query string.

They are still plain values in the configuration of your application: `config('esignature')`, the cached configuration file and any tool that shows the configuration reveal them. If you keep one token per tenant, encrypt it in your database.

## Signing links

`SignerState::$signingUrl` opens the signing page of that signer, where the document can be read, and the provider may not ask for a login. Treat it as a password: give it only to that signer, and do not put it in logs, analytics or support tickets.

A dump of a signer state masks it, and a serialized `Submission` does not carry it. A serialized `SignerState` or `RemoteRequest` does, and `json_encode()` shows it.

## File addresses

The addresses of the original and of the signed file work without authentication: whoever has one downloads the file. They are in `RemoteRequest::$raw`.

Use [`download()`](./status-and-download), which asks the provider for the address at that moment, requires `https`, sends no token and follows no redirect. Then serve the file from your application, after your own permission check, instead of giving the address to the browser. The package stores no file.

The package does not check who may read a request. `find()` and `download()` answer for any id of the account, so check that your user owns the reference before you call them. In the same way, do not let user input choose the path or the disk of a `Document`.

## Webhooks

The route is off until you turn it on. It uses nothing of a body until the HMAC-SHA256 of the raw bytes matches one of your secrets, and with no secret it refuses every webhook. See [Webhooks](./webhooks).

What the signature does not give you:

- **No protection against replay.** There is no signed timestamp, so a captured webhook stays valid. Store `dedupKey` permanently and confirm the state with `find()`.
- **No rate limit.** Add one in `webhooks.middleware`.

The body holds personal data, such as the CPF, birth date, IP address and location of signers, and file addresses. `raw` is masked in dumps and left out of `serialize()`, but `json_encode()` shows it: do not log an event as it is.

## Personal data and the LGPD

For the personal data of signers, your application is the controller: you decide what to collect, why, for how long to keep it and how to answer the data subjects. The package keeps no database and sends nothing to its author. It does not decide the legal basis or the retention for you, and this page is not legal advice.

Dumps mask the personal data of signers, but not everything: see [Limitations](./limitations#personal-data-in-dumps-and-logs). A queued job or listener may carry names, emails and other data in its payload, including in the table of failed jobs.

## What goes to the provider

| Operation | Sent to Autentique |
|---|---|
| `submit()` | The title, the message, the deadline, the signing options, the folder, the file and its name, and for each signer the name, email, phone, channel, role, order and CPF that you give |
| `resume()` | The title and the folder, to search, or the id, to read |
| `find()` and `download()` | The id of the document |

To D4Sign, `find()` sends the id of the document and the keys of the account.

Send only what the signature needs. In webhooks the provider returns more than you sent. A sandbox document still reaches real people: use addresses and numbers of your own.

With WhatsApp or SMS, the provider writes to whatever number the request carries and may use credit of your account. Decide in your application who may send, how often and to which numbers.

## Telescope, APM and error trackers

The masking of the package does not reach a tool that records traffic or reads public properties.

| What a tool records | What it can hold |
|---|---|
| Outgoing calls, such as through a global Saloon middleware, the Laravel plugin or HTTP sender of Saloon, or an APM agent | The token (for D4Sign, both keys, which are in the URL), the file, the data of the signers, signing links and file addresses |
| Incoming requests | The full webhook body and its signature header, before the package reads them |
| Events and queued jobs | The data of the submission, the signers and, for events, `raw` |
| Error pages and error trackers | Request bodies and variables. Keep `APP_DEBUG=false` in production |

If you use Telescope, Pulse, an APM or an error tracker, check what each one records, filter these fields, and limit who can open it and for how long the records stay.
