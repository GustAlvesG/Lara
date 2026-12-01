# HAL — Assistente de IA (chat interno)

## O que é

Um chat de pergunta e resposta dentro do portal, ligado a um agente de IA ("HAL"; até 05/11/2026 se chamava "Lara") que roda
numa **VM separada** (Ollama + base de conhecimento do estatuto do clube). O funcionário
pergunta em linguagem natural e recebe a resposta na própria tela.

O portal não hospeda o modelo: ele só faz uma chamada HTTP para a VM da IA e mostra o que
voltou.

## Para quem

Quem tem a permissão **`lara`** — hoje, a TI (acesso total). A permissão é própria (e não
"todo mundo logado") para permitir liberar o chat aos poucos: dê a um setor ou a uma pessoa
na tela de Setores/Usuários.

## Pré-requisitos (`.env`)

| Variável | Padrão | Para que serve |
|----------|--------|----------------|
| `LARA_ENABLED` | `false` | Liga/desliga o chat sem deploy. |
| `LARA_BASE_URL` | — | `http://<ip-da-vm>:3000`. **Vazio = chat desativado.** |
| `LARA_TIMEOUT` | `60` | Segundos de espera pela resposta. |
| `LARA_RESET_TIMEOUT` | `10` | Segundos de espera do "Nova conversa". |
| `LARA_HEALTH_TIMEOUT` | `3` | Segundos de espera do health check. |
| `LARA_HEALTH_TTL` | `30` | Segundos de cache do health check. |
| `LARA_HISTORY_TTL_HOURS` | `24` | Espelha a expiração da memória da IA. |
| `LARA_MAX_INPUT_CHARS` | `1000` | Tamanho máximo da pergunta. |
| `LARA_FALLBACK_MESSAGE` | "Vou te transferir…" | Texto exibido quando a IA não responde. |

### A cadeia de timeouts

Os três limites são escalonados de propósito, do mais interno para o mais externo:

| Camada | Limite | O que faz ao estourar |
|--------|--------|-----------------------|
| Serviço da IA | 22s | Devolve o fallback dele com `transferir: true` |
| Portal (`LARA_TIMEOUT`) | 60s | Devolve o fallback com `status = erro` |
| Trava por usuário | `LARA_TIMEOUT + 10` = 70s | Libera a próxima pergunta |
| Navegador | `LARA_TIMEOUT + 10` = 70s | Mostra "O HAL demorou demais para responder" |
| PHP (`set_time_limit`) | `LARA_TIMEOUT + 30` = 90s | Erro 500 (não deve acontecer) |

**Só `LARA_TIMEOUT` se ajusta** — os outros quatro derivam dele no código.
Encurtá-lo para menos que o teto da IA faria o portal desistir de respostas que
estavam a caminho, e o modelo continuaria gerando texto que ninguém leria.

Latência medida contra a VM real (modelo aquecido, 2026-08-03): `/health` em
0,19s, perguntas em 4,2s e 8,9s. Os 60s são folga para o pior caso — se a média
observada em `lara_messages` subir para perto disso, o problema é capacidade da
VM, não configuração daqui.

Sobre o `set_time_limit`: em Linux o `max_execution_time` conta apenas tempo de
CPU, então a espera pela IA não entra na conta e ele não é o que segura a
requisição em produção. A chamada fica porque em Windows (ambiente de dev) o
tempo medido é real, e porque é barata.

> **Acima de ~50s, conferir o Apache.** O deploy roda em Apache
> (`deploy_hml.sh`). Se ele conversa com o PHP por proxy (php-fpm) ou fcgid, o
> timeout dele corta por fora e devolve **504 antes** de qualquer limite da
> aplicação — o funcionário veria erro de servidor em vez da frase de fallback.
>
> Descobrir qual é o caso, no servidor:
>
> ```bash
> apache2ctl -M | grep -E 'php|proxy_fcgi|fcgid'
> ```
>
> | Módulo | Diretiva | Padrão | Ação com `LARA_TIMEOUT=60` |
> |--------|----------|--------|-----------------------------|
> | `php_module` (mod_php) | — | — | Nada a fazer |
> | `proxy_fcgi_module` | `ProxyTimeout` (herda de `Timeout`) | 60s | Subir para 90s |
> | `fcgid_module` | `FcgidIOTimeout` | 40s | Subir para 90s |
>
> Conferir também `request_terminate_timeout` no pool do php-fpm (padrão `0`,
> desligado — mas algumas distribuições preenchem).

O endereço da VM **não vai para o repositório** — a segurança do endpoint é de rede (só o IP
do portal alcança a porta 3000) e ele não exige token.

