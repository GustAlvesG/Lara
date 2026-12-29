# Retorno do Lara — Plataforma HAL (Django), login integrado

> Sistema externo: **Plataforma HAL** (Django). Resposta do Lara ao pedido "O que preciso que você faça"
> (itens 1 a 6), de 28/12/2026. Complementa `docs/prompts/Django/sso-plataforma-prompt.md`, que continua
> sendo o contrato. Este texto não tem segredo: o token vai direto da TI para quem cuida do `.env` da
> Plataforma.

## Resumo do que mudou em relação ao seu pedido

- O sistema se chama **HAL**, não Clubix. As permissões finais são **`hal.atendimento`, `hal.editor` e
  `hal.admin`** (não `clubix.*`). Troque os nomes no código e nos testes da Plataforma.
- **Acesso total continua recebendo todas as permissões**, inclusive `hal.*`, por decisão do clube. Quem tem
  acesso total no Lara entra como **Admin** no HAL. O contrato não mudou.
- **Recomendação:** case o setor pelo **`id`**, não pelo `name`, porque o nome pode ser renomeado na tela.
- **A conferência agora renova a sessão do Lara:** usar o HAL conta como usar o Lara. Em troca, a conferência
  só pode sair de requisição de verdade da pessoa, nunca de polling (item 5.6). O formato da API não mudou.

## 1. Endereços e .env do Lara

- No `.env` do Lara (aplicado pela TI no servidor, seguido de `php artisan config:cache`):
  ```
  SSO_CALLBACK_URL=http://192.168.10.18/sso/callback/
  SSO_BACKCHANNEL_LOGOUT_URL=http://192.168.10.18/sso/backchannel-logout/
  SSO_POST_LOGOUT_URL=http://192.168.10.18/
  SSO_APP_NAME=HAL
  ```
- **HTTP no IP interno:** o Lara aceita. Não exige HTTPS nem tem lista de domínios permitidos. O redirect vai
  sempre ao `SSO_CALLBACK_URL` configurado, nunca a um endereço vindo da requisição. Para produção,
  recomendamos HTTPS, porque o código de uso único e o `sid` trafegam na URL e no corpo.
- **Origem do aviso de saída:** o `POST` sai do servidor do Lara, **IP `192.168.10.10`**. A TI precisa liberar
  `192.168.10.10` → `192.168.10.18:80`.

## 2. Token e LARA_URL

- **`LARA_URL=https://lara.clubedosfuncionarios.com.br`** (sem barra no fim).
- O token aparece no Lara com o escopo **"Plataforma HAL (login integrado)"**. O nome mudou, mas a chave do
  escopo continua `sso`, então um token gerado antes da troca continua valendo.
- **Teste de rede antes de tudo:** o servidor da Plataforma (`192.168.10.18`) precisa resolver e alcançar
  esse domínio por HTTPS. Do servidor da Plataforma, rode:
  ```
  curl -sS -o /dev/null -w "%{http_code}\n" https://lara.clubedosfuncionarios.com.br/api/sso/sessions/teste
  ```
  - Resposta esperada sem token: `401`. Essa chamada aparece uma vez na lista "Chamadas sem token" da tela
    Integrações do Lara; é esperado.
  - Se não resolver o nome, ou se der erro de certificado, é com a TI (DNS interno ou cadeia do certificado).
    Não desligue a verificação de certificado no Django.

## 3. Permissões do HAL no Lara

| Permissão | Rótulo no Lara (grupo "HAL") | Nível na Plataforma |
|---|---|---|
| `hal.atendimento` | Entrar na Plataforma HAL e atender (nível Atendente; cria o usuário lá no primeiro acesso) | Atendente |
| `hal.editor` | Nível Editor na Plataforma HAL: atende e publica avisos | Editor |
| `hal.admin` | Nível Admin na Plataforma HAL: configurações, usuários, fluxos, créditos e relatórios | Admin |

- Vale a mais alta: `hal.admin` > `hal.editor` > `hal.atendimento`. O Lara não confere essas permissões, só as
  repassa em `user.permissions`.
