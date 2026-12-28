<?php

namespace App\Authorization;

/**
 * Catálogo das permissões de acesso do painel.
 *
 * É a fonte única dos nomes: rota (`can:`), menu, view e a tela de setores
 * leem daqui. A tabela `permissions` do Spatie guarda as mesmas linhas só para
 * servir de chave estrangeira a `sector_permission` e `model_has_permissions`
 * — o que vale é esta lista, e a migration `sync_access_catalog` a espelha.
 *
 * Quem tem cada permissão é decidido no banco, não aqui: o setor recebe a
 * permissão na tela de Setores (todos os membros ou só os coordenadores) e o
 * usuário pode recebê-la individualmente na tela de Usuários. Os setores com
 * **acesso total** (Gerência, Diretoria e TI) têm todas elas — ver
 * AccessResolver.
 *
 * O que NÃO está aqui, de propósito: as regras de cargo. Aprovar lote
 * (coordenador da Gerência), validar contrato e assinar no kiosk (coordenador
 * do Comercial), o nível 1 da ordem de compra e reabrir mapa (coordenador da
 * Contabilidade), o nível 3 (Diretoria). Essas continuam sendo Gates e
 * métodos do User, e o acesso total não passa por cima delas — administrar o
 * sistema não faz de ninguém o coordenador que responde pelo lote.
 *
 * O Gate::before do AppServiceProvider só responde por nomes que estão neste
 * catálogo; qualquer outra ability (policy, Gate de cargo) segue o caminho
 * normal do Laravel. Por isso nenhum Gate de cargo pode ter um nome daqui —
 * o acesso total passaria por cima dele. tests/Unit/Authorization cobre isso.
 */
final class Permissions
{
    public const INFOCLUBE_EDITAR = 'infoclube.editar';
    // Fila de espera das modalidades (10/11/2026): só NÃO sócios, sem vínculo
    // com o MultiClubes (a fila dos sócios é de lá). Uma permissão cobre as
    // turmas, a inclusão, as ligações e a saída da fila. À parte da leitura
    // do InfoClube porque guarda dados pessoais (CPF, telefone, nascimento).
    public const INFOCLUBE_FILA_ESPERA = 'infoclube.fila-espera';

    public const SIV_BUSCA = 'siv.busca';
    public const SIV_PLACAS_DIRETORIA = 'siv.placas-diretoria';
    public const SIV_FROTA = 'siv.frota';
    public const SIV_VIAGENS = 'siv.viagens';
    public const SIV_VIAGENS_CORRIGIR_KM = 'siv.viagens.corrigir-km';
    public const SIV_VEICULOS = 'siv.veiculos';
    // Motos e scooters elétricas dos sócios (14/12/2026): não têm placa.
    public const SIV_MOTOS_ELETRICAS = 'siv.motos-eletricas';
    public const SIV_MOTOS_ELETRICAS_CADASTRAR = 'siv.motos-eletricas.cadastrar';

    public const HOME_ASSISTANT = 'home-assistant';

    public const RESERVAS_AGENDAMENTOS = 'reservas.agendamentos';
    public const RESERVAS_PAGAMENTOS = 'reservas.pagamentos';
    public const RESERVAS_PAGAMENTOS_ESTORNAR = 'reservas.pagamentos.estornar';
    // Baixa manual: marcar como pago o que foi recebido fora da plataforma
    // (dinheiro, Pix direto, maquininha da secretaria). Mexe em caixa, por
    // isso é separada de quem só agenda.
    public const RESERVAS_PAGAMENTOS_BAIXA_MANUAL = 'reservas.pagamentos.baixa-manual';
    public const RESERVAS_CONFIGURAR = 'reservas.configurar';
    // Espaços sociais (churrasqueiras, salões): o dia a dia (pré-reserva no
    // balcão, consulta, lista de convidados) e a decisão (contrato, aprovar
    // com desconto, recusar, cancelar com estorno), que costuma ser só da
    // secretaria/coordenação.
    public const RESERVAS_SOCIAIS = 'reservas.sociais';
    public const RESERVAS_SOCIAIS_APROVAR = 'reservas.sociais.aprovar';
    public const RESERVAS_CONTAS_SITE = 'reservas.contas-site';
    // Perfil do sócio no site (usuário / administrador). Separada da de cima
    // porque o administrador abre os dashboards do site, com os números
    // financeiros dos ingressos: quem só corrige conta não promove ninguém.
    public const RESERVAS_CONTAS_SITE_PERFIL = 'reservas.contas-site.perfil';
    // Acender a luz de uma quadra pela agenda (/schedule) por N minutos. É o
    // mesmo comando manual do painel do Home Assistant, mas sem dar o painel
    // inteiro a quem só atende o balcão.
    public const RESERVAS_LUZ = 'reservas.luz';

