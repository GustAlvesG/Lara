# Prompt — NextJS (site): ingressos com locais de acesso (v15)

**Sistema externo:** NextJS (site de vendas — Ingressos).
**Data:** 24/12/2026.
**Regras no Lara:** `docs/funcionalidades/locais-de-acesso.md`; histórico completo em `docs/funcionalidades/ingressos-site-prompt.md` (v15).

---

Você é o agent Claude Code do site Next.js. Aplique a atualização abaixo (depois da v14).

### Início da atualização v15

O Lara passou a ter **locais de acesso**: **Clube** e **Parque Aquático**. Cada tipo de
ingresso diz onde entra (o do tipo, senão o do evento; nenhum = só o Clube). Quem vale para o
Parque também entra no Clube. **No Clube o ingresso entra uma vez por dia; no Parque Aquático,
entra, sai e volta** quantas vezes quiser dentro do horário de entrada.

**Nenhuma rota nova, nenhum `reason` novo no site, nada muda na compra.** Só um campo novo:

1. `areas` em cada item de `types` de `GET /api/tickets/events` e `GET /api/tickets/events/{id}`
   (e nas versões `.../member`), e em cada ingresso (`tickets[]` dos pedidos e de "meus
   ingressos"):

   ```json
   "areas": [
     { "code": "clube", "name": "Clube", "single_entry": true },
     { "code": "parque_aquatico", "name": "Parque Aquático", "single_entry": false }
   ]
   ```

   Sempre vem pelo menos o Clube. `single_entry: false` = "entra e sai".

2. No card do tipo de ingresso (vitrine do evento e escolha do ingresso), quando `areas` tiver
   mais de um local, mostre um selo discreto, por exemplo "Inclui Parque Aquático". Com só o
   Clube, não mostre nada (é o de sempre).
3. No ingresso (tela do pedido, "meus ingressos", e-mail/PDF se o site gerar), mostre
   "Vale para: Clube + Parque Aquático" quando houver mais de um local, e a regra em uma linha:
   "No Parque Aquático você pode entrar e sair quantas vezes quiser."
4. Não use `areas` para decidir venda, preço ou disponibilidade: é só informação.
5. Não fixe nomes de local no site: o Lara cadastra locais novos pela tela (desde 24/12/2026).
   Monte o selo e o "Vale para" com os `name` que vierem (ex.: "Inclui Parque Aquático" = os
   locais além do Clube). A linha "entra e sai" vale para cada local com `single_entry: false`.

Teste: um evento com o tipo "Passaporte com Parque" (Parque Aquático marcado no tipo, no Lara) e
o tipo "Pista" (sem local): o primeiro mostra o selo e "Vale para: Clube + Parque Aquático"; o
segundo não muda nada.

### Fim da atualização v15
