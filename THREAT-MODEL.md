# Threat model: elephpant/laravel-esignature
<!-- threat-model-format: 1 -->

## System
A Laravel package that sends PDF documents for electronic signature through a provider and reports their state. It is
a library: it runs inside the application that installs it, with that application's configuration and permissions. The
first provider is Autentique (GraphQL over HTTPS, bearer token). The second is D4Sign (REST over HTTPS, two keys in
the query string), which so far only reads a document. It keeps no database. `tests/`, `docs/`, `build/`,
`bin/` and `.github/` are not shipped.

## Principals
- P1 Signer: a person invited to sign. Controls: the name, refusal reason and events that the provider reports about
  them. Trusted for: nothing.
- P2 End user of the application: whoever's data the application puts into a request. Controls: title, message, file
  name, file contents, signer names, emails, phones and CPF. Trusted for: nothing.
- P3 The provider and the network path to it. Controls: status codes, headers and bodies of the answers. Trusted for:
  saying what it created, and nothing that reaches a message or a log.
- P5 Anybody on the internet, who can post to the webhook route. Controls: headers and body. Trusted for: nothing.
- P4 Application developer: chooses the configuration (token, sandbox flag, endpoint, limits), the listeners and any
  global Saloon middleware. Trusted for: everything in their own application.

## Assets
- A1 The provider token and the webhook secrets: whoever holds the token reads and creates documents of the account.
- A2 Personal data of signers and the contents of documents.
- A3 Signing links and file addresses, which work without authentication.
- A4 Money and legal effect: a duplicated or unintended real document is billed and notifies real people.
- A5 The body of a webhook: its top-level `url` is the address of the endpoint, with whatever secret path the
  application registered, and its data holds CPF, birth date, email, IP address, geolocation and file addresses.
- A6 A phone number as the destination of a real message: with WhatsApp or SMS the provider writes to whatever number
  the request carries, in the sandbox too.

## Wanted
- W1 A second document created for one submission. Where: S1. Why: it is billed and notifies the signers again.
- W2 An outcome that may have created a document reported as a refusal. Where: S1, S2. Why: the application then
  submits again.
- W3 A real document created when the sandbox was meant. Where: S3.
- W8 A message by WhatsApp or SMS that the request did not ask for: a channel the package picked, or another number.
  Where: S3.
- W4 The token, a secret, personal data or a signing link in an exception, a chained exception, an event, a serialized
  object or a dump. Where: S1, S2, S3.
- W6 A forged or altered webhook accepted. Where: S5.
- W7 The raw body of a webhook in a log, a queue payload, an exception, a dump or a fixture of the repository.
  Where: S5.
- W5 The token or a document sent to a host other than the configured HTTPS endpoint. Where: S1, S3.

## Not wanted
- N1 What the application developer does on purpose with their own configuration or middleware, including a global
  Saloon middleware that sees headers and bodies. Reason: trusted principal. Source: security guide.
- N2 `var_export()`, `json_encode()` and reflection over objects that hold public data. Reason: documented limit.
  Source: `docs/guide/limitations.md`.
- N3 Serialized queue payloads holding the personal data of a `SignatureRequest`, a `Signer` or a webhook event with a
  signer or a request. Reason: documented limit. Source: `docs/guide/limitations.md`.
- N5 A number typed by a user of the application gets an unwanted message and may spend credit of the account. The
  package checks the shape of the number only: limiting and authorizing who may send, how often and to which numbers
  belongs to the application. Reason: trusted principal. Source: `docs/guide/autentique.md`.
- N4 The public `raw` of an event, or the request itself, read by a logger, an error page or a monitoring tool of the
  application. Reason: trusted principal. Source: `docs/guide/webhooks.md`.

## Validation
- V1 A finding names the input, the principal that controls it and the path to the harmful operation.
- V2 Reproduce with a Pest test and `Saloon\Http\Faking\MockClient`: `docker compose run --rm php composer test`.