## Fluxo passo a passo

### 1. Abrir o chat — o balão (desde 28/10/2026)

O chat não tem mais tela própria. É um **balão no canto inferior direito**, em toda tela do
sistema, para quem tem a permissão `lara`; ele abre um **painel lateral** à direita (no celular,
a tela inteira, e o balão fica acima da doca flutuante de baixo). Fecha pelo X ou pelo Esc.

- `GET /lara` (a busca Ctrl+K, os favoritos e links antigos; fora do painel de Módulos desde 11/11/2026) não mostra tela: volta para a
  página de onde a pessoa veio — ou o início — com o balão já aberto.
- **Nada é carregado com a página.** O layout roda em toda tela, então o health check da VM e o
  histórico só são pedidos quando o painel abre, por `GET /lara/conversa`, que devolve
  `{mensagens, configurado, disponivel, pendente}`.
- **O painel acompanha a navegação.** Aberto ou fechado fica guardado na aba do navegador
  (`sessionStorage`), então trocar de tela não fecha o chat.
- **Pergunta no meio da troca de tela.** O `ask()` segue rodando no servidor mesmo se a pessoa sair
  da página (`ignore_user_abort`). Na tela seguinte, `pendente: true` (última mensagem é uma
  pergunta feita há menos de `LARA_TIMEOUT + 10s`) faz o balão mostrar "pensando" e consultar a
  cada 3 s até a resposta aparecer. Resposta que chega com o painel fechado acende um ponto no balão.

**O robô do HAL** (29/10/2026). O balão é o mascote — um robô branco e grená que acena, dentro
de um anel grená — e o robô de corpo inteiro aparece também como avatar (cabeçalho do painel, respostas, "pensando") e grande, acenando,
na conversa vazia. Arquivos em `public/images/lara/`:

| Arquivo | Uso | Tamanho |
|---|---|---|
| `lara-balao.webp` | Balão (animado, robô no anel, mostrado a 72 px de altura) | ~550 KB |
| `lara-balao.png` | Balão parado, para quem pede menos movimento | ~32 KB |
| `lara-robo-320.webp` | Conversa vazia (animado, 160 px); só baixa quando o painel abre vazio | ~980 KB |
| `lara-robo.png` | Imagem parada, para quem pede menos movimento (`prefers-reduced-motion`) | ~80 KB |
| `lara-robo-cabeca.png` | Avatar redondo (96×96) | ~13 KB |

Foram gerados do GIF original (1920×1080, 211 quadros, 20 MB, **fundo preto opaco**) por
`scripts/tratar-robo-lara.py` (`python -I scripts/tratar-robo-lara.py <gif> public/images/lara`):
recorta o robô, troca o preto do fundo por transparência — o ligado à borda e as áreas fechadas de
**preto puro**, como o vão entre o braço e o capacete; olhos e boca, azul-marinho escuro, ficam —,
desfaz a franja escura das bordas, usa um quadro sim, um não (mesma duração total, 7 s) e grava
WebP animado com alfa (GIF só tem transparência binária e deixaria contorno escuro no tema claro).
O balão vem de outro GIF (1920×1080, 395 quadros de 30 ms, 76 MB): o robô dentro do anel, com
o miolo cinza. Sai do mesmo script com `--balao` (`python -I scripts/tratar-robo-lara.py <gif>
public/images/lara --balao`): um quadro a cada três (90–100 ms, mesmos 13 s), 144 px de altura, e
sem a regra das áreas fechadas — aqui o vão do braço já é o cinza do anel, e a regra apagaria a
pupila. Para trocar o mascote, rode o script com o GIF novo e confira num fundo claro e num escuro.

O health check (`GET {LARA_BASE_URL}/health`, cache de 30 s) e a conversa vigente — em
`lara_messages`, identificada por um `conversation_uuid` na sessão — vêm nessa chamada. O campo de
envio fica bloqueado em dois casos, com mensagens diferentes: **desativada** (falta
`LARA_ENABLED`/`LARA_BASE_URL`, decisão nossa) e **fora do ar** (health check falhou, chamado
para a TI).

Se a última mensagem da conversa tiver mais de `LARA_HISTORY_TTL_HOURS`, o painel abre uma
conversa nova. É o espelho da expiração da memória do lado da IA: sem isso o funcionário veria o
assunto antigo e o HAL não lembraria nada dele.

### Verificar um erro com o HAL (30/10/2026)

Quando a tela mostra um erro, quem tem a permissão `lara` vê **Verificar com o HAL**. O balão
descobre o erro em três lugares, todos no layout, sem mexer nas telas:

