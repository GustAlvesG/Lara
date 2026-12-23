# Prompt — Lara Externos (portaria): liberação rápida e regra individual vencida

**Sistema externo:** Lara Externos (app da guarita / Monitor de Acesso).
**Data:** 23/12/2026.

---

Você é o agent Claude Code da aplicação Lara Externos. Em 23/12/2026 mudaram duas coisas no Lara,
no módulo Externos (terceirizados):

1. **Liberação rápida de funcionário.** No painel do Lara, a equipe agora libera um terceirizado
   (hoje, amanhã ou um período, com horário opcional) direto da lista de Empresas, sem abrir o
   perfil. Por trás, é a mesma **regra individual de inclusão** de sempre
   (`company_access_rules` com `company_worker_id`). A rota nova
   (`POST /company/{company}/worker/{worker}/rules/quick`) é tela do painel, com login de
   funcionário — **não é API e não é para o app chamar**.
2. **Regra individual vencida não bloqueia mais.** Antes, se o funcionário tivesse qualquer
   regra individual — mesmo vencida —, as regras da empresa deixavam de valer para ele, e uma
   liberação de um dia o deixava bloqueado para sempre. Agora só as regras individuais
   **vigentes pela data** substituem as da empresa; vencidas (ou que ainda vão começar) não
   contam, e ele volta às regras da empresa.

**Nenhuma API usada pela portaria mudou.** `/api/company-access/validate-access` e os
`register-*` têm o mesmo formato de pedido e de resposta. O que muda é só o resultado de
`allowed` em um caso: o funcionário que tinha apenas regras individuais vencidas e era barrado
passa a seguir as regras da empresa (pode passar a aparecer liberado).

O que você precisa fazer:

1. Procure no app alguma lógica própria que decida acesso de terceirizado olhando regras
   (cache local, modo offline, cálculo de "liberado" no cliente). Não deveria haver: quem decide
   é o Lara, pelo `allowed` da resposta.
2. Se houver, aplique a mesma régua: regras individuais só contam se hoje estiver entre
   `start_date` e `end_date` (sem `end_date` = sem fim); sem nenhuma vigente, valem as da empresa.
3. Se o app mostra textos de ajuda ao porteiro como "o funcionário tem regra individual, as da
   empresa não valem", ajuste para "regra individual **vigente**".
4. Fora isso, nada a mudar.

Como testar (no ambiente de homologação do Lara): crie pelo painel uma liberação rápida de
**hoje** para um terceirizado barrado e consulte o CPF no app — deve sair liberado. No dia
seguinte, o mesmo CPF deve seguir as regras da empresa (liberado se a empresa estiver liberada
naquele horário).

Ao terminar, atualize a documentação do app.
