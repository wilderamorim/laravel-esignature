# Changelog

## 0.1.0 (unreleased)

- Submit a PDF through Autentique and invite signers by email, link, WhatsApp or SMS.
- Track signatures, refusals and deadlines. Check uncertain submissions with `resume()` before sending again.
- Download the original or signed PDF with a separate, configurable limit of 20 MiB by default.
- Verify Autentique webhooks and dispatch Laravel events with keys for deduplication.
- Test without sending requests with `ESignature::fake()`, or register a driver with `ESignature::extend()`.
- Support Laravel 12 and 13 on PHP 8.3 or later.