    public const EXTERNOS_LIBERACAO_PONTUAL = 'externos.liberacao-pontual';
    public const EXTERNOS_HISTORICO = 'externos.historico';
    public const EXTERNOS_CARROS_APLICATIVO = 'externos.carros-aplicativo';
    /** Locais de acesso do Monitor (Clube, Parque Aquático…): cadastrar e editar (24/12/2026). */
    public const EXTERNOS_LOCAIS = 'externos.locais';

    public const LARA = 'lara';
    public const BOT_WHATSAPP = 'bot-whatsapp';
    // Só ver o diário de transferências e encerramentos do O Lara — para quem
    // acompanha o atendimento sem editar fluxo.
    public const BOT_WHATSAPP_OCORRENCIAS = 'bot-whatsapp.ocorrencias';
    public const COMPRAS = 'compras';
    public const CARTEIRINHAS = 'carteirinhas';

    public const FREELANCERS_CADASTRO = 'freelancers.cadastro';
    public const FREELANCERS_FUNCOES = 'freelancers.funcoes';
    public const FREELANCERS_SERVICOS_LISTAR = 'freelancers.servicos.listar';
    public const FREELANCERS_SERVICOS_GERENCIAR = 'freelancers.servicos.gerenciar';
    public const FREELANCERS_ASSINATURA = 'freelancers.assinatura';
    public const FREELANCERS_ACOMPANHAMENTO = 'freelancers.acompanhamento';
    public const FREELANCERS_FINANCEIRO = 'freelancers.financeiro';

    // Assinatura eletrônica presencial (tablet do balcão). Quatro acessos de
    // peso diferente: escrever o texto de um termo, atender no balcão,
    // consultar o que foi assinado e ver foto/traço de uma pessoa.
    public const ASSINATURA_MODELOS = 'assinatura.modelos';
    public const ASSINATURA_DOCUMENTOS = 'assinatura.documentos';
    public const ASSINATURA_CONSULTAR = 'assinatura.consultar';
    public const ASSINATURA_EVIDENCIAS = 'assinatura.evidencias';
    // Revisão interna do documento assinado: a comum (do dia seguinte em
    // diante, só documento que a pessoa não acompanhou) e a da coordenação
    // (antes do prazo e os próprios). A segunda é para dar, em Setores, só aos
    // coordenadores.
    public const ASSINATURA_REVISAR = 'assinatura.revisar';
    public const ASSINATURA_REVISAR_COORDENACAO = 'assinatura.revisar-coordenacao';
    // Termo de Menores (autoatendimento de sócio nos eventos): cadastrar o
    // termo de cada evento, parear o tablet e consultar o histórico — este
    // último é o de quem põe a pulseira na entrada.
    public const ASSINATURA_TERMO_MENORES_GERENCIAR = 'assinatura.termo-menores.gerenciar';
    public const ASSINATURA_TERMO_MENORES_PAREAR = 'assinatura.termo-menores.parear';
    public const ASSINATURA_TERMO_MENORES_HISTORICO = 'assinatura.termo-menores.historico';
    // Termo de Menores fora do tablet (18/12/2026): emitir no balcão, com os
    // documentos originais conferidos, e parear o aparelho da entrada do
    // evento (a conferência roda no site Next.js).
    public const ASSINATURA_TERMO_MENORES_EMITIR = 'assinatura.termo-menores.emitir';
    public const ASSINATURA_TERMO_MENORES_ENTRADA = 'assinatura.termo-menores.entrada';
    // Assinatura Diretoria: cadastrar as áreas da diretoria e quem responde
    // por cada uma (titular e substitutos). Escolher o diretor num documento
    // é parte de `assinatura.documentos`.
    public const ASSINATURA_DIRETORIA = 'assinatura.diretoria';
    // Contratos (27/10/2026; módulo próprio no menu desde 04/11/2026):
    // redigir contratos do próprio setor. VALIDAR não é permissão: é de quem
    // está no setor Gerência. A CHAVE continua `assinatura.contratos` para não
    // perder os setores já configurados; o grupo na tela de Setores é
    // "Contratos".
    public const ASSINATURA_CONTRATOS = 'assinatura.contratos';
    // Biblioteca de cláusulas e modelos do setor: cadastrar, editar e excluir
    // (04/11/2026). Usar a biblioteca no editor continua de quem redige.
    public const CONTRATOS_BIBLIOTECA = 'contratos.biblioteca';
    // Aba Assinaturas do módulo Contratos (04/11/2026): conduzir a assinatura
    // dos documentos gerados dos contratos do próprio setor — o mesmo
    // processo de Assinaturas, sem precisar de `assinatura.documentos`.
    public const CONTRATOS_ASSINATURA = 'contratos.assinatura';

    public const PLACAR_CADASTRO = 'placar.cadastro';
    public const PLACAR_SCOUT = 'placar.scout';