## Surfaces
### S1 Submission
- paths: `src/Drivers/*/AutentiqueDriver.php`, `src/Drivers/*/Client.php`, `src/Drivers/*/AutentiqueConnector.php`, `src/Transport/ResponseReader.php`, `src/Drivers/*/Requests/**`
- reached by: P2, P3, P4
- input: the request of the application; the answer of the provider
- invariants:
  - I1 A creation is sent once, with no retry and no redirect. Enforced: `AutentiqueConnector` `defaultConfig`.
  - I2 No exception of the HTTP layer leaves the driver, chained or copied. Enforced: `Client` `sendCreation` for a
    creation, `ResponseReader` `read` for a query or a download.
  - I3 Nothing is sent before `SubmissionStarted` was dispatched and its listeners returned. Enforced:
    `AutentiqueDriver` `submit`.
  - I4 When in doubt the outcome is `UnknownOutcome`. Enforced: `Client` `createDocument` and `sendCreation`,
    `ErrorMapper` `refusal`.
- sinks: the HTTP request with the token and the file

### S2 Reading the answer
- paths: `src/Drivers/*/ResponseMapper.php`, `src/Drivers/*/DocumentStatus.php`, `src/Drivers/*/ErrorMapper.php`,
  `src/Drivers/*/ErrorBody.php`
- reached by: P1, P3
- input: decoded JSON of the answer
- invariants:
  - I1 No text of the provider reaches an exception unless it looks like a code. Enforced: `ErrorBody` `codes`,
    `safe`; `ErrorMapper` takes the body and the `ErrorBody` as `SensitiveParameter`.
  - I2 A value of an unexpected type never raises. Enforced: `ResponseMapper`, `DocumentStatus`, `ErrorBody`.
- sinks: exception messages and public properties, data objects

### S3 Configuration and validation
- paths: `src/Drivers/*/AutentiqueDriver.php`, `src/Drivers/*/AutentiqueSettings.php`, `src/Drivers/*/RequestValidator.php`,
  `src/Drivers/*/SignerValidator.php`, `src/Drivers/*/PayloadBuilder.php`, `src/ESignatureManager.php`, `config/**`
- reached by: P2, P4
- input: connection settings and the signature request
- invariants:
  - I1 A missing or unreadable `sandbox` is an error, never `false`. Enforced: `AutentiqueSettings` `sandbox`.
  - I2 `sandbox` is sent with every creation. Enforced: `PayloadBuilder` `variables`.
  - I3 The endpoint is HTTPS. Enforced: `AutentiqueSettings` `connector`.
  - I4 A file name with control characters is refused. Enforced: `RequestValidator` `documentErrors`.
  - I5 A message by phone is asked for only when the signer names WhatsApp or SMS, to an E.164 number. Enforced:
    `SignerValidator` `channelErrors` and `phoneErrors`, `PayloadBuilder` `deliveryMethod`.
- sinks: the multipart body and its headers

### S4 Reading, download and resume
- paths: `src/Drivers/*/AutentiqueDriver.php`, `src/Drivers/*/Client.php`, `src/Drivers/*/Reconciler.php`, `src/Transport/**`,
  `src/Drivers/*/AutentiqueSettings.php`, `src/Drivers/*/ResponseMapper.php`, `src/Drivers/*/DocumentStatus.php`,
  `src/Drivers/*/Requests/**`
- reached by: P1, P2, P3, P4
- input: a reference or a stored submission of the application; the document and the file addresses of the provider
- invariants:
  - I1 A file address comes only from a query made at that moment, has to be HTTPS and is requested without the token and
    without redirect. Its host is not restricted: the provider chooses it. Enforced: `AutentiqueDriver` `download` and
    `fileAddress`, `DownloadFile`.
  - I2 No file address reaches an exception message or an argument of a frame of the driver. Enforced:
    `SensitiveParameter` and `SensitiveParameterValue`.
  - I3 `resume()` never creates a document and never adopts one. Enforced: `AutentiqueDriver` `resume`.
  - I4 A request is not reported as completed from missing counters. Enforced: `DocumentStatus` `of`.
  - I5 A list that cannot be read is not an empty list. Enforced: `Client` `search`.
  - I6 The download sink rejects a declared or actual file size above the connection limit during transfer.
    Enforced: `AutentiqueSettings` `maxDownloadBytes`, and `Transport` (`ResponseReader` `download`,
    `DownloadBuffer`).
- sinks: the HTTP request to the file address, the returned file, the candidates

### S5 Webhooks
- paths: `routes/webhooks.php`, `src/Http/WebhookController.php`, `src/Drivers/*/WebhookHandler.php`, `src/Drivers/*/WebhookEvents.php`, `src/Drivers/*/ResponseMapper.php`,
  `src/Drivers/*/DocumentStatus.php`, `src/Drivers/*/AutentiqueSettings.php`, `src/Events/**`
