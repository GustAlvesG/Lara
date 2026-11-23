# Prompt para o agent do site (Next.js) — Ingressos: sessões, fim da venda da diária e código novo

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 23/11/2026. É a **atualização v9** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v9).

---

O primeiro evento com ingressos (Clínica de Tênis, 20 e 21/11/2026) mostrou três problemas. O
Lara mudou a API para resolver os três. Tudo é **aditivo**: nenhum campo saiu e nenhum mudou de
tipo. Ajuste o site como abaixo.

## 1. Sessões: vários horários no mesmo dia

O evento tinha uma sessão na sexta e quatro no sábado (9h, 10h30, 14h e 15h30). O site mostrou
cinco "dias", como se fossem cinco datas diferentes.

No Lara, cada sessão continua sendo um item de `days` (com diária, lotação e entrada próprias).
O que muda: quando dois ou mais itens de `days` começam na **mesma data**, eles são **sessões**
daquela data. A API agora diz isso.

Cada item de `days` (no evento, no tipo e no ingresso) ganha:

| Campo | Exemplo | O que é |
|---|---|---|
| `date` | `"2026-11-21"` | A data do início (para agrupar). |
| `date_label` | `"Sáb 21/11"` | A data para exibir. |
| `time_label` | `"09:00–10:30"` | O horário (o fim leva a data se passar da meia-noite). |
| `is_session` | `true` | Há outro dia/sessão do evento na mesma data. |
| `closed` | `false` | O dia ou sessão já terminou. |

O `label` passa a levar o horário quando é sessão: `"Sáb 21/11 · 09:00–10:30"` (ou
`"Manhã (21/11 · 09:00–10:30)"` quando a sessão tem nome). Fora de sessão, segue como antes
(`"Sáb 21/11"`).

O evento (`GET /api/tickets/events` e `GET /api/tickets/events/{id}`) ganha:

```json
"dates": [
  { "date": "2026-11-20", "label": "Sex 20/11", "days": [1] },
  { "date": "2026-11-21", "label": "Sáb 21/11", "days": [2, 3, 4, 5] }
]
```

`days` traz os ids de `days[]` daquela data, na ordem do horário.

**No site:**

1. Monte a escolha em dois passos quando houver sessão: **data** (de `dates`) e depois
   **horário** (os `days` daquela data, mostrando `time_label`). Data com um item só (`days` de
   tamanho 1) é um dia comum: escolha direta, como hoje.
2. Nos tipos de ingresso, agrupe as diárias pela data (`day_id` → `days[].date`) e mostre o
   horário. Escreva "sessão" ou "horário" no lugar de "dia" quando `is_session` for `true`.
3. A mesma pessoa **pode** comprar mais de uma sessão da mesma data (o "um por CPF" vale por
   sessão). Não bloqueie isso no site.
4. No ingresso (pedido, "Meus ingressos", e-mail na tela), mostre data **e** horário da sessão.

## 2. A diária deixa de ser vendida quando a sessão termina

Uma pessoa comprou, no sábado às 00h22, o ingresso da sessão de sexta às 18h (que tinha
terminado às 20h). Agora o Lara **não vende a diária depois do fim do dia ou sessão dela**. O
passaporte e o evento sem dias continuam até `sales_ends_at` do evento.

Cada item de `types[]` ganha:

| Campo | O que é |
|---|---|
| `session_closed` | `true` = a sessão (ou o dia) da diária já terminou. `available` vem `false` e `lot` e `next_lot` vêm `null`. |
| `sales_ends_at` | Até quando o tipo vende (ISO 8601): o fim da sessão, para a diária; o `sales_ends_at` do evento, para os outros. |

Recusa nova na criação do pedido (`POST /api/tickets/events/{id}/orders` e
`/guest-orders`):

| `reason` | HTTP | Quando | No site |
|---|---|---|---|
| `session_closed` | 409 | A diária é de sessão (ou dia) que já terminou (`context.type_id`, `context.day_id`) | "Esta sessão já terminou." Recarregue o evento e tire o tipo do carrinho. |

O pagamento de um pedido que venceu o prazo **e** cuja sessão terminou nesse meio-tempo é
recusado com o `hold_expired` de sempre (o site estorna, como já faz).

**No site:**

1. Tipo com `session_closed: true`: mostre "Sessão encerrada", sem botão de compra (ou
   esconda). Data em que todas as sessões fecharam: "Encerrado".
2. Se o site guarda o carrinho, revalide antes de pagar: um tipo pode fechar enquanto a pessoa
   escolhe. Trate `session_closed` como acima.
3. Se houver cache (ISR/revalidate) da página do evento, garanta que ele não passe do
   `sales_ends_at` do tipo mais próximo (revalide ao passar desse horário).

## 3. Código do ingresso mais fácil de digitar

O código `ING-XXXXXXXX` misturava letras e números, e os porteiros não conseguiam digitar. Os
ingressos novos vêm com **as iniciais do evento + 5 números**: `CT-48291` ("Clínica de Tênis").
As duas letras saem das duas primeiras palavras do nome, sem "de", "da", "dos", "e" e sem
números. Os ingressos antigos (`ING-…`) continuam válidos e continuam vindo como estão.

**No site:**

1. Não valide o formato do `code` (nada de regex `^ING-`). Mostre o que vier.
2. Mostre o código **grande**, em fonte monoespaçada, abaixo do QR, com um respiro entre as
   letras e os números (`CT-48291`). Se couber, a dica: "Na portaria, informe o código ou só os
   5 números."
3. O QR continua sendo o próprio código (já vem pronto em `qr_code`).

## O que não muda

- Rotas, autenticação, `api_token`, o JWT do sócio, os outros campos e as outras recusas.
- O dashboard do site (`/api/dashboard/tickets/*`) não mudou.

## Como testar (homologação)

1. Crie no Lara um evento com uma sessão numa data e duas sessões na data seguinte, um tipo
   para cada sessão, e publique.
2. A vitrine mostra duas datas; a segunda abre os dois horários.
3. Com o relógio do servidor depois do fim da primeira sessão (ou um evento de teste que
   termine em minutos), o tipo da primeira aparece "Sessão encerrada" e o pedido dele recebe
   `session_closed`.
4. Compre um ingresso: o código vem como `XX-12345`, grande, abaixo do QR.