| Origem | De onde vem | Onde aparece o botão |
|---|---|---|
| Retorno de ação | `session('error')`, `$errors` da validação, `?error=` na URL | Sobre o balão e no painel |
| Ação por `fetch` sem recarregar | O balão observa respostas `>= 400` de pedidos não GET da própria origem (fora `/lara/`), numa cópia, sem interferir na tela | Sobre o balão e no painel |
| Página de erro | `resources/views/errors/pagina.blade.php` (401, 402, 403, 404, 419, 429, 500, 503, `4xx`, `5xx`) | No meio da página e no painel |

O clique manda `POST /lara/perguntar` com `erro: {status, texto}` em vez de `mensagem`;
`App\Services\Lara\ScreenError` filtra o texto e monta a pergunta (formato para a IA em
[lara-ia-consultas.md](lara-ia-consultas.md)). A resposta traz `pergunta`, que substitui o rótulo
da bolha.

Limites conhecidos: erros mostrados só por `alert()` ou em variável própria de tela sem `fetch` com
falha HTTP (falha de rede, câmera) não acionam o botão; pedidos por `$.ajax`/`XMLHttpRequest`
também não. Quem não está logado (login, ou 404 de endereço inexistente, que roda sem sessão) vê a
página de erro sem o botão.

As páginas de erro ficam fora do layout de propósito, e o que consulta dados está em `try`: com o
banco fora do ar, a página aparece sem o botão.

### 2. Perguntar — `POST /lara/perguntar`
Grava a pergunta, chama `POST {LARA_BASE_URL}/perguntar` com `{usuario_id, mensagem}`, grava a
resposta e devolve o texto para a tela. O `usuario_id` enviado é `portal_{id do usuário}` — é
a chave do histórico em memória do lado da IA.

### 3. Nova conversa — `POST /lara/reiniciar`
Chama `POST {LARA_BASE_URL}/reiniciar` (limpa o histórico do lado da IA) e sorteia um
`conversation_uuid` novo na sessão. O histórico antigo continua no banco, só sai da tela.

## Entidades

| Entidade | Campos principais |
|----------|-------------------|
| LaraMessage | `user_id`, `conversation_uuid`, `role` (`user`/`assistant`), `conteudo`, `status`, `latencia_ms`, `erro`, `created_at` |

### Os quatro `status` (é por eles que se mede a qualidade)

| Status | Significa | De onde vem |
|--------|-----------|-------------|
| `ok` | Resposta de verdade — inclusive quando o HAL encaminha o assunto por decisão dele | `transferir: false` ou campo ausente |
| `fallback` | A IA quebrou: timeout dela, limite de 3 chamadas simultâneas ou erro do modelo | `transferir: true` |
| `erro` | Não chegamos a falar com a IA: rede, HTTP != 2xx, corpo inválido | Falha no portal |
| `desativado` | Nem tentamos: integração desligada | Configuração |

A distinção `ok` x `fallback` só existe porque a IA passou a mandar o campo `transferir`. Sem
ele, a frase "Vou te transferir para o setor responsável" seria idêntica nos dois casos e a
taxa de erro real ficaria invisível.

## Regras de negócio

- **A chamada é síncrona.** O modelo roda em CPU e uma resposta pode levar até ~30s. Por isso
  o controller chama `set_time_limit()`: o `max_execution_time` padrão do PHP-FPM (30s) mataria
  a requisição antes da hora e o funcionário veria erro 500 em vez do texto de fallback.
- **Uma pergunta por vez, por funcionário** (`Cache::lock`). Cada pergunta segura um worker do
  PHP-FPM por até 30s; sem a trava, alguém apertando "enviar" várias vezes derruba o portal.
- **A IA nunca "não responde".** Falha de rede, HTTP de erro ou corpo inesperado viram a frase
  de fallback com `status = erro`. O status existe porque a própria IA usa a mesma frase quando
  não sabe responder — sem ele, queda de rede e transferência legítima ficariam indistinguíveis.
- **Não há retry.** Repetir depois de um timeout dobraria a carga com a VM já saturada — que é,
  aliás, a causa mais provável da primeira falha.
- **O histórico tem dois donos.** A IA guarda contexto em memória (expira em 24h de inatividade,
  ou quando o processo dela reinicia); o portal guarda o texto no banco. A tela acompanha a
  expiração de 24h abrindo uma conversa nova, mas não tem como saber de um restart da IA — nesse
  caso a conversa continua na tela e o HAL não lembra dela.
- **A resposta é limitada na origem** (`num_predict=300` no modelo, 3–4 parágrafos em texto
  corrido). O portal não trunca nem reformata o que chega.
