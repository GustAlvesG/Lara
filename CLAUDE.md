Caso preciso, atualize este documento livremente incluindo mais regras, mas nunca removendo regras anteriores.

NUNCA APAGAR O BANCO DE DADOS COM REFRESHDATABASE OU QUALQUER OUTRAO COMANDO;

Todos os processos precisam ser documentados. Toda atualização precisa também atualizar a documentação.

Ao criar uma nova função que tenha permissão, a mesma deve ser incluída no banco de forma a poder ser vinculada a setores no sistema. A inclusão deve ser feita por meio do script de deploy sem que desconfigure permissões já existentes.

Como fazer: declare a permissão no catálogo `App\Authorization\Permissions` (a constante e a linha em `CATALOG`, com grupo e rótulo). O seed padrão `PermissionCatalogSeeder`, que `deploy_prod.sh` e `deploy_hml.sh` rodam depois das migrations, cria no banco o que ainda não existe. A permissão nasce sem setor: não atrele a nenhum setor no código; os setores pertinentes são configurados na tela de Setores. Não crie migration só para incluir permissão.

Sempre atualizar o que for pertinente. Uma mudança só está pronta quando tudo o que depende dela acompanha: documentação em `docs/`, guia do usuário, testes, catálogo de permissões e seed padrão, scripts de deploy, `.env.example` e configuração, e o cache de rotas quando uma rota muda.

Os módulos Freelancers, Tercerizados, Home Assistant, Reservas se comunicam com aplicações externas via API. Sempre que qualquer alteração for feita, gere um prompt para orientar outro agent Claude Code das alterações necessárias na outra aplicação.

Os prompts gerados devem ser salvos em docs/prompts e referenciados para qual sistema externo é: Lara Externos, NextJS, IA

O módulo Assinaturas também se comunica com aplicação externa desde 21/10/2026: a assinatura remota por link usa o site externo em Next.js (o mesmo das Reservas) pela API `/api/assinatura/remota/*`. A mesma regra vale: mudou essa API ou o fluxo de quem assina, atualize `docs/funcionalidades/assinatura-remota-prompt-site.md` e gere o prompt para o agent do site.

O módulo Ingressos (desde 27/10/2026) também se comunica com o site externo em Next.js (o mesmo das Reservas e dos Torneios) pela API `/api/tickets/*`: o Lara é o backend, a venda é no site. Mudou essa API ou o fluxo de compra, atualize `docs/funcionalidades/ingressos-site-prompt.md` e gere o prompt para o agent do site. O check-in dos ingressos pelo Monitor de Acesso mexe na API da portaria (Terceirizados): gere também o prompt para o agent do app da guarita.

O módulo Lara (IA) também se comunica com aplicação externa nos dois sentidos: O Lara chama a VM da IA (`/perguntar`, `/reiniciar`, `/health`) e a IA consulta O Lara pelas APIs `/api/information/search`, `/api/avisos/search` e `/api/guias/search` (desde 28/10/2026). O `/perguntar` leva o contexto da tela (`contexto`) desde 28/10/2026 e o erro da tela (`erro`, botão "Verificar com a Lara") desde 30/10/2026. Mudou alguma dessas chamadas ou o formato da resposta, atualize `docs/funcionalidades/lara-ia-consultas.md` e gere o prompt para o agent da VM da IA (os prompts da IA ficam em `docs/prompts/IA/`; modelo em `docs/prompts/IA/lara-ia-guias-prompt.md`). A busca de avisos segue a privacidade do aviso (`Aviso::scopeAddressedTo`): mudou a régua de privacidade, a busca muda junto.

Para cada módulo, crie um resumo do funcionamento dele em markdown para orientar outro agente claude code que vá fazer alguma nova implementação. Esse markdown de resumo deve ficar dentro docs/resumo-modulos e nomeado com o nome do módulo que aparece no Menu

Sempre se refira ao sistema como "O Lara", nunca "A Lara".

O "guia do usuário" de cada módulo mora em `docs/guias/<modulo>.md` (desde 28/10/2026), escrito para quem usa as telas, no formato de `docs/funcionalidades/guias-do-usuario.md`. É dele que o HAL (IA) tira as respostas de "como faço…": mudou uma tela, um botão, um fluxo ou uma regra que o funcionário percebe, atualize o guia do módulo na mesma mudança. Módulo novo no menu ganha guia novo. Renomeou um item do menu ou uma rota citada em `<!-- telas: -->`, ajuste o guia — o `tests/Feature/UserGuidesContentTest.php` acusa.


