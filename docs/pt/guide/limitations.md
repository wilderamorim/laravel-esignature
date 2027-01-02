---
description: O que o Laravel eSignature não faz e o que ainda não foi verificado.
---

# Limitações

Esta página lista o que o pacote não faz e o que não foi verificado.

## Fora da versão 0.1

- Provedores além da Autentique. A D4Sign está planejada para a 0.2, e [o driver dela](./d4sign) por enquanto envia, retoma e consulta documentos.
- Mais de um arquivo por pedido, e HTML ou Markdown como entrada.
- Posição da assinatura, templates, assinatura embutida, biometria, verificação por SMS e certificado ICP-Brasil.
- Endosso em branco e em preto, lembretes e gestão de organização.
- Cancelar um documento. Faça no painel do provedor.
- Banco de dados, job em fila ou retentativa automática. A sua aplicação guarda o que precisa e decide quando tentar de novo.

## D4Sign

- Só convite por e-mail, todos de uma vez: sem WhatsApp, SMS, link nem ordem de assinatura. Sem CPF de signatário.
- Ainda não baixa, não cancela e não recebe webhooks.
- O `resume()` sem id remoto compara só o nome, e pode não ver um documento em pasta ou além de 10 páginas.
- Se uma chamada consome cota ou crédito não está confirmado. A [página da D4Sign](./d4sign#testado-e-não-confirmado) lista o que não foi visto.

## Webhooks

O pacote não reordena nem deduplica eventos: quem faz isso é a sua aplicação, como explica [Webhooks](./webhooks#escrever-o-listener). O webhook não tem data assinada, então um capturado continua válido. Webhooks de membro e o formato de formulário do endpoint não são lidos.

## Retomada

O `resume()` nunca adota um documento. Ele lê só a primeira página da busca, enxerga só a pasta do pedido e valida o pedido de novo, então um pedido com prazo vencido precisa ser montado de novo sem o `expiresAt()`. Veja [Envio](./submitting#retomar).

## Não verificado

Os testes com a Autentique foram feitos no sandbox dela, com uma conta gratuita, em 29/12/2026 e 30/12/2026. Produção e planos pagos não foram testados.

- A Autentique não confirma a entrega do SMS: `delivered` fica vazio mesmo quando a mensagem chega. Não se viu assinatura a partir de um SMS, mas a assinatura pelo WhatsApp funcionou.
- Um signatário por [WhatsApp ou SMS](./autentique#whatsapp-e-sms) com nome foi testado pelo WhatsApp, e o nome voltou na consulta e na listagem do documento. Nome com SMS não foi enviado, e nenhum webhook de signatário por telefone foi observado.
- Se um convite por WhatsApp ou SMS consome crédito: o saldo não mudou nos testes, o que não prova que seja grátis.
- Não há garantia de que o CPF enviado com o signatário restrinja quem assina: num teste em sandbox, uma conta com outro CPF assinou. Signatário sem conta não foi testado.
- Num documento sequencial, só o convite do primeiro signatário foi observado, não o do seguinte depois que ele assina.
- O `Completed` vem dos contadores. No sandbox, foi visto com um signatário e com dois assinando em paralelo. Três ou mais signatários e a assinatura em ordem não foram vistos.
- Se o [HTTP 429](./errors) sempre impede a criação do documento. Confira com `resume()` antes de reenviar.
- `signature.delivery_failed`, `document.deleted` e `signature.deleted` não foram observados. São lidos como o provedor os documenta.
- `document.finished` foi visto uma vez, com um signatário, e `signature.rejected` uma vez.
- Quantas vezes e com que intervalo a Autentique repete um webhook. Uma repetição, cerca de dois minutos depois, foi observada em dois eventos.
- Um webhook de signatário por link sem usuário só foi visto na criação da assinatura.

## Downloads

O [limite de download](./status-and-download) é de 20 MiB por arquivo por padrão, independentemente do limite de envio. A aplicação precisa de memória suficiente para a string devolvida.

## Integridade do arquivo

O pacote registra o SHA-256 dos bytes que você entrega a ele, e só isso. Ele não compara com o que o provedor armazena, e o provedor pode reescrever o arquivo que recebe. Se você precisa de prova, guarde o seu arquivo original e o assinado que baixar.

## Validade jurídica

O pacote não classifica a assinatura por nível jurídico e não afirma nada sobre a validade dela.

## Dado pessoal em dumps e logs

`var_dump()`, `print_r()`, `dump()` e `dd()` mascaram o dado pessoal e o link de assinatura de signatários e estados de signatário, a resposta crua do provedor no pedido remoto, o corpo cru de um evento de webhook e o conteúdo de um documento criado com `fromContents()`. No `dump()` e no `dd()`, quem faz isso é o service provider do pacote, que o Laravel registra sozinho.

As propriedades públicas continuam com os valores reais, então outras formas de ler um objeto os mostram:

- `var_export()`, `json_encode()` e qualquer log que use um deles;
- `dump()` e `dd()` sem o service provider, por exemplo se você desligar a descoberta dele e não registrar;
- uma ferramenta que mantenha o próprio cloner do VarDumper, criado antes de o provider do pacote rodar.

```php
use ElePHPant\ESignature\Data\Signer;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

$signer = new Signer(email: 'ann@example.com');
$dumped = (new CliDumper)->dump((new VarCloner)->cloneVar($signer), true); // what dump() and dd() show

echo json_encode([
    'print_r shows the address' => str_contains(print_r($signer, true), 'ann@example.com'),
    'dump shows the address' => str_contains((string) $dumped, 'ann@example.com'),
    'json_encode shows the address' => str_contains((string) json_encode($signer), 'ann@example.com'),
]);
```

```json
{
    "print_r shows the address": false,
    "dump shows the address": false,
    "json_encode shows the address": true
}
```

O `serialize()` deixa de fora a resposta crua e, numa submissão, tudo o que foi lido do provedor. Os outros objetos mantêm o que guardam:

- um `Signer` ou `SignatureRequest` serializado leva o dado pessoal dos signatários, e o pedido leva o conteúdo de um documento criado com `fromContents()`;
- um `SignerState` serializado leva o dado pessoal e o link de assinatura daquele signatário, e um `RemoteRequest` leva todos os estados de signatário dele. O mesmo vale para um [evento de webhook](./webhooks) que leve um dos dois.

Trate o payload da fila como sensível.