- reached by: P5, P1, P3
- input: the headers and the raw body of the request
- invariants:
  - I1 Nothing of the body is read before an HMAC-SHA256 of the raw bytes matches a secret, compared with
    `hash_equals`. Enforced: `WebhookHandler` `verify`.
  - I2 An empty or blank secret never verifies, and with no secret every webhook is refused. Enforced:
    `WebhookHandler` `secrets` and `verify`.
  - I3 `raw` leaves out the `url` of the body, is not serialized and is masked in dumps. Enforced: `WebhookEvents`
    `__construct`, `BaseProviderEvent` `__serialize`, `DumpCasters`.
  - I4 No exception message carries a part of the request. Enforced: `WebhookHandler` `verify`.
  - I5 No file address or signing link is taken from a webhook into a signer or used for a download. Enforced:
    `ResponseMapper` `webhookSigner`, `AutentiqueDriver` `download`.
  - I6 The route serves only configured connections whose driver receives webhooks. Enforced: `WebhookController`.
- sinks: the events given to the listeners of the application
- accepted: there is no signed timestamp, so a captured webhook verifies for ever and can be sent again. The package
  does not deduplicate or reorder: the application stores `dedupKey` and confirms with `find()`
  (`docs/guide/webhooks.md`). The route has no rate limit unless `webhooks.middleware` adds one. The optional `{secret}` segment
  of the route authenticates nothing by itself: a driver has to verify it. The Autentique driver ignores it and verifies
  the HMAC. A secret in the address appears in access logs of the server.

### S6 D4Sign reading
- paths: `src/Drivers/D4Sign/**`, `src/Transport/ResponseReader.php`
- reached by: P2, P3, P4
- input: the reference of the application; the answer of the provider; the connection settings
- invariants:
  - I1 Neither key reaches an exception, a chained exception, a dump or a serialized object. Enforced:
    `SensitiveParameterValue` in `D4SignSettings` and `D4SignConnector`; `ResponseReader` `read`.
  - I2 The keys are added per request and not kept in the connector. Enforced: `D4SignConnector` `defaultAuth`.
  - I3 An id cannot change the address that carries the keys. Enforced: `Client` `document`.
  - I4 No text of the provider reaches an exception. Enforced: `ErrorBody`, which is only searched, and `ErrorMapper`.
  - I5 A missing or unreadable `sandbox` is an error, never production. Enforced: `D4SignSettings` `sandbox`.
  - I6 One request, with no retry and no redirect. Enforced: `D4SignConnector` `defaultConfig`.
- sinks: the HTTP request with both keys in its URL
- accepted: a global Saloon middleware, Telescope, an APM agent or a proxy sees the URL with the keys
  (`docs/guide/security.md`).

### S7 D4Sign submission and resume
- paths: `src/Drivers/D4Sign/**`
- reached by: P2, P3
- input: the request and the stored submission of the application; the answers of the provider; `webhook.secret`
- invariants:
  - I1 A write is sent once. Enforced: `Client` `exchange`.
  - I2 After the upload, every failure is `PartialSubmission`, and an upload without a clear answer is
    `UnknownOutcome`. Enforced: `Submitter` `guard` and `create`.
  - I3 No invitation goes out unless every signer has a created line. Enforced: `Client` `addSigners`.
  - I4 `resume` uploads nothing and removes only a repeated line of a signer of the request. Enforced: `Resumer`
    `repeated`.
  - I5 A `list` that is not a list is unreadable, so signers are not added again. Enforced: `Client` `isDocument`.
  - I6 Safe, folder and document ids cannot change the address that carries the keys. Enforced: `RequestValidator`,
    `D4SignSettings`, `Client` `upload`.
- sinks: documents that may be billed and emails to signers
- accepted: two `resume` calls at the same time repeat signer lines: the application locks
  (`docs/guide/submitting.md`). The webhook secret is in the address registered at D4Sign and in access logs.
  `NoMockResponseFoundException` of Saloon carries the keys in tests (`docs/guide/d4sign.md`).

## Global invariants
- G1 No dump shows the token or the webhook secrets. Enforced: `SensitiveParameterValue` in `AutentiqueSettings`,
  `WebhookHandler` and `AutentiqueConnector`; `__debugInfo` of `AutentiqueDriver` and `AutentiqueSettings`.
- G2 No exception can be built with a previous throwable. Enforced: `tests/Arch/ArchitectureTest.php`.