    // Torneios (módulo novo, 22/10/2026): o Lara é o backend do site de
    // locação. Nascem sem setor; o Esporte recebe na tela de Setores.
    // `gerenciar` cobre o catálogo de categorias, o torneio e o chaveamento.
    public const TORNEIOS_GERENCIAR = 'torneios.gerenciar';
    public const TORNEIOS_INSCRICOES = 'torneios.inscricoes';
    // Lançar resultado no Lara; dá também o login da equipe no site.
    public const TORNEIOS_RESULTADOS = 'torneios.resultados';
    public const TORNEIOS_PAGAMENTOS_BAIXA_MANUAL = 'torneios.pagamentos.baixa-manual';
    public const TORNEIOS_PAGAMENTOS_ESTORNAR = 'torneios.pagamentos.estornar';
    public const TORNEIOS_FINANCEIRO = 'torneios.financeiro';

    // Ingressos (módulo novo, 27/10/2026): venda de lotes de ingresso de
    // eventos pelo site de locação, com o Lara de backend. Nascem sem setor.
    // `gerenciar` cobre evento, tipos e lotes; `vendas`, pedidos e balcão;
    // `checkin`, a entrada do evento (a portaria também confere pelo Monitor
    // de Acesso, que não pede permissão).
    public const INGRESSOS_GERENCIAR = 'ingressos.gerenciar';
    public const INGRESSOS_VENDAS = 'ingressos.vendas';
    public const INGRESSOS_CHECKIN = 'ingressos.checkin';
    public const INGRESSOS_CORTESIAS = 'ingressos.cortesias';
    // Cupons mexem no preço: separados de quem cadastra o evento.
    public const INGRESSOS_CUPONS = 'ingressos.cupons';
    public const INGRESSOS_PAGAMENTOS_BAIXA_MANUAL = 'ingressos.pagamentos.baixa-manual';
    public const INGRESSOS_PAGAMENTOS_ESTORNAR = 'ingressos.pagamentos.estornar';
    public const INGRESSOS_FINANCEIRO = 'ingressos.financeiro';
    public const INGRESSOS_CAIXA_TODOS = 'ingressos.caixa.todos';
    // Listagem dos compradores (nome, CPF inteiro e ingresso), por dia e tipo
    // (20/11/2026): CPF sem máscara, por isso separada de `vendas`.
    public const INGRESSOS_LISTAGEM = 'ingressos.listagem';
    // Dashboard do evento (23/11/2026): vendas pagas e cortesias separadas,
    // entradas por sessão. Números, sem nome nem CPF.
    public const INGRESSOS_DASHBOARD = 'ingressos.dashboard';
    // Só vender no balcão (03/12/2026): a atendente. Abre a tela Vender
    // (pagamento recebido por fora), reimprime e reenvia as próprias vendas e
    // vê o próprio caixa — sem pedidos alheios, cancelamento, troca de
    // titular ou baixa em pedido do site (isso é `vendas`).
    public const INGRESSOS_VENDER = 'ingressos.vender';

    // Replay (vídeos das quadras): formato, layouts de logomarca, câmeras e o
    // repositório dos clipes. Marketing e TI configuram; TI já alcança pelo
    // acesso total, o Marketing recebe na tela de Setores.
    public const REPLAY = 'replay';
    // Transmissão ao vivo das quadras no YouTube (06/11/2026): ligar,
    // desligar, placar, nomes e volume. Separada da `replay` porque publica
    // vídeo para o público e quem opera o placar não configura câmera.
    public const REPLAY_TRANSMISSAO = 'replay.transmissao';
    // Canal do YouTube de cada quadra (stream key e URL RTMP). Separada: a
    // stream key é credencial — quem opera o placar não troca o canal.
    public const REPLAY_TRANSMISSAO_CANAL = 'replay.transmissao.canal';

    // Cadastro de funcionários (RH): criar, editar, desligar, excluir, férias
    // e afastamentos e a importação por planilha. É o cadastro que autentica
    // quem pede carro de aplicativo e quem dirige a frota.
    public const FUNCIONARIOS_GERENCIAR = 'funcionarios.gerenciar';
    // Escala de funcionários (21/12/2026). Quem monta é o próprio setor: a
    // régua do setor está em App\Services\WorkSchedule\ScheduleAccess (cada um
    // alcança a escala dos setores em que está; `todas` alcança todos, para o
    // RH). Montar o rascunho e publicar são separados; as regras da lei
    // (limites com vigência) e os feriados são do RH.
    // Desde 23/12/2026 o setor não publica sozinho: `publicar` (o nome ficou,
    // para não desfazer os vínculos com os setores) passou a ENVIAR ao RH, e
    // quem publica é o RH com `aprovar` (aprova ou devolve com motivo).
    public const FUNCIONARIOS_ESCALA_EDITAR = 'funcionarios.escala.editar';
    public const FUNCIONARIOS_ESCALA_PUBLICAR = 'funcionarios.escala.publicar';
    public const FUNCIONARIOS_ESCALA_APROVAR = 'funcionarios.escala.aprovar';
    public const FUNCIONARIOS_ESCALA_TODAS = 'funcionarios.escala.todas';
    public const FUNCIONARIOS_ESCALA_REGRAS = 'funcionarios.escala.regras';

