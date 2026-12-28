# Usuários, Setores e Permissões

## O que é

O controle de acesso do painel. Cada pessoa alcança o que os **setores** dela
alcançam, somado às **permissões individuais** que tiver, menos as
**permissões negadas** a ela. Três setores têm **acesso total**: Gerência,
Diretoria e TI.

### Permissão negada (desde 17/11/2026)

Na tela de Usuários, cada permissão de uma pessoa fica em **—** (segue o
setor), **Dar** ou **Negar**. Negar **vence tudo**: o setor (para todos ou só
coordenadores), a permissão individual e o **acesso total**. É o jeito de tirar
de alguém uma tela que o setor dá sem tirar a pessoa do setor.

- Mora em `user_permission_denials` (user_id, permission_id). Uma permissão não
  fica dada e negada ao mesmo tempo: o `AccessManager::syncUserPermissions`
  descarta a concessão quando vem nas duas.
- `UserAccess::allows()` recusa a negada antes de olhar o acesso total;
  `UserAccess::$permissions` já vem sem ela; `effectivePermissions()` dá o
  catálogo menos as negadas para quem tem acesso total.
- `AccessResolver::holderIds()` tira quem teve a permissão negada — a pessoa
  deixa de receber os avisos daquela permissão.
- Não alcança os **cargos** (aprovar lote, validar contrato, níveis da ordem de
  compra…), que não são permissões do catálogo.
- Trava: ninguém nega a si mesmo `usuarios.gerenciar` ou `setores.gerenciar`.
- Auditoria: `user.permissions_changed` ganhou `denied` e `undenied` nos detalhes.
- Coordenador em **Meu setor** não nega nada; só quem tem `usuarios.gerenciar`.

