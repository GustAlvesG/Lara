# Prompt para o agent do site Next.js: espaços sociais por "Calendário › Local"

**Sistema externo:** NextJS (site das Reservas: espaços sociais, churrasqueiras e salões)

## O que mudou no Lara (26/11/2026)

Hoje o site tem um caminho só para reservar espaço social: **Local › Calendário**. O sócio escolhe o grupo, depois o espaço, e só então vê o calendário daquele espaço (`GET /api/social/availability?place_id=&month=`).

O Lara ganhou dois endpoints para um segundo caminho, **Calendário › Local**: o sócio escolhe primeiro a **data** num calendário que mostra quantos espaços estão livres em cada dia, e depois vê **todos os espaços** daquele dia, com os livres em primeiro lugar. **Os dois caminhos devem existir no site.** O atual continua igual e não muda nada nele.

A pré-reserva continua sendo o `POST /api/social/bookings` de sempre, com `place_id` e `date`. O resto do fluxo (formulário do evento, itens, convidados, pagamento) também não muda.

No painel do Lara, o antigo menu "Reservas" virou dois módulos, **Quadras** e **Espaços Sociais**. Isso não afeta o site: nenhuma rota da API mudou de nome.

## Autenticação

É a mesma do resto do `/api/social/*`: `Authorization: Bearer <api_token do site>` e `Session: <login_token do sócio>`. Sem `Session` válida, a resposta é 400/401, como nos outros endpoints. As chamadas saem do **servidor do Next**, como as que já existem. O navegador não alcança o Lara.

## Endpoints novos

### 1. Livres por dia no mês

`GET /api/social/calendar?month=2026-11` (opcional: `&place_group_id=3` para olhar um grupo só)

```json
{
  "month": "2026-11",
  "place_group_id": null,
  "days": [
    { "date": "2026-11-01", "available": 0, "total": 5 },
    { "date": "2026-11-14", "available": 2, "total": 5 },
    { "date": "2026-11-15", "available": 5, "total": 5 }
  ]
}
```

- `days` traz **todos** os dias do mês, em ordem.
- `total` é o número de espaços sociais **ativos** (do grupo, se `place_group_id` veio), e `available` é quantos deles estão livres no dia.
- Um espaço conta como livre com a mesma régua do `/availability`: dentro da antecedência do grupo, num dia da semana em que o grupo abre, sem regra de bloqueio e sem reserva ativa nele nem num espaço ligado a ele.
- `available: 0` = não dá para escolher o dia. Mostre como indisponível (passado, fora da janela ou tudo reservado). O site não precisa saber o motivo.

### 2. Os espaços de um dia

`GET /api/social/availability/day?date=2026-11-14` (opcional: `&place_group_id=3`)

```json
{
  "date": "2026-11-14",
  "place_group_id": null,
  "places": [
    {
      "id": 12,
      "name": "Churrasqueira 21",
      "description": "…",
      "amenities": "fogão e geladeira",
      "image": "https://…",
      "price": 350.0,
      "capacity": 40,
      "max_guests": 15,
      "extra_guests": 5,
      "extra_guest_price": 15.0,
      "base_tables": 4,
      "base_chairs": 16,
      "event_duration_hours": null,
      "event_earliest_start": null,
      "event_latest_start": null,
      "photos": [ { "id": 41, "path": "images/galeria/12/Xk3a9.jpg", "thumb_path": "images/galeria/12/Xk3a9-thumb.jpg", "…": "…" } ],
      "group": { "id": 3, "name": "Churrasqueiras" },
      "status": "available"
    },
    {
      "id": 15,
      "name": "Salão Estrela",
      "…": "…",
      "group": { "id": 4, "name": "Salões" },
      "status": "reserved"
    }
  ]
}
```

- Cada espaço vem **no mesmo formato** do `GET /api/social/groups/{group}/places` (com `photos` só as visíveis, em ordem), mais `group` e `status`. Reaproveite o componente de cartão do espaço que o site já tem.
- `status` usa os valores do `/availability`: `available`, `reserved`, `blocked` e `out_of_window`.
- A ordem já vem pronta: primeiro os livres, depois os outros; dentro de cada parte, por grupo e nome.
- As fotos seguem a regra da galeria (`galeria-espacos-sociais-prompt.md`): monte o endereço com `path` e sirva pelo servidor do Next, nunca com um endereço do Lara no HTML.

### Erros

- `place_group_id` de um grupo que não existe ou não é social: **404** `{ "message": "Grupo não encontrado.", "reason": "place_not_social" }`.
- `month` fora do formato `YYYY-MM`, `date` fora do formato `YYYY-MM-DD` ou parâmetro faltando: **422** com o erro de validação de sempre.

## O que fazer no site

1. **Escolha do caminho.** Na entrada de espaços sociais, ofereça duas formas de começar, por exemplo duas abas ou dois botões: **"Escolher pelo espaço"** (o fluxo atual, Local › Calendário) e **"Escolher pela data"** (o novo, Calendário › Local). O fluxo atual continua idêntico.
2. **Calendário › Local, passo 1 (data):**
   - mostre o calendário do mês com `GET /api/social/calendar?month=`; troque de mês com setas (nova chamada a cada mês);
   - cada dia mostra quantos espaços estão livres ("3 livres"); dia com `available: 0` fica desabilitado;
   - opcional: um filtro de grupo (Churrasqueiras, Salões…) com os grupos do `GET /api/social/groups`, mandando `place_group_id`. O padrão é "Todos".
3. **Passo 2 (espaço):** ao clicar num dia, chame `GET /api/social/availability/day?date=` (com o mesmo `place_group_id`, se houver filtro) e liste os espaços em cartões com foto, nome, grupo, preço, capacidade e convidados incluídos.
   - `available`: botão **Reservar**, que leva ao formulário de pré-reserva que já existe, com `place_id` e `date` escolhidos. O sócio não escolhe a data de novo.
   - os outros status: mostre o cartão esmaecido, com o selo "Reservado", "Bloqueado" ou "Indisponível" e sem o botão. Se preferir, mostre só os livres, com um "ver também os indisponíveis".
4. **A partir daí é o fluxo de sempre:** limites do grupo (`GET /api/social/limits?place_group_id=`), horário de início quando o espaço tem `event_duration_hours`, itens e convidados, `POST /api/social/bookings`.
5. **Corrida:** entre ver o dia livre e enviar a pré-reserva, outro sócio pode reservar a mesma data. O `POST` continua recusando com `reason: date_unavailable` (409/422). Trate como já trata hoje: mensagem e volta à lista do dia, recarregada.
6. **Cache:** não guarde essas respostas por mais de alguns segundos. A disponibilidade muda a cada pré-reserva.

## Como testar

- Com dois espaços livres e um reservado no mesmo dia, o calendário mostra "2 livres" naquele dia, e a lista do dia traz os dois livres antes do reservado.
- Filtrando por grupo, o `total` cai para o número de espaços ativos daquele grupo.
- Um dia dentro da antecedência mínima do grupo aparece com `available: 0` e fica desabilitado.
- Reservar pela data e reservar pelo espaço levam ao mesmo formulário e ao mesmo `POST /api/social/bookings`.
