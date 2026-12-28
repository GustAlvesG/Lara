# Prompt — Lara Externos (portaria): locais de acesso (Clube e Parque Aquático)

**Sistema externo:** Lara Externos (app da guarita / Monitor de Acesso em Python).
**Data:** 24/12/2026.
**Regras no Lara:** `docs/funcionalidades/locais-de-acesso.md` e `docs/company-access-control.md` (seção "Locais de acesso").

---

Você é o agent Claude Code da aplicação Lara Externos (o Monitor de Acesso da guarita). Em
24/12/2026 o Lara passou a ter **locais de acesso**. Hoje são dois:

| Código | Nome | O ingresso entra… |
|---|---|---|
| `clube` | Clube | uma vez por dia (entrou, queimou) |
| `parque_aquatico` | Parque Aquático | quantas vezes quiser (entra, sai e volta) |

O Parque **inclui** o Clube: quem é liberado para o Parque também entra no Clube; quem é só do
Clube é **negado** no Parque. Terceirizado, freelancer e liberação pontual entram e saem nos
dois locais enquanto valem. A guarita do Parque vai rodar **outra instalação** deste app, com
**token próprio** (Administração › Integrações, escopo `portaria`), mas **quem escolhe o local é
o operador**: o local não fica preso ao token.

## O que mudou na API (`/api/company-access/*`)

1. **Novo:** `GET /api/company-access/areas` → os locais ativos, para montar o seletor:

   ```json
   { "areas": [
       { "code": "clube", "name": "Clube", "single_entry": true, "includes": [] },
       { "code": "parque_aquatico", "name": "Parque Aquático", "single_entry": false, "includes": ["clube"] }
   ] }
   ```

2. **Campo novo no pedido de todas as chamadas** (`validate-access`, `register-access`,
   `register-worker-access`, `register-freelancer-access`, `register-one-off-access`,
   `register-ticket-access`): `access_area` (o `code` do local escolhido). **Opcional**: sem ele,
   o Lara usa `clube` — a versão atual do app continua funcionando igual. Código que não existe
   (ou local desativado) = **HTTP 422**.

3. **Resposta:** ganha `access_area: { "code", "name" }` no nível de cima (o local que o Lara
   usou). Cada item de `workers` ganha:
   - `areas`: os locais que a pessoa tem **agora** (ex.: `["clube", "parque_aquatico"]`; vazio
     quando não tem liberação nenhuma);
   - `areas_label`: o texto pronto ("Clube + Parque Aquático"), ou `null`;
   - `allowed` passa a valer **para o local da consulta**.

4. **Motivos novos** (`reason`):
   - `area_not_allowed` — tem liberação (regra, contrato ou liberação pontual), mas não para este
     local. Vem também `area_message` ("Liberado só para: Clube.").
   - `ticket_area_not_allowed` — o ingresso não vale neste local (a mensagem vem em
     `ticket.message`: "Este ingresso vale só para: Clube.").

5. **Liberação pontual:** não se gasta mais. Vale o dia todo, entra e sai. O motivo
   `one_off_access_used` deixou de sair (só aparece em registros antigos). `one_off.used_at`
   passou a ser a hora da **primeira** entrada.

6. **Ingresso:** no `clube`, igual a antes (uma entrada por dia; a segunda dá
   `ticket_already_used`). No `parque_aquatico`, o ingresso que vale para o Parque e está na
   janela de entrada sai **sempre** `allowed: true` e cada registro grava mais uma entrada; o
   status do ingresso não muda e não importa se entrou no Clube.

7. Carro de aplicativo (`uber-waiting`, `register-uber-request-access`, placa) **não mudou**.

## O que você precisa fazer

1. **Seletor de local no menu de contexto**, e **não** na tela principal: um item "Portaria"
   (ou "Local da portaria") no menu de contexto do app, com um submenu montado com `GET /areas`
   (um item por local, com marca no que está ativo). Na tela principal **não há botão nem
   seletor**: no máximo o nome do local ativo como texto, sem clique (ex.: "Portaria: Parque
   Aquático" no cabeçalho), para o porteiro conferir de relance. Trocar o local é coisa de
   configurar a instalação, não do dia a dia, por isso fica fora da tela. Guarde a escolha
   localmente (arquivo de configuração ou equivalente) para sobreviver a reinício; padrão
   `clube`.
2. Mande `access_area` com o local escolhido em **toda** chamada de consulta e registro listada
   acima.
3. Mostre, em cada pessoa, os locais (`areas_label`). Quando `reason` for `area_not_allowed` ou
   `ticket_area_not_allowed`, mostre em vermelho "Não liberado para <local>. Vale só: <areas_label>".
4. Ajuste textos de ajuda: liberação pontual "vale o dia todo"; ingresso "no Clube, uma entrada;
   no Parque, entra e sai".
5. Se o app tiver alguma lógica local de "já usou" para liberação pontual ou ingresso (cache,
   modo offline), tire a da liberação pontual e, no ingresso, aplique só no `clube`.
6. **Não fixe a lista de locais no app**: desde 24/12/2026 o Lara cadastra locais pela tela
   Externos › Locais de Acesso, então `GET /areas` pode trazer outros além de Clube e Parque.
   Recarregue a lista ao abrir o app e ao abrir o item "Portaria" do menu de contexto. Um local
   novo de ingresso com `single_entry: true` (que não é o Clube) aceita uma entrada por dia; a
   segunda vem negada com `ticket_already_used`, como no Clube.
7. Trate o 422 de `access_area` (local desconhecido): recarregue `/areas` e peça ao operador para
   escolher de novo pelo item "Portaria" do menu de contexto.

## Como testar (homologação do Lara)

- Terceirizado com regra só do Clube: no `clube` sai liberado; no `parque_aquatico` sai negado
  com `area_not_allowed`. Marque **Parque Aquático** na regra pelo painel e consulte de novo: sai
  liberado nos dois.
- Liberação pontual: registre duas vezes no mesmo dia — as duas liberadas.
- Ingresso de um evento com Parque: registre no Parque três vezes (todas liberadas) e no Clube
  duas (a segunda negada, `ticket_already_used`).
- Chamada sem `access_area`: igual a antes (Clube).