O módulo RePET também chama aplicação externa desde 06/11/2026: a aba Transmissões usa a API do servidor do rePET (`/status`, `/broadcast/*`, `/live/*`, Bearer `REPET_API_TOKEN`) pelo `App\Services\Replay\RepetClient`. O token nunca vai para o repositório. Ligar transmissão publica no YouTube: teste sempre com `Http::fake` e nunca chame start/live/replay no servidor real sem autorização explícita. Ponto, set e volume em passo não são idempotentes: não coloque retry. Mudou o uso dessa API, atualize `docs/funcionalidades/replay.md` (seção Transmissões).
Desde 06/11/2026 a aba Transmissões também troca o canal do YouTube da quadra (`GET/PUT /quadras/{q}/youtube`, permissão `replay.transmissao.canal`). A stream key é segredo: nunca a devolva ao navegador, nunca a registre em log e não use a rota do rePET que lê a key inteira; nunca troque a key do servidor real "para testar".

O módulo Financeiro (desde 13/11/2026) junta os recebimentos de Reservas, Torneios e Ingressos e o pagamento dos freelancers. O estorno pela eRede é um só (`App\Services\Finance\PaymentRefunder`): não escreva outro. Módulo novo que receba pagamento usa o trait `App\Models\Concerns\FinancePayment` e entra no `App\Services\Finance\FinanceLedger` (mais um bloco no UNION), senão some da Visão geral, dos Recebimentos e do Caixa. Detalhes em `docs/funcionalidades/financeiro.md`.

Tokens da API (desde 17/11/2026): quem chama O Lara de fora usa um token por instalação, gerado em Administração › Integrações, com escopo e validade (`docs/funcionalidades/gestao-tokens.md`). Toda rota nova de `routes/api.php` para sistema externo leva `api_token:<escopo>` com um escopo de `App\Support\ApiTokens\ApiScopes` — nunca `api_token` sem escopo (o `ApiRouteScopesTest` acusa). Sistema externo novo ganha escopo novo no catálogo. O texto do token nunca vai para log, e o `API_TOKEN` do .env só sai depois que a lista "Chamadas sem token da tela" zerar.

Reservas virou dois módulos em 26/11/2026: **Quadras** (por horário) e **Espaços Sociais** (dia inteiro, com aprovação). As permissões continuam `reservas.*` e o código é compartilhado (`PlaceGroup.category`); onde as regras acima dizem "Reservas", valem para os dois. O site Next.js tem dois caminhos para o espaço social — Local › Calendário (`/api/social/availability`) e Calendário › Local (`/api/social/calendar` e `/api/social/availability/day`): mudou a disponibilidade, os três mudam juntos, e o prompt vai para o agent do site.

O módulo Docs (desde 01/12/2026, menu "Docs", rotas `club-docs.*` — `docs.*` é o leitor dos `.md` do repositório) é a documentação dos processos do clube e substitui o site docs.clubedosfuncionarios.com.br. Ler não pede permissão: a régua é o setor da documentação e mora no `App\Models\Docs\Doc` (`isReadableBy`, `isEditableBy`, `scopeReadableBy`) — toda consulta nova de documentação passa por ela. Gravar só pelo `DocWriter` (versão é imutável, nada se sobrescreve) e HTML só pelo `DocContent` (tag nova no editor entra na allow-list do `DocHtmlSanitizer`). Ele também se comunica com a IA: o HAL busca em `GET /api/docs/search` com a mesma régua da tela. Mudou essa API, o formato da resposta ou a régua, atualize `docs/funcionalidades/lara-ia-consultas.md` e gere o prompt em `docs/prompts/IA/`. Detalhes em `docs/funcionalidades/docs.md`.

Desde 01/12/2026 os `.md` de `docs/guias` (para todos os setores), da raiz de `docs/` e de `docs/funcionalidades` (só para a TI) também são documentações do Docs, trazidas pelo `php artisan docs:sync-repo` no deploy (`RepositoryDocsSync`, `docs.source_path`). Continue escrevendo nos arquivos — eles são a fonte, e o Docs não deixa editar essas documentações pela tela. A antiga tela Documentação (`docs.*`) só redireciona para o Docs. Pasta nova de documentação que deva aparecer no Docs entra em `RepositoryDocsSync::SOURCES`, com quem lê.
