---
description: Give this documentation to an AI assistant as plain text, with llms.txt, one file with everything or one page at a time.
---

# Use with AI assistants

An assistant that writes code for you gives better answers when it reads the documentation of the package instead of guessing. The build of this site writes a copy of it in Markdown.

::: warning In development
Nothing is released yet and this site is not published, so the addresses below do not answer yet. Until then, give the assistant the files of [`docs/guide`](https://github.com/wilderamorim/laravel-esignature/tree/main/docs/guide) in the repository.
:::

## The files

| File | What it has | When to use it |
|---|---|---|
| `https://wilderamorim.github.io/laravel-esignature/llms.txt` | The list of pages, with one line about each | The assistant can open links and picks what it needs |
| `https://wilderamorim.github.io/laravel-esignature/llms-full.txt` | Every page in one file | You attach a file, or the assistant cannot open links. It is long |
| Any page with `.md` at the end | That page only | You know the subject |

The address of a page in Markdown is the one of the page plus `.md`:

```
https://wilderamorim.github.io/laravel-esignature/guide/submitting.md
```

The Portuguese files are under `pt/`, such as `pt/llms.txt`.

## How to ask

Give the address, or the files, with the request:

```
Read https://wilderamorim.github.io/laravel-esignature/llms.txt and open the pages you need.

My application is in Laravel 13. When a contract is approved, send its PDF to the customer for
signature with elephpant/laravel-esignature, store the submission and handle an unknown outcome
without sending twice. Write the test with ESignature::fake(). Keep the Autentique sandbox on.
```

In an assistant that works inside your project, write the address of `llms.txt` in its instructions file, such as `AGENTS.md` or `CLAUDE.md`.

## Check what it wrote

- It must not call `submit()` again after an `UnknownOutcome`. See [Submitting](./submitting#when-the-outcome-is-unknown).
- Its tests need `ESignature::fake()`. `Http::fake()` does not reach this package. See [Testing](./testing).
- `sandbox` has to be in the configuration of each environment, and the sandbox still sends real email, WhatsApp and SMS.
- Keep the token in `.env`, and never paste it into a conversation with an assistant.

## What this is not

- [`llms.txt`](https://llmstxt.org) is a proposal for giving text to language models. It does not change your position in search.
- There is no MCP server. The files are plain text.
- The package does not use AI and sends your documents to the signature provider only.