    // Disparo de E-mails (29/10/2026): campanhas por e-mail para listas
    // importadas (.csv/.xlsx). Uma permissão só cobre criar, importar a
    // lista, enviar e o "Não enviar para". Nasce sem setor.
    public const DISPARO_EMAILS = 'disparo-emails';

    // Disparo de E-mails (09/11/2026): montar a lista com os sócios do
    // MultiClubes (por tipo de título, situação, idade, sexo, titular ou
    // dependente). À parte porque expõe os e-mails de todo o quadro social.
    public const DISPARO_EMAILS_MULTICLUBES = 'disparo-emails.multiclubes';

    // Docs (01/12/2026): documentação dos processos do clube. Ler não pede
    // permissão — a régua é o setor da documentação (geral = todos). Editar
    // cria e altera as documentações gerais e as dos próprios setores, e
    // monta conjuntos; gerenciar alcança as de qualquer setor, arquiva,
    // exclui e vê quem leu. Nascem sem setor.
    public const DOCUMENTACOES_EDITAR = 'documentacoes.editar';
    public const DOCUMENTACOES_GERENCIAR = 'documentacoes.gerenciar';

    public const BANCO_HORAS_ADMIN = 'banco-horas.admin';
    public const TELEGRAM_LOGIN = 'telegram.login';
    public const SOCIOS_CONSULTA = 'socios.consulta';

    public const USUARIOS_GERENCIAR = 'usuarios.gerenciar';
    public const SETORES_GERENCIAR = 'setores.gerenciar';
    // Integrações (17/11/2026): tokens de quem chama a API do Lara (site,
    // HAL, portaria, Home Assistant, Telegram, Poli). Ver é a lista e o
    // último uso; gerenciar é gerar, rotacionar e revogar token.
    public const INTEGRACOES_VISUALIZAR = 'integracoes.visualizar';
    public const INTEGRACOES_GERENCIAR = 'integracoes.gerenciar';

    // Financeiro (módulo próprio desde 13/11/2026): Visão geral e
    // Recebimentos juntam Reservas, Torneios e Ingressos — por isso uma
    // permissão nova, e não a de cada módulo. As telas por origem continuam
    // com a permissão de antes (reservas.pagamentos, torneios.financeiro,
    // ingressos.financeiro, freelancers.financeiro, ingressos.caixa.todos),
    // só que no grupo Financeiro do catálogo: os nomes não mudaram, então o
    // que os setores já tinham continua valendo.
    public const FINANCEIRO_RECEBIMENTOS = 'financeiro.recebimentos';

    // Plataforma HAL (28/12/2026; não confundir com o HAL (IA), o chat do
    // Lara): permissões que o Lara não confere em tela nenhuma — só repassa
    // à Plataforma (Django) pelo login integrado (SsoBroker), e
    // ela decide o nível do atendente: vale a mais alta (admin > editor >
    // atendimento). Nascem sem setor; o acesso total também as alcança (decisão
    // de 28/12/2026). Ver docs/funcionalidades/sso-plataforma.md.
    public const HAL_ATENDIMENTO = 'hal.atendimento';
    public const HAL_EDITOR = 'hal.editor';
    public const HAL_ADMIN = 'hal.admin';

