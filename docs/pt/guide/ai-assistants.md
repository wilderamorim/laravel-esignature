---
description: Entregue esta documentação a um assistente de IA em texto, com llms.txt, um arquivo com tudo ou uma página por vez.
---

# Usar com assistentes de IA

Um assistente que escreve código para você responde melhor quando lê a documentação do pacote em vez de adivinhar. O build deste site grava uma cópia dele em Markdown.

::: warning Em desenvolvimento
Nada foi publicado ainda e este site não está no ar, então os endereços abaixo ainda não respondem. Até lá, entregue ao assistente os arquivos de [`docs/pt/guide`](https://github.com/wilderamorim/laravel-esignature/tree/main/docs/pt/guide) do repositório.
:::

## Os arquivos

| Arquivo | O que tem | Quando usar |
|---|---|---|
| `https://wilderamorim.github.io/laravel-esignature/pt/llms.txt` | A lista das páginas, com uma linha sobre cada uma | O assistente abre links e escolhe o que precisa |
| `https://wilderamorim.github.io/laravel-esignature/pt/llms-full.txt` | Todas as páginas num arquivo | Você anexa um arquivo, ou o assistente não abre links. É longo |
| Qualquer página com `.md` no fim | Só aquela página | Você já sabe o assunto |

O endereço de uma página em Markdown é o da página mais `.md`:

```
https://wilderamorim.github.io/laravel-esignature/guide/submitting.md
```

Os arquivos em português ficam em `pt/`, como em `pt/llms.txt`.

## Como pedir

Passe o endereço, ou os arquivos, junto com o pedido:

```
Read https://wilderamorim.github.io/laravel-esignature/llms.txt and open the pages you need.

My application is in Laravel 13. When a contract is approved, send its PDF to the customer for
signature with elephpant/laravel-esignature, store the submission and handle an unknown outcome
without sending twice. Write the test with ESignature::fake(). Keep the Autentique sandbox on.
```

Num assistente que trabalha dentro do seu projeto, escreva o endereço do `llms.txt` no arquivo de instruções dele, como `AGENTS.md` ou `CLAUDE.md`.

## Confira o que ele escreveu

- Ele não pode chamar `submit()` de novo depois de um `UnknownOutcome`. Veja [Envio](./submitting#quando-o-resultado-e-desconhecido).
- Os testes precisam de `ESignature::fake()`. O `Http::fake()` não alcança este pacote. Veja [Testes](./testing).
- O `sandbox` precisa estar na configuração de cada ambiente, e o sandbox continua enviando e-mail, WhatsApp e SMS de verdade.
- Guarde o token no `.env` e nunca o cole numa conversa com um assistente.

## O que isto não é

- O [`llms.txt`](https://llmstxt.org) é uma proposta para entregar texto a modelos de linguagem. Ele não muda a sua posição na busca.
- Não há servidor MCP. Os arquivos são texto puro.
- O pacote não usa IA e só envia os seus documentos ao provedor de assinatura.