As roles do Spatie (`admin`, `secretaria`, `comercial`, `user`) não decidem mais
nada. Ver [Autenticação e Permissões](../04-autenticacao-e-permissoes.md#44-acesso-do-painel-setores-e-permissões)
para o mecanismo.

## Quem alcança o quê (matriz inicial)

A matriz nasce com a migration `sync_access_catalog` e é editada na tela de
Setores. "Secretaria" é o setor **Atendimento**; "Financeiro" é a
**Contabilidade** (e o setor **Finanças**, se existir, recebe o mesmo).

| Menu | Permissão | Setores |
|------|-----------|---------|
| InfoClube › Informações e Avisos | — (todo mundo logado) | — |
| InfoClube › criar/editar/excluir informação | `infoclube.editar` | Atendimento |
| InfoClube › Fila de Espera (não sócios: turmas, inclusão, ligações, saída da fila) | `infoclube.fila-espera` | nasce sem setor (desde 10/11/2026) — dar na tela de Setores |
| SIV › Busca | `siv.busca` | Atendimento, Portaria |
| SIV › Placas Diretoria | `siv.placas-diretoria` | Atendimento |
| SIV › Frota, Viagens, Veículos | `siv.frota`, `siv.viagens`, `siv.veiculos` | Atendimento, Portaria, Manutenção |
| Home Assistant | `home-assistant` | Atendimento |
| Quadras › Agendamentos (era Reservas até 26/11/2026) | `reservas.agendamentos` | Atendimento, Comercial |
| Financeiro › Reservas (e estorno) — era Reservas › Pagamentos | `reservas.pagamentos`, `reservas.pagamentos.estornar` | Atendimento, Contabilidade |
| Financeiro › Visão geral e Recebimentos (desde 13/11/2026) | `financeiro.recebimentos` | nasce sem setor — dar à Contabilidade na tela de Setores |
| Quadras e Espaços Sociais › Baixa manual de pagamento (pago fora da plataforma) | `reservas.pagamentos.baixa-manual` | nasce sem setor (desde 19/10/2026) — dar na tela de Setores |
| Espaços Sociais › Agenda e reservas (consultar, pré-reservar, convidados) — era Reservas › Espaços Sociais | `reservas.sociais` | nasce sem setor (desde 14/10/2026) — dar na tela de Setores |
| Espaços Sociais › Contrato, aprovar, recusar e cancelar | `reservas.sociais.aprovar` | nasce sem setor — dar na tela de Setores |
| Externos › Empresas e Monitor de Acesso | — (todo mundo logado) | — |
| Externos › Liberação Pontual | `externos.liberacao-pontual` | Atendimento |
| Externos › Histórico | `externos.historico` | Atendimento, Portaria |
| Externos › Carros de Aplicativo (e a fila "Aguardando Motorista", por dentro) | `externos.carros-aplicativo` | Atendimento, Portaria |
| HAL (IA) | `lara` | TI (acesso total) |
| Bot WhatsApp › Fluxos | `bot-whatsapp` | Atendimento, **só coordenador** |
| Bot WhatsApp › Transferências e encerramentos | `bot-whatsapp.ocorrencias` | TI (acesso total); os demais setores recebem na tela de Setores |
| Compras | `compras` | Contabilidade |
| Carteirinhas | `carteirinhas` | RH |
| Freelancers › Freelancers | `freelancers.cadastro` | Atendimento, Comercial |
| Freelancers › Funções | `freelancers.funcoes` | Comercial |
| Freelancers › Serviços (só a lista, sem valores) | `freelancers.servicos.listar` | Atendimento, Comercial |
| Freelancers › Serviços (valores, documentos, registro, lotes) | `freelancers.servicos.gerenciar` | Comercial |
| Freelancers › Assinatura (Tablet) | `freelancers.assinatura` | Comercial |
| Freelancers › Acompanhamento | `freelancers.acompanhamento` | Comercial |
| Financeiro › Freelancers — era Freelancers › Financeiro | `freelancers.financeiro` | Contabilidade |
| Placar Clube | `placar.cadastro`, `placar.scout` | Esporte |
| Torneios (catálogo de categorias, torneios, chaveamento, inscrições, times, resultados e código de lançamento pelo site, baixa manual, estorno, financeiro) | `torneios.gerenciar`, `torneios.inscricoes`, `torneios.resultados`, `torneios.pagamentos.baixa-manual`, `torneios.pagamentos.estornar`, `torneios.financeiro` | nascem sem setor (desde 22/10/2026; `financeiro` desde 23/10) — dar ao Esporte na tela de Setores |
| Ingressos (eventos, tipos e lotes; pedidos e emissão; check-in; cortesia; cupons; baixa manual; estorno; financeiro) | `ingressos.gerenciar`, `ingressos.vendas`, `ingressos.checkin`, `ingressos.cortesias`, `ingressos.cupons`, `ingressos.pagamentos.baixa-manual`, `ingressos.pagamentos.estornar`, `ingressos.financeiro` | nascem sem setor (27/10/2026) — dar a quem organiza os eventos, à secretaria, à entrada e ao financeiro na tela de Setores. A lista e a tela do evento abrem com qualquer uma (Gate `acessar-ingressos`). |
| Quadras › Contas do site (senha provisória, e-mail, cadastro manual, duplicadas) | `reservas.contas-site` | nasce sem setor (23/10/2026) — dar a quem atende os sócios |
| Quadras › Contas do site: perfil no site (usuário / administrador dos dashboards do site) | `reservas.contas-site.perfil` | nasce sem setor (12/11/2026) — além da de cima; o administrador vê os números dos ingressos no site |
| Quadras › Acender a luz da quadra pela agenda | `reservas.luz` | nasce sem setor (05/11/2026) — dar a quem atende o balcão das quadras |
| RePET (câmeras, layouts e vídeos das quadras) | `replay` | TI (acesso total); Marketing recebe na tela de Setores |
| RePET › Transmissões (live no YouTube: ligar, desligar, placar, nomes, volume) | `replay.transmissao` | nasce sem setor (06/11/2026) — dar a quem opera o placar dos jogos transmitidos |
| RePET › Transmissões › Canal do YouTube (stream key e URL RTMP da quadra) | `replay.transmissao.canal` | nasce sem setor (06/11/2026) — só a quem administra o canal (TI/Marketing). Usa junto com `replay.transmissao` |
| Funcionários (cadastro, planilha, férias, afastamentos, rescisão) | `funcionarios.gerenciar` | nasce sem setor (desde 20/10/2026) — dar ao RH na tela de Setores |
| Disparo de E-mails (campanhas, listas, envio e "Não enviar para") | `disparo-emails` | nasce sem setor (29/10/2026) — dar a quem faz as campanhas (Marketing, Comunicação) |
| Banco de Horas (importação do espelho de ponto) | `banco-horas.admin` | RH |
| Login da API do Telegram | `telegram.login` | Comercial |
| Locais e regras de reserva (Quadras e Espaços Sociais), Sócios/Acessos | `reservas.configurar`, `socios.consulta` | TI (acesso total) |
| Usuários, Setores | `usuarios.gerenciar`, `setores.gerenciar` | acesso total |
| Integrações (tokens da API, desde 17/11/2026) | `integracoes.visualizar`, `integracoes.gerenciar` | acesso total ([gestao-tokens.md](gestao-tokens.md)) |
| Plataforma HAL (desde 28/12/2026; não é o HAL (IA)): só repassadas pelo login integrado, o Lara não as confere | `hal.atendimento`, `hal.editor`, `hal.admin` | nascem sem setor; o acesso total também as alcança ([sso-plataforma.md](sso-plataforma.md)) |

O Smart Panel saiu do sistema.

Além da tela, um setor também chega a um usuário pelo **funcionário de mesma matrícula**: o setor
do funcionário (módulo [Funcionários](funcionarios.md)) coloca o usuário nele como colaborador,
com registro na auditoria. Só acrescenta; tirar continua sendo pela tela de Setores.

### O que o acesso total não dá

Os **cargos**: aprovar lote de freelancer e cadastrar a diretoria (coordenador
da Gerência), validar contrato e assinar como contraparte no kiosk (coordenador
do Comercial), montar lote (coordenador de qualquer setor), o nível 1 da ordem
de compra e reabrir mapa de cotação (coordenador da Contabilidade), o nível 3
(Diretoria). E mapa de cotação fechado é somente leitura para todo mundo.

## As telas

### Usuários (`/users`, permissão `usuarios.gerenciar`)
- Lista com os setores de cada pessoa (★ = coordenador), as permissões
  individuais e as negadas ("−N negadas").
- Edição em três blocos: **dados da conta**, **setores** (fora / colaborador /
  coordenador em cada um) e **permissões individuais** (— / Dar / Negar em
  cada uma).
- Painel **Acesso efetivo**: cada permissão e de onde veio ("setor Portaria",
  "individual", ou acesso total) e, à parte, as **Negadas** e o que cada uma
  vence — é onde se responde "por que fulano leva 403".
- Histórico de acesso da pessoa.

### Setores (`/sectors`, permissão `setores.gerenciar`)
- Dados do setor e a marca de **acesso total**.
- **O que o setor alcança:** cada permissão do catálogo em "—", "Todos" ou
  "Só coordenadores".
- Membros: adicionar, trocar papel, remover.
- **Histórico de acesso** (`/sectors/audit`): toda mudança, com quem fez.
- **Por módulo** (`/sectors/modulos`, rota `sectors.modules`, desde 17/11/2026):
  só leitura. Para cada módulo do catálogo (o grupo de `Permissions::CATALOG`),
  os setores que alcançam algo nele e o quê (marcando "só coordenadores"), os
  setores de acesso total no topo e as pessoas com permissão individual **dada**
  ou **negada** naquele módulo. Busca na página por módulo, setor, permissão ou
  pessoa. Mudar continua sendo na tela do setor ou de Usuários
  (`SectorController::byModule`, view `sector/modules`).

### Meu setor (`/meu-setor`, qualquer coordenador)
O coordenador cuida da equipe dos setores que coordena:
- coloca no setor, como colaborador, quem já tem usuário;
- **cadastra gente nova**, que já nasce colaboradora do setor — se o e-mail, a
  matrícula ou o CPF (só dígitos) já existirem, a tela oferece colocar a pessoa
  existente em vez de criar outra conta;
- tira colaborador do setor.

Não promove a coordenador, não tira coordenador, não mexe no que o setor
alcança nem em dados de quem já existe.

## Travas

Toda mudança passa pelo `AccessManager`, que recusa:
- deixar um setor de **acesso total sem nenhum membro**;
- tirar **de si mesmo** o acesso às telas de gestão (Usuários/Setores) — saindo
  do setor, tirando a permissão individual ou negando-a.

## Implantação (de roles para setores)

1. `php artisan migrate` — cria o catálogo, os setores que faltam (Portaria,
   por exemplo), a matriz inicial e as duas pontes: permissões individuais
   antigas viram as novas, e quem tinha a role `admin` recebe
   `usuarios.gerenciar` + `setores.gerenciar` individuais (para ninguém ficar
   sem acesso à tela de Setores).
2. `php artisan acesso:aplicar-de-para` (simulação) e depois `--aplicar` — leva
   quem tinha cada role para o setor indicado em `database/data/acesso-de-para.php`.
3. Colocar as pessoas nos setores certos (tela de Setores, ou os coordenadores
   em Meu setor) — em especial Gerência, Diretoria e TI.
4. `php artisan acesso:diferenca --so-perdas` — até a coluna "perde" mostrar só
   o que se quer. `(aberta)` marca telas que antes só pediam login.
5. Quando estiver limpo: `php artisan acesso:limpar-legado --confirmar` e tirar
   as permissões individuais da ponte dos admins que já estiverem em setor de
   acesso total.

## Referência técnica

- Catálogo e acesso: `app/Authorization/` (`Permissions`, `AccessResolver`,
  `UserAccess`, `AccessManager`, `LegacyPermissionMap`)
- Controllers: `UserController`, `SectorController`, `MySectorController`
- Model: [`User`](../models.md#sócios-e-usuários) (`access()`, `hasAccess()`,
  `hasFullAccess()`, `directPermissions()`, `deniedPermissions()`), `Sector`, `AccessAuditLog`
- Tabela das negadas: `user_permission_denials` (migration
  `2026_11_17_110000_create_user_permission_denials_table`)
