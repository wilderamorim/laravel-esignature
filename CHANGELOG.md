# Changelog

## Unreleased

- Add the `d4sign` connection and a D4Sign driver that reads a document with `find()`. It does not download, cancel or receive webhooks yet. If you published the configuration, copy the `d4sign` block into it.
- Validate, submit and resume with D4Sign, in steps, with `D4SignOptions` for the safe, the folder and signers without a CPF.
- Add the `CancelsRequests` capability and the `RequestCanceled` event, for providers that cancel requests. Autentique does neither.
- Add `PartialSubmission`, raised when a submission sent in steps stops after the document was created. It extends `UnknownOutcome`, which is no longer `final`.
- Accept an optional secret segment in the webhook route: `{path}/{connection}/{secret?}`. The current address and the route name stay.

## 0.1.0 (2026-12-30)

- Submit a PDF through Autentique and invite signers by email, link, WhatsApp or SMS.
- Track signatures, refusals and deadlines. Check uncertain submissions with `resume()` before sending again.
- Download the original or signed PDF with a separate, configurable limit of 20 MiB by default.
- Verify Autentique webhooks and dispatch Laravel events with keys for deduplication.
- Test without sending requests with `ESignature::fake()`, or register a driver with `ESignature::extend()`.
- Support Laravel 12 and 13 on PHP 8.3 or later.