    /**
     * nome => [grupo, rótulo]. A ordem é a da tela: grupos na ordem do menu.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CATALOG = [
        self::INFOCLUBE_EDITAR => ['InfoClube', 'Criar, editar e excluir informações'],
        self::INFOCLUBE_FILA_ESPERA => ['InfoClube', 'Fila de espera das modalidades (não sócios): turmas, inclusão, ligações e saída da fila'],

        self::SIV_BUSCA => ['SIV', 'Busca de placas'],
        self::SIV_PLACAS_DIRETORIA => ['SIV', 'Placas da diretoria'],
        self::SIV_FROTA => ['SIV', 'Frota (saída e retorno)'],
        self::SIV_VIAGENS => ['SIV', 'Viagens'],
        self::SIV_VIAGENS_CORRIGIR_KM => ['SIV', 'Corrigir a quilometragem de viagens registradas'],
        self::SIV_VEICULOS => ['SIV', 'Cadastro de veículos'],
        self::SIV_MOTOS_ELETRICAS => ['SIV', 'Motos elétricas: consultar'],
        self::SIV_MOTOS_ELETRICAS_CADASTRAR => ['SIV', 'Motos elétricas: cadastrar, editar e dar baixa'],

        self::HOME_ASSISTANT => ['Home Assistant', 'Painel de iluminação e autoatendimento'],

        // O módulo Reservas virou Quadras e Espaços Sociais em 26/11/2026. Os
        // nomes (`reservas.*`) ficaram: só o grupo e o rótulo da tela Setores
        // mudaram, e o PermissionCatalogSeeder acerta a descrição no deploy.
        // Configurar e baixa manual valem para os dois módulos.
        self::RESERVAS_AGENDAMENTOS => ['Quadras', 'Agendamentos (criar, ver e editar)'],
        self::RESERVAS_LUZ => ['Quadras', 'Acender a luz da quadra pela agenda'],
        self::RESERVAS_CONTAS_SITE => ['Quadras', 'Contas do site: corrigir dados, senha provisória, cadastro manual e duplicadas'],
        self::RESERVAS_CONTAS_SITE_PERFIL => ['Quadras', 'Contas do site: definir o perfil do sócio no site (usuário ou administrador dos dashboards)'],
        self::RESERVAS_SOCIAIS => ['Espaços Sociais', 'Agenda e reservas: consultar, pré-reservar e lista de convidados'],
        self::RESERVAS_SOCIAIS_APROVAR => ['Espaços Sociais', 'Contrato, aprovar, recusar e cancelar'],
        self::RESERVAS_CONFIGURAR => ['Quadras e Espaços Sociais', 'Locais, grupos e regras de reserva; bebidas e mobiliário'],
        self::RESERVAS_PAGAMENTOS_BAIXA_MANUAL => ['Quadras e Espaços Sociais', 'Baixa manual de pagamento (pago fora da plataforma)'],

        self::EXTERNOS_LIBERACAO_PONTUAL => ['Externos', 'Liberação pontual'],
        self::EXTERNOS_HISTORICO => ['Externos', 'Histórico de acessos'],
        self::EXTERNOS_CARROS_APLICATIVO => ['Externos', 'Carros de aplicativo e fila da portaria'],
        self::EXTERNOS_LOCAIS => ['Externos', 'Locais de acesso: cadastrar e editar os locais da portaria (Clube, Parque Aquático…)'],

        self::LARA => ['HAL (IA)', 'Chat com o HAL'],
        self::BOT_WHATSAPP => ['Bot WhatsApp', 'Editar os fluxos do bot'],
        self::BOT_WHATSAPP_OCORRENCIAS => ['Bot WhatsApp', 'Ver transferências e encerramentos'],
        self::COMPRAS => ['Compras', 'Mapas de cotação e ordens de compra'],
        self::CARTEIRINHAS => ['Carteirinhas', 'Emissão e modelos'],

        self::FREELANCERS_CADASTRO => ['Freelancers', 'Cadastro de freelancers'],
        self::FREELANCERS_FUNCOES => ['Freelancers', 'Funções'],
        self::FREELANCERS_SERVICOS_LISTAR => ['Freelancers', 'Lista de serviços (sem valores)'],
        self::FREELANCERS_SERVICOS_GERENCIAR => ['Freelancers', 'Serviços: valores, documentos, registro e lotes'],
        self::FREELANCERS_ASSINATURA => ['Freelancers', 'Assinatura no tablet (kiosk)'],
        self::FREELANCERS_ACOMPANHAMENTO => ['Freelancers', 'Acompanhamento dos lotes'],

        self::ASSINATURA_DOCUMENTOS => ['Assinaturas', 'Criar documentos e liberar para assinatura no tablet'],
        self::ASSINATURA_CONSULTAR => ['Assinaturas', 'Consultar documentos assinados e baixar o PDF'],
        self::ASSINATURA_MODELOS => ['Assinaturas', 'Criar e revisar os modelos de documento'],
        self::ASSINATURA_EVIDENCIAS => ['Assinaturas', 'Ver as evidências (foto do signatário e traço)'],
        self::ASSINATURA_REVISAR => ['Assinaturas', 'Revisar documentos assinados (do dia seguinte em diante, só os que não acompanhou)'],
        self::ASSINATURA_REVISAR_COORDENACAO => ['Assinaturas', 'Revisar antes do prazo e os próprios documentos (dê só aos coordenadores)'],
        self::ASSINATURA_TERMO_MENORES_GERENCIAR => ['Assinaturas', 'Termo de Menores: cadastrar o termo de cada evento'],
        self::ASSINATURA_TERMO_MENORES_PAREAR => ['Assinaturas', 'Termo de Menores: parear o tablet de autoatendimento'],
        self::ASSINATURA_TERMO_MENORES_HISTORICO => ['Assinaturas', 'Termo de Menores: consultar o histórico de autorizações'],
        self::ASSINATURA_TERMO_MENORES_EMITIR => ['Assinaturas', 'Termo de Menores: emitir no balcão (conferindo os documentos originais)'],
        self::ASSINATURA_TERMO_MENORES_ENTRADA => ['Assinaturas', 'Termo de Menores: parear o aparelho da entrada do evento (conferência pelo site)'],
        self::ASSINATURA_DIRETORIA => ['Assinaturas', 'Diretoria: áreas da diretoria, titulares e substitutos que assinam documentos'],
        self::ASSINATURA_CONTRATOS => ['Contratos', 'Redigir os contratos do próprio setor (validar é da Gerência)'],
        self::CONTRATOS_BIBLIOTECA => ['Contratos', 'Biblioteca de cláusulas e modelos do setor: cadastrar, editar e excluir'],
        self::CONTRATOS_ASSINATURA => ['Contratos', 'Assinaturas: conduzir a assinatura dos documentos dos contratos do setor (tablet, link, gov.br)'],

        self::PLACAR_CADASTRO => ['Placar Clube', 'Cadastro (equipes, times, jogadores, jogos)'],
        self::PLACAR_SCOUT => ['Placar Clube', 'Súmulas e scout'],

        self::TORNEIOS_GERENCIAR => ['Torneios', 'Catálogo de categorias, torneios e chaveamento'],
        self::TORNEIOS_INSCRICOES => ['Torneios', 'Inscrições e times (consultar, montar, remover, cancelar)'],
        self::TORNEIOS_RESULTADOS => ['Torneios', 'Lançar e corrigir resultados; gerar o código de lançamento pelo site'],
        self::TORNEIOS_PAGAMENTOS_BAIXA_MANUAL => ['Torneios', 'Baixa manual de inscrição (pago fora da eRede)'],
        self::TORNEIOS_PAGAMENTOS_ESTORNAR => ['Torneios', 'Estornar pagamento de inscrição'],

        self::INGRESSOS_GERENCIAR => ['Ingressos', 'Eventos, tipos de ingresso e lotes'],
        self::INGRESSOS_VENDAS => ['Ingressos', 'Pedidos e ingressos (consultar, vender no balcão, trocar titular, cancelar)'],
        self::INGRESSOS_VENDER => ['Ingressos', 'Só vender no balcão (vender, reimprimir as próprias vendas e ver o próprio caixa)'],
        self::INGRESSOS_CHECKIN => ['Ingressos', 'Check-in na entrada do evento'],
        self::INGRESSOS_CORTESIAS => ['Ingressos', 'Emitir cortesia (ingresso sem cobrança)'],
        self::INGRESSOS_CUPONS => ['Ingressos', 'Cupons de desconto (criar, editar, desativar)'],
        self::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL => ['Ingressos', 'Baixa manual de pedido (pago fora da eRede)'],
        self::INGRESSOS_PAGAMENTOS_ESTORNAR => ['Ingressos', 'Estornar pagamento de ingresso'],
        self::INGRESSOS_LISTAGEM => ['Ingressos', 'Extrair listagem dos compradores (nome, CPF e ingresso, por tipo e dia)'],
        self::INGRESSOS_DASHBOARD => ['Ingressos', 'Dashboard do evento (pagos, cortesias e entradas por sessão)'],

        // Financeiro (13/11/2026): as telas do módulo. Os nomes antigos
        // continuam (os setores já configurados não mudam); só o grupo e o
        // rótulo. A baixa manual e o estorno de Torneios e Ingressos ficam
        // nos módulos, porque acontecem nas telas deles.
        self::FINANCEIRO_RECEBIMENTOS => ['Financeiro', 'Visão geral e Recebimentos (Reservas, Torneios e Ingressos juntos)'],
        self::INGRESSOS_CAIXA_TODOS => ['Financeiro', 'Caixa de todas as pessoas e de todas as origens, com o site (fechamento)'],
        self::RESERVAS_PAGAMENTOS => ['Financeiro', 'Reservas: pagamentos (lista, detalhe e extração)'],
        self::RESERVAS_PAGAMENTOS_ESTORNAR => ['Financeiro', 'Reservas: estornar pagamento'],
        self::TORNEIOS_FINANCEIRO => ['Financeiro', 'Torneios: relatório financeiro'],
        self::INGRESSOS_FINANCEIRO => ['Financeiro', 'Ingressos: relatório financeiro'],
        self::FREELANCERS_FINANCEIRO => ['Financeiro', 'Freelancers: pagamento dos lotes e baixa'],

        self::REPLAY => ['RePET', 'Câmeras, layouts de logomarca e vídeos das quadras'],
        self::REPLAY_TRANSMISSAO => ['RePET', 'Transmissões ao vivo no YouTube: ligar, desligar e controlar o placar'],
        self::REPLAY_TRANSMISSAO_CANAL => ['RePET', 'Transmissões: trocar o canal do YouTube da quadra (stream key e URL RTMP)'],

        self::FUNCIONARIOS_GERENCIAR => ['Funcionários', 'Cadastro de funcionários, férias, afastamentos e importação por planilha'],
        self::FUNCIONARIOS_ESCALA_EDITAR => ['Funcionários', 'Escala: montar a escala do próprio setor (turnos, dias e padrões)'],
        self::FUNCIONARIOS_ESCALA_PUBLICAR => ['Funcionários', 'Escala: enviar a escala do próprio setor ao RH para aprovação (e retirar o envio)'],
        self::FUNCIONARIOS_ESCALA_APROVAR => ['Funcionários', 'Escala: aprovar (publicar) ou devolver ao setor as escalas enviadas ao RH'],
        self::FUNCIONARIOS_ESCALA_TODAS => ['Funcionários', 'Escala: ver as escalas de todos os setores (e montar, enviar ou aprovar, com as permissões acima)'],
        self::FUNCIONARIOS_ESCALA_REGRAS => ['Funcionários', 'Escala: limites de jornada com vigência e feriados'],

        self::DISPARO_EMAILS => ['Disparo de E-mails', 'Criar campanhas, importar listas de destinatários, enviar e manter o "Não enviar para"'],
        self::DISPARO_EMAILS_MULTICLUBES => ['Disparo de E-mails', 'Importar a lista de sócios do MultiClubes (filtros por tipo de título, situação, idade, sexo, titular/dependente)'],

        self::DOCUMENTACOES_EDITAR => ['Docs', 'Escrever e editar as documentações gerais e as dos próprios setores, e montar conjuntos'],
        self::DOCUMENTACOES_GERENCIAR => ['Docs', 'Documentações de qualquer setor: ler, editar, arquivar, excluir e ver quem leu'],

        self::BANCO_HORAS_ADMIN => ['Banco de Horas', 'Importar espelho de ponto'],

        self::TELEGRAM_LOGIN => ['Integrações', 'Login pela API do Telegram'],
        self::SOCIOS_CONSULTA => ['Outros', 'Consulta de sócios e acessos'],

        self::USUARIOS_GERENCIAR => ['Administração', 'Gerenciar usuários'],
        self::SETORES_GERENCIAR => ['Administração', 'Gerenciar setores e permissões'],
        self::INTEGRACOES_VISUALIZAR => ['Administração', 'Integrações: ver os sistemas externos, os tokens e o último uso de cada um'],
        self::INTEGRACOES_GERENCIAR => ['Administração', 'Integrações: cadastrar sistemas externos e gerar, rotacionar e revogar tokens da API'],

        self::HAL_ATENDIMENTO => ['HAL', 'Entrar na Plataforma HAL e atender (nível Atendente; cria o usuário lá no primeiro acesso)'],
        self::HAL_EDITOR => ['HAL', 'Nível Editor na Plataforma HAL: atende e publica avisos'],
        self::HAL_ADMIN => ['HAL', 'Nível Admin na Plataforma HAL: configurações, usuários, fluxos, créditos e relatórios'],
    ];

    /**
     * Habilidades que abrem com QUALQUER uma destas permissões do catálogo —
     * os itens do menu pedem uma habilidade só, e estas juntam várias. O
     * AppServiceProvider define os Gates a partir daqui, e a busca de guias da
     * HAL (IA) usa a mesma lista para dizer o que pedir a quem não alcança a
     * tela: uma fonte só, para as duas não divergirem.
     *
     * Não são permissões: não entram no CATALOG nem no banco.
     */
    public const ANY_OF = [
        // Escalas de funcionários: a lista abre para quem monta, publica, vê
        // todas ou cuida das regras; cada ação confere a sua.
        'acessar-escalas' => [
            self::FUNCIONARIOS_ESCALA_EDITAR, self::FUNCIONARIOS_ESCALA_PUBLICAR, self::FUNCIONARIOS_ESCALA_APROVAR,
            self::FUNCIONARIOS_ESCALA_TODAS, self::FUNCIONARIOS_ESCALA_REGRAS,
        ],
        // Motos elétricas do SIV: quem cadastra também consulta.
        'acessar-motos-eletricas' => [self::SIV_MOTOS_ELETRICAS, self::SIV_MOTOS_ELETRICAS_CADASTRAR],
        // Integrações: quem gerencia os tokens também vê a tela.
        'acessar-integracoes' => [self::INTEGRACOES_VISUALIZAR, self::INTEGRACOES_GERENCIAR],

        // Docs: escrever (nova documentação, editar, imagens, conjuntos) abre
        // para quem edita OU gerencia; cada documentação ainda confere a régua
        // do setor (Doc::isEditableBy).
        'escrever-documentacoes' => [self::DOCUMENTACOES_EDITAR, self::DOCUMENTACOES_GERENCIAR],

        // Documentos: quem atende no balcão OU quem só consulta os assinados
        // (a mesma regra de SignatureDocumentPolicy::viewAny).
        'acessar-documentos-assinatura' => [self::ASSINATURA_DOCUMENTOS, self::ASSINATURA_CONSULTAR],

        // Ingressos: a lista de eventos e a tela do evento abrem para quem
        // alcança qualquer parte do módulo; o que cada um faz lá dentro
        // continua na permissão própria.
        'acessar-ingressos' => [
            self::INGRESSOS_GERENCIAR, self::INGRESSOS_VENDAS, self::INGRESSOS_CHECKIN,
            self::INGRESSOS_FINANCEIRO, self::INGRESSOS_CAIXA_TODOS, self::INGRESSOS_CUPONS,
            self::INGRESSOS_LISTAGEM, self::INGRESSOS_DASHBOARD, self::INGRESSOS_VENDER,
        ],

        // Ingressos › Vender (03/12/2026): a atendente (`ingressos.vender`) ou
        // quem já recebia por fora no balcão (`ingressos.pagamentos.baixa-manual`).
        'vender-ingressos' => [self::INGRESSOS_VENDER, self::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL],

        // Financeiro › Caixa (desde 13/11/2026, antes só dos ingressos): quem
        // recebe no balcão (baixa manual de Reservas, Torneios ou Ingressos,
        // venda ou cortesia de ingresso) vê o próprio caixa; com
        // `ingressos.caixa.todos` (o fechamento), o de todos.
        'ver-caixa-financeiro' => [
            self::RESERVAS_PAGAMENTOS_BAIXA_MANUAL, self::TORNEIOS_PAGAMENTOS_BAIXA_MANUAL,
            self::INGRESSOS_VENDAS, self::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL,
            self::INGRESSOS_CORTESIAS, self::INGRESSOS_CAIXA_TODOS, self::INGRESSOS_VENDER,
        ],

        // Fila de revisão interna: a revisão comum ou a da coordenação (ver
        // SignatureReviewService).
        'acessar-revisao-assinatura' => [self::ASSINATURA_REVISAR, self::ASSINATURA_REVISAR_COORDENACAO],

        // Termo de Menores: termos, tablet ou histórico; cada tela confere a sua.
        'acessar-termo-menores' => [
            self::ASSINATURA_TERMO_MENORES_GERENCIAR, self::ASSINATURA_TERMO_MENORES_PAREAR,
            self::ASSINATURA_TERMO_MENORES_HISTORICO, self::ASSINATURA_TERMO_MENORES_EMITIR,
            self::ASSINATURA_TERMO_MENORES_ENTRADA,
        ],

        // Biblioteca de cláusulas e modelos (Contratos): quem redige consulta
        // (e usa no editor); quem tem `contratos.biblioteca` também cadastra,
        // edita e exclui (SignatureContractPolicy::manageLibrary).
        'acessar-biblioteca-contratos' => [self::ASSINATURA_CONTRATOS, self::CONTRATOS_BIBLIOTECA],

        // O guia do módulo de assinatura abre para quem alcança QUALQUER parte
        // dele (inclui as três do Termo de Menores).
        'acessar-guia-assinatura' => [
            self::ASSINATURA_DOCUMENTOS, self::ASSINATURA_CONSULTAR, self::ASSINATURA_MODELOS,
            self::ASSINATURA_REVISAR, self::ASSINATURA_REVISAR_COORDENACAO, self::ASSINATURA_DIRETORIA,
            self::ASSINATURA_CONTRATOS, self::CONTRATOS_ASSINATURA, self::ASSINATURA_TERMO_MENORES_GERENCIAR,
            self::ASSINATURA_TERMO_MENORES_PAREAR, self::ASSINATURA_TERMO_MENORES_HISTORICO,
            self::ASSINATURA_TERMO_MENORES_EMITIR, self::ASSINATURA_TERMO_MENORES_ENTRADA,
        ],
    ];

    /**
     * As permissões do catálogo que abrem uma habilidade: ela mesma, se é do
     * catálogo; as do ANY_OF, se é composta; nenhuma, se é regra de cargo
     * (`coordinate-sector`) ou desconhecida.
     *
     * @return list<string>
     */
    public static function grantedBy(string $ability): array
    {
        if (isset(self::ANY_OF[$ability])) {
            return self::ANY_OF[$ability];
        }

        return self::exists($ability) ? [$ability] : [];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::CATALOG);
    }

    public static function exists(string $name): bool
    {
        return isset(self::CATALOG[$name]);
    }

    public static function label(string $name): string
    {
        return self::CATALOG[$name][1] ?? $name;
    }

    public static function group(string $name): string
    {
        return self::CATALOG[$name][0] ?? 'Outros';
    }

    /**
     * Catálogo agrupado para as telas: grupo => [nome => rótulo].
     *
     * @return array<string, array<string, string>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::CATALOG as $name => [$group, $label]) {
            $groups[$group][$name] = $label;
        }

        return $groups;
    }
}