- **A resposta é exibida como texto puro** (`x-text`, nunca `x-html`): o conteúdo vem de um
  modelo de linguagem e não pode virar HTML executável na tela.
- Retenção: `php artisan app:prune-lara-messages --days=90`.

## Mensagens/erros

| Situação | O que o funcionário vê |
|----------|------------------------|
| IA fora do ar / erro interno | A frase de `LARA_FALLBACK_MESSAGE`, como se fosse uma resposta |
| Mais de 3 conversas simultâneas na VM | A mesma frase, na hora (a IA nem enfileira) |
| Pergunta anterior ainda em curso | "Sua pergunta anterior ainda está sendo respondida…" (HTTP 429) |
| Pergunta vazia, curta ou longa demais | Mensagem de validação (HTTP 422) |
| `LARA_ENABLED=false` ou sem `LARA_BASE_URL` | "O HAL está desativado no momento" |
| Health check falhou | "O HAL não está respondendo agora — o servidor dele pode estar reiniciando" |
| Demora acima de `LARA_TIMEOUT + 10s` | "O HAL demorou demais para responder…" |

## O que a IA consulta no Lara

Além do estatuto, a IA consulta O Lara por API, com o `api_token`:
`GET /api/information/search` (informações, públicas) e, desde 28/10/2026,
`GET /api/avisos/search` (avisos, filtrados pelo funcionário que pergunta — a IA repassa o
mesmo `usuario_id: "portal_{id}"` que recebe do Lara) e `GET /api/guias/search` (os
[guias do usuário](guias-do-usuario.md), para ensinar a usar O Lara, dizendo em cada seção se a
pessoa alcança a tarefa). Desde 01/12/2026 também `GET /api/docs/search` (as documentações do
módulo [Docs](docs.md), com a régua de setor da tela). Também desde 28/10, `POST /perguntar` leva o **contexto da tela** em que
a pessoa está (`contexto: {modulo, pagina, caminho, rota}`), para "como faço isso aqui?". Contrato
completo em [lara-ia-consultas.md](lara-ia-consultas.md).

## Como testar sem a tela

```bash
curl -s http://<ip-da-vm>:3000/health

curl -X POST http://<ip-da-vm>:3000/perguntar \
  -H "Content-Type: application/json" \
  -d '{"usuario_id": "func_teste", "mensagem": "qual o horário da academia?"}'
```

Rodar **do servidor web** (é ele que faz a chamada). No nosso caso o PHP-FPM roda na mesma VM
do banco (`192.168.10.10`), que é a liberada na porta 3000 — mas se um dia o portal sair dessa
máquina, a liberação de rede precisa acompanhar.

## Rollout

1. Deploy com `LARA_ENABLED=false`.
2. `php artisan migrate` (a permissão `lara` vem do catálogo de acesso).
3. Conceder `lara` a 2–3 pessoas (permissão individual, na tela de Usuários).
4. Preencher `LARA_BASE_URL`, ligar `LARA_ENABLED=true` e rodar
   **`php artisan config:cache`**.

> O `deploy_hml.sh` roda `config:cache`, então o `.env` fica congelado no cache:
> editar uma variável sem recachear não muda nada. Pelo mesmo motivo, o valor
> em `config/services.php` é só o padrão de quem **não** tem a variável no
> `.env` — quem tem, o `.env` manda.
5. Acompanhar `lara_messages` antes de abrir para todos:

```sql
SELECT status, COUNT(*), ROUND(AVG(latencia_ms)) AS media_ms, MAX(latencia_ms) AS pior_ms
FROM lara_messages
WHERE role = 'assistant' AND created_at >= NOW() - INTERVAL 1 DAY
GROUP BY status;
```

`fallback` subindo significa problema na VM da IA (timeout ou concorrência); `erro` subindo
significa problema de rede entre o portal e ela. São donos diferentes.

## Referência técnica

- Controller: `LaraChatController` · Request: `AskLaraRequest`
- Service: `App\Services\Lara\LaraClient` (+ DTO `LaraAnswer`)
- Model: `LaraMessage` · Command: `app:prune-lara-messages`
- View: `resources/views/partials/lara-widget.blade.php` (balão e painel, incluído no layout
  por `@can`); a tela `lara/index` foi removida em 28/10/2026
- Testes do balão: `tests/Feature/LaraWidgetTest.php`
- Testes: `tests/Unit/LaraClientTest.php`, `tests/Feature/LaraMessageHistoryTest.php`
- Consultas da IA ao Lara: [lara-ia-consultas.md](lara-ia-consultas.md)
