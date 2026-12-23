# Guias de Funcionalidades

Esta seção descreve **cada funcionalidade do sistema Lara do ponto de vista de uso** — o que
faz, para quem serve, o passo a passo, os campos envolvidos e as regras de negócio. É um
material complementar à [referência técnica](../README.md) (controllers, services, models e
rotas).

> Cada guia segue o mesmo formato: **O que é · Para quem · Pré-requisitos · Fluxo passo a
> passo · Campos · Regras de negócio · Mensagens/erros · Integrações · Referência técnica**.

## Funcionalidades

| Guia | Descrição |
|------|-----------|
| [Guias do usuário](guias-do-usuario.md) | **Um guia por módulo, para quem usa as telas** (`docs/guias/`): formato, quando atualizar e como o HAL (IA) busca neles. Os guias aparecem no módulo Docs, no conjunto "Guias de uso", para todos os setores. |
| [Sistema de Informações](informacoes.md) | Catálogo versionado de atividades/serviços do clube, com histórico de alterações. |
| [Fila de Espera das modalidades](fila-de-espera.md) | InfoClube › Fila de Espera: não sócios por turma (sem vínculo com o MultiClubes), CPF obrigatório, várias filas por pessoa, ordem de chegada, ligações registradas sem mudar a posição, saída e reativação. [Guia](../guias/infoclube.md). |
| [Placas de Carro / Estacionamento](estacionamento-placas.md) | Busca de veículos por placa e identificação do condutor provável. |
| [Motos Elétricas](motos-eletricas.md) | SIV: cadastro das motos e scooters elétricas dos sócios (sem placa), com identificação (chassi) e fotos, busca e API da guarita. |
| [Motos Elétricas — prompt da guarita](../prompts/LaraExternos/motos-eletricas-consulta-prompt.md) | Prompt (14/12/2026) para o Lara Externos: tela de consulta de motos elétricas no Monitor de Acesso. |
| [Motos Elétricas — "Identificação"](../prompts/LaraExternos/motos-eletricas-identificacao-prompt.md) | Prompt (23/12/2026) para o Lara Externos: o rótulo "Chassi" virou "Identificação" (a API continua com `chassis`). |
| [Externos — liberação rápida](../prompts/LaraExternos/liberacao-rapida-regras-vigentes-prompt.md) | Prompt (23/12/2026) para o Lara Externos: liberação rápida pelo painel e regra individual vencida que volta às regras da empresa (API sem mudança). |
| [Agendamento de Espaços](agendamento.md) | Reserva de quadras/salões pelo sócio: horários, colisão, limite e pagamento. |
| [Espaços e Grupos (admin)](espacos-e-grupos.md) | Cadastro de grupos, espaços e regras de disponibilidade. |
| [Reservas de Espaços Sociais](espacos-sociais.md) | Módulo Espaços Sociais (desde 26/11/2026; antes era aba de Reservas, hoje Quadras). Churrasqueiras e salões: agenda do mês com os espaços de cada dia, pré-reserva do dia, contrato, aprovação com desconto, pagamento no app, convidados na portaria. |
| [Imagens por link — ajuste dos fronts](../imagens-por-link-prompt.md) | Prompts de **mudança** (19/10/2026) para o site de locação e o front da iluminação: imagens de grupo/espaço por link externo e o `image_url` da iluminação. |
| [Front-end dos espaços sociais (Next.js)](../reservas-sociais-prompt-site-locacao.md) | Contrato da API `/api/social/*` e o prompt para o agente do site de locação (um prompt só, com mesas, horário, contato, reserva do balcão e baixa manual). |
| [Sócios](socios.md) | Login, registro, foto e autenticação JWT (integração MultiClubes). |
| [Freelancers](freelancers.md) | Cadastro de freelancers, funções e serviços prestados. |
| [Funcionários](funcionarios.md) | Cadastro do RH (CRUD e planilha .xlsx) com matrícula, CPF e setor; férias, afastamentos e rescisão bloqueiam. Autentica o pedido de carro de aplicativo e o motorista da frota; o setor do funcionário coloca o usuário de mesma matrícula no setor. |
| [Funcionários — ajuste da portaria](../funcionarios-prompt-portaria.md) | Prompt de **mudança** (20/10/2026) para a aplicação da guarita: `funcionario_bloqueado` no carro de aplicativo e `driver_blocked`/`driver_not_employee` na frota. |
| [App da guarita — prompt geral](../externos-prompt-portaria-geral.md) | Prompt **consolidado** (28/10/2026) para o app da guarita (Lara Externos): liberação pontual, ingresso (mesa, cortesia, passaporte), fila do Uber pelo id, funcionário bloqueado e frota, com a ordem "levante o que já existe, implemente o que falta". Mudou a API da portaria, atualize este arquivo. |
| [Docs](docs.md) | Documentação dos processos do clube: editor visual, Markdown ou HTML (com código, tabela, quadros de aviso e link para outra documentação), setores que restringem a leitura, tags, conjuntos por assunto, histórico com comparação e volta de versão, e progresso de leitura. Os `.md` deste `docs/` também entram (guias para todos, o resto só para a TI). O HAL busca nelas. [Guia](../guias/docs.md). |
| [Disparo de E-mails](disparo-emails.md) | Campanhas por e-mail: lista importada (.csv ou .xlsx), editor visual para quem não sabe HTML (ou o código à mão), prévia, variáveis por coluna, e-mail de teste, envio agendado, pausa e "Não enviar para". O envio roda no servidor (scheduler), sem depender da tela aberta. [Guia](../guias/disparo-emails.md). |
| [Banco de Horas](banco-de-horas.md) | Importação de ponto, cálculo de saldo e ajustes. |
| [Torneios](torneios.md) | Catálogo de categorias, torneios, inscrição individual com pagamento eRede, times, chaveamento, resultados (Lara e site, com código de lançamento) e financeiro. [Guia do Esporte](../guias/torneios.md); prompt do site: [torneios-site-prompt.md](torneios-site-prompt.md). |
| [Ingressos](ingressos.md) | Eventos, tipos de ingresso e lotes (quantidade, data, preço sócio e não sócio), cupons de desconto; venda pelo site (sócio com login, não sócio sem conta), eRede; emissão pelo Lara (pago por fora e cortesia); ingresso nominal com QR e PDF; check-in no Lara e no Monitor de Acesso; financeiro. [Guia](../guias/ingressos.md); prompts: site [ingressos-site-prompt.md](ingressos-site-prompt.md), portaria [ingressos-prompt-portaria.md](../ingressos-prompt-portaria.md). |
| [Financeiro](financeiro.md) | Módulo próprio desde 13/11/2026: Visão geral e Recebimentos (Reservas, Torneios e Ingressos juntos), Caixa do balcão das três origens, e as telas que moravam nos módulos (pagamentos das reservas, financeiro dos torneios e dos ingressos, pagamento dos freelancers). Estorno eRede único (`PaymentRefunder`). [Guia](../guias/financeiro.md). |
| [Contas do site](contas-do-site.md) | Quadras › Contas do site: senha provisória, e-mail e telefone (à mão ou do MultiClubes), cadastro manual e contas duplicadas dos sócios no site de locação; perfil no site (usuário / administrador dos dashboards). |
| [Dashboards do site](dashboards-site.md) | Área `/painel` do site Next.js, só para o sócio com perfil administrador (mesmo login do site): gráficos das vendas de ingressos por evento e, desde 12/11/2026, Vendas do MultiVendas (o Grafana "Vendas Hoje" com período e lojas). API `/api/dashboard/*`. Prompts do site: [ingressos](../prompts/NextJS/dashboards-site-prompt.md), [vendas](../prompts/NextJS/dashboards-vendas-prompt.md). |
| [Placar Clube — cadastro](placar-clube.md) | Equipes, times, jogadores, competições e jogos do placar eletrônico; "Cadastrar" × "Cadastrar e criar outro"; Novo Jogo filtrado por categoria. |
| [Empresas e Controle de Acesso](empresas.md) | Empresas terceirizadas, trabalhadores e regras de acesso. |
| [Autorização de Ordem de Compra (Questor)](questor-autorizacao-compra.md) | Fila de ordens de compra do ERP Questor, com fluxo de aprovação em três níveis. |
| [Front-end da aprovação (Next.js)](questor-frontend-prompt.md) | Contrato da API de aprovação externa e o prompt de implementação do site em DMZ. |
| [Mapa de Cotação (Questor)](cotacao-mapa.md) | Comparação de preço entre fornecedores a partir de uma solicitação de compra. **Somente leitura no ERP.** |
| [Frota — Quilometragem](frota.md) | Saída e retorno dos veículos da empresa: motorista, destino e hodômetro, registrados pela portaria. |
| [HAL — Assistente de IA](lara-ia.md) | Chat interno de pergunta e resposta sobre o estatuto, ligado à VM da IA. |
| [API do Claude (Anthropic)](claude-api.md) | Integração com a IA da Anthropic pelo SDK oficial; primeiro uso: revisão automática de contratos pela Gerência. |
| [WhatsApp](whatsapp.md) | Webhook, envio de mensagens e gestão de conversas/mídia. |
| [Bot do WhatsApp (Poli)](bot-whatsapp.md) | Fluxos de atendimento editáveis na tela, com validação de respostas, transbordo para atendente e simulador; diário de transferências e encerramentos com o motivo de cada um. |
| [Telegram](telegram.md) | Cadastro e consulta de contatos do Telegram. |
| [Navegação e interface](navegacao-e-interface.md) | Os modos de navegação, o painel de Módulos, favoritos gravados na conta, busca de páginas e tema. |
| [Usuários e Permissões](usuarios-e-permissoes.md) | Administração de usuários, papéis e permissões. |
| [RePET — Vídeos das Quadras](replay.md) | Configuração das câmeras, layouts de logomarca e o repositório dos clipes gravados pelo botão da quadra. |
| [Automação Home Assistant](automacao-home-assistant.md) | Iluminação automática a partir de reservas, agendamentos e controle manual. Inclui o autoatendimento do sócio no fim de semana. |
| [Front-end do autoatendimento de luz (Next.js)](iluminacao-autoatendimento-prompt.md) | Contrato da API de acionamento de luz pelo sócio e o prompt de implementação da tela **do zero**. |
| [Ajustes do front-end do autoatendimento](iluminacao-autoatendimento-ajustes-prompt.md) | Prompt de **mudança** para a tela que já existe: o que quebrou no contrato e o que ela precisa ganhar. |
| [Assinatura Eletrônica Presencial](assinatura-eletronica.md) | Termos e contratos assinados no tablet do balcão, liberados por QR Code de uso único. |
| [Termo de Menores](termo-de-menores.md) | Autorização de entrada de menor nos eventos, assinada pelo próprio sócio no tablet de autoatendimento (Assinaturas → Termo de Menores). |
| Assinatura — guia do usuário | Passo a passo para quem escreve os modelos e para o atendimento. Fica **dentro do sistema**, em Assinaturas → Guia, com botão para baixar em PDF; o texto está em `resources/views/signature/guide/content.blade.php`. |

## Perfis de usuário

- **Sócio (app móvel):** agenda espaços, faz login, consulta seus agendamentos.
- **Administrador (painel web):** gerencia espaços, regras, informações, usuários, empresas,
  torneios, banco de horas e consulta de placas.
- **Integrações externas:** WhatsApp/Telegram/Home Assistant e bots (via token de API).