- Elas entram no banco pelo seed do próximo deploy do Lara. Nascem sem setor e não foram concedidas a ninguém.
- **Acesso total:** hoje **14 pessoas** estão em setores de acesso total (Diretoria, Gerência e TI). Todas
  recebem `hal.admin`. Para uma delas entrar com nível menor, o administrador do Lara nega `hal.admin` a essa
  pessoa na tela Usuários. A negação vence tudo, e o `user.permissions` deixa de trazer `hal.admin`.
- **Como o administrador do Lara concede:**
  - **Por setor:** tela Setores, para todos do setor ou só para os coordenadores.
  - **Por pessoa:** tela Usuários, como permissão individual. Na mesma tela também se nega.
  - Não existe papel além de "só coordenadores". Coordenador não libera permissão para ninguém.
- **Para a Plataforma:** a pessoa entra se tiver qualquer uma das três. Se não tiver nenhuma, mostre
  "sem acesso" e não crie o usuário. Isso vale também para quem já está cadastrado na Plataforma: perdeu as
  três no Lara, perde o acesso na próxima conferência.

## 4. Setores com pessoas ativas

| id | name | coord. | colab. |
|---|---|---|---|
| 1 | Atendimento | 1 | 8 |
| 2 | Comercial | 4 | 8 |
| 3 | Gerência (acesso total) | 2 | 0 |
| 4 | Contabilidade | 3 | 6 |
| 5 | Esporte | 2 | 4 |
| 6 | Diretoria (acesso total) | 1 | 9 |
| 7 | RH | 1 | 2 |
| 8 | Manutenção | 0 | 3 |
| 9 | Finanças | 0 | 4 |
| 11 | Social | 1 | 4 |
| 12 | Portaria | 1 | 0 |
| 13 | TI (acesso total) | 1 | 2 |

O `name` vem sem o "(acesso total)": essa marcação está só na tabela. Almoxarifado (10) e Marketing (14) existem,
mas não têm pessoas ativas.

**Casamento com os departamentos da Plataforma:**
- **Batem exatamente:** TI (13) e Esporte (5).
- **Parecidos:**
  - Financeiro → no Lara há **Finanças** (9) e **Contabilidade** (4). Decida qual dos dois, ou os dois.
  - Secretaria → no Lara é **Atendimento** (1).
- **Sem setor no Lara:** Achados e Perdidos e Carro de Aplicativo.
- **Uma pessoa pode estar em vários setores:** a matrícula 11882, por exemplo, está em seis. A Plataforma
  precisa de uma regra para escolher o departamento: o primeiro que casar, todos, ou uma prioridade fixa.
- **O nome não é estável:** pode ser renomeado na tela Setores. Por isso, guarde no Django um mapa
  `id do setor do Lara → departamento`, configurável pelo Admin da Plataforma. O `id` nunca muda.

## 5. Respostas sobre o contrato

1. **Matrícula:** string de até 5 caracteres e **pode ser nula**. Hoje 7 das 60 pessoas ativas não têm. É única
   no banco, inclusive entre usuários excluídos, e só é reaproveitada se a antiga for apagada ou trocada. Pode
   ser alterada na tela Usuários e no Perfil da própria pessoa. A matrícula serve para a ligação no primeiro
   login; depois, a ligação é pelo `user.id`.
2. **E-mail:** obrigatório e único, nunca nulo nem repetido. Pode ser alterado.
3. **`sid`:** 48 caracteres, só `A-Za-z0-9`.
4. **Conferência:** os dados são recalculados na hora, sem cache no Lara. Perder uma permissão, mudar de setor
   ou ser desativado aparece na próxima conferência, ou seja, em até 60 s com o cache de vocês.
5. **Valores de `reason`** quando `active:false`:
   - `saiu_do_lara`
   - `saiu_da_plataforma`
   - `sessao_do_lara_encerrada`: a sessão venceu por falta de uso ou sumiu.
   - `usuario_inativo`: usuário excluído, cancelado, suspenso ou expirado.
   - `desconhecida`
   - Trate qualquer outro valor como inativo.
6. **Duração da sessão:** 120 minutos sem uso. A conferência com `active: true` **renova** a sessão do Lara:
   usar o HAL conta como usar o Lara. Quem trabalha só no HAL não cai, e a pessoa cai quando fica 2 h sem
   usar nenhum dos dois. Sessão já vencida não volta. Quando cair, ela entra de novo pelo Lara, e a senha
   (se for pedida) é digitada no Lara.
   - **Condição, para não manter a sessão viva para sempre:** chame a conferência só em requisição de verdade
     da pessoa, no middleware, como no contrato. Polling de fundo, atualização automática da tela de
     atendimento, websocket e health check **não** podem disparar a conferência. Se a tela de atendimento
     se atualiza sozinha, marque essas requisições para o middleware pular a conferência, por exemplo com um
     header ou um caminho próprio.
7. **Aviso de saída:**
   - `POST` com `Content-Type: application/json` e corpo `{"sid": "<sid>"}`, sem autenticação. Por isso,
     confira o `sid` em `GET /api/sso/sessions/<sid>` antes de agir.
   - Timeout de 3 s (2 s para conectar), uma tentativa, sem repetição.
   - Só é disparado quando a pessoa sai do Lara pelo botão Sair. Sessão vencida e usuário desativado aparecem
     só na conferência.
8. **Código repetido e limite:**
   - O código usado pela segunda vez (ou vencido) dá `422` com "Código inválido, vencido ou já usado.".
   - O limite é de **600 chamadas por minuto**, somando `exchange` e `sessions`, contadas por IP de origem.
     O servidor da Plataforma inteiro conta como um só. Acima disso, `429`: espere e tente de novo, sem laço
     apertado.
9. **Token:**
   - Com o escopo "Plataforma HAL (login integrado)", o token só alcança `exchange` e `sessions/<sid>`.
   - Revogar ou rotacionar o token não mexe nas sessões. Na rotação, o token novo e o antigo convivem por
     alguns dias.
   - Com o token revogado, a conferência dá `401` e vale a regra de 5 minutos de vocês.
10. **Pessoa já logada no Lara:** o `/sso/entrar` volta direto ao callback, sem pedir senha.

## 6. Contas para teste

| Matrícula | Existe e está ativa | Setor | Nível no HAL hoje |
|---|---|---|---|
| 11882 | sim | Comercial, Gerência, Contabilidade, Esporte, Social e TI (coordenadora em todos) | Admin |
| 12180 | sim | TI (colaboradora) | Admin |
| 12181 | sim | TI (colaboradora) | Admin |

As três entram como Admin por estarem em setores de acesso total. É o comportamento decidido.

**Contas de teste** (o administrador do Lara cria; nenhuma conta real é alterada):
- Crie dois usuários na tela Usuários, com matrícula fictícia livre (por exemplo `99001` e `99002`), e-mail
  de teste e nenhum setor de acesso total.
- Conceda `hal.atendimento` a um e `hal.admin` ao outro, como **permissão individual**.
- Para testar o casamento de departamento, coloque os dois num setor sem outras permissões relevantes, ou
  crie um setor de testes.
- Depois dos testes, exclua as contas ou retire as permissões.

## O que ajustar na Plataforma

1. Renomeie `clubix.*` para `hal.*` em código, configuração e testes.
2. Configure `LARA_URL=https://lara.clubedosfuncionarios.com.br` e rode o `curl` do item 2 antes do primeiro
   login.
3. Case o setor pelo `id`, com um mapa configurável, e defina a regra para quem tem vários setores.
4. Trate `matricula` nula: a pessoa sem matrícula só se liga a um cadastro antigo da Plataforma manualmente,
   ou entra como usuário novo se tiver `hal.atendimento` ou maior.
5. Confira o `sid` antes de agir no aviso de saída, e trate `reason` desconhecido como inativo.

## Não fazer

- Não registre o código, o `sid` nem o token em log, e não os cole em conversa.
- Não crie login por senha contra o Lara: a Plataforma nunca vê senha.
- Se algo no contrato precisar mudar, descreva a mudança e espere a resposta do Lara antes de implementar.
