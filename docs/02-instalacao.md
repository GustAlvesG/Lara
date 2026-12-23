# 2. Instalação e Configuração

## Requisitos

- **PHP** >= 8.2 (com extensões `pdo_mysql` e, para a base externa, `pdo_sqlsrv`/`sqlsrv`)
- **Composer** 2.x
- **Node.js** 18, 20 ou 22+ e npm (build do front-end com Vite 6 — exigência do Vite desde 23/12/2026)

### Dependências do front-end e alertas do npm

O `package.json` só tem dependências de build (nada vai para o navegador sem passar pelo Vite).
Em 23/12/2026 o `npm ci` do deploy acusava 20 vulnerabilidades (3 críticas); foram zeradas
subindo o Vite 5 → **6.4.6** e o `laravel-vite-plugin` → **1.3** (o Vite 5 inteiro está na
faixa vulnerável) e atualizando o `package-lock.json`. Os mínimos do `package.json` ficaram nas
versões corrigidas, para o lock não voltar atrás.

Para revisar de novo: `npm audit`. Prefira `npm audit fix` (sem `--force`) e, quando ele pedir
versão maior, suba à mão o mínimo que resolve e rode `npm run build`. O `--force` pula versões
maiores sem perguntar (no caso acima, iria direto ao Vite 8). Mude `package.json` e
`package-lock.json` sempre juntos: o deploy de produção usa `npm ci`, que recusa os dois fora
de sincronia.
- **MySQL** 8.x (banco principal)
- **SQL Server** (opcional — base externa MultiClubes para sócios/acessos)

## Passo a passo

```bash
# 1. Instalar dependências PHP e JS
composer install
npm install

# 2. Criar o arquivo de ambiente e gerar a chave
cp .env.example .env
php artisan key:generate

# 3. Configurar o .env (ver seção abaixo)

# 4. Rodar as migrações e os seeders
php artisan migrate
php artisan db:seed

# 5. Compilar assets
npm run dev      # desenvolvimento
npm run build    # produção

# 6. Subir o servidor de desenvolvimento
php artisan serve
```

## Variáveis de ambiente (`.env`)

### Aplicação
```env
APP_NAME=Laravel
APP_LOCALE=pt_BR
APP_TIMEZONE=America/Sao_Paulo
APP_URL=http://localhost
```

### Banco principal (MySQL)
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=
```

### Banco secundário — SQL Server (MultiClubes)
Usado pelos models `Access`, `Visitor` e por consultas diretas de `Member`.
```env
MC_DB_CONNECTION=sqlsrv
MC_DB_HOST=
MC_DB_PORT=1433
MC_DB_DATABASE=
MC_DB_USERNAME=
MC_DB_PASSWORD=
```

### Pagamentos (Itaú / Rede)
```env
ITAU_CLIENT_ID=
ITAU_CLIENT_SECRET=
REDE_PV=
REDE_TOKEN=
REDE_BASE_URL=
```

### Telegram
```env
TELEGRAM_BOT_TOKEN=
```

### WhatsApp / Meta
```env
WHATSAPP_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_VERIFY_TOKEN=
```

### Token da API
Desde 17/11/2026 cada sistema externo usa o próprio token, gerado em Administração › Integrações
([gestao-tokens.md](funcionalidades/gestao-tokens.md)). O `API_TOKEN` é o token antigo, aceito
enquanto `API_TOKEN_LEGACY_ENABLED=true`.
```env
API_TOKEN=
API_TOKEN_LEGACY_ENABLED=true
API_TOKEN_PORTARIA_ENFORCED=false
API_TOKEN_ROTATION_GRACE_DAYS=7
API_TOKEN_EXPIRING_DAYS=30
```

### E-mail e filas
```env
MAIL_MAILER=log        # smtp em produção
QUEUE_CONNECTION=database
SESSION_DRIVER=database
CACHE_STORE=database
```

### Replay (vídeos das quadras)
```env
# Site de locação de espaços — destino do link do e-mail do sócio.
REPLAY_PORTAL_URL=https://locacao.clubedosfuncionarios.com.br
# Só para compor o overlay ANIMADO (GIF -> WebM com canal alpha).
REPLAY_FFMPEG_PATH=ffmpeg
# Pasta dos clipes no FTP (mesmo servidor e conta das FTP_*, salvo REPLAY_FTP_*).
REPLAY_FTP_ROOT=Lara/Repet
```

Duas exigências de **servidor**, não de aplicação:

1. **Pasta `Lara/Repet` no FTP**, já existente (o driver não cria a raiz), com a conta do Lara
   podendo **ler e apagar** nela e o sistema de captura podendo gravar. O clipe não passa mais
   pelo upload do PHP: o limite de 256M antes exigido deixou de ser necessário (13/10/2026).
2. **ffmpeg instalado** — opcional. Sem ele o módulo funciona inteiro: logomarca em GIF animado
   sai parada (primeiro quadro) e a API entrega só o PNG. A tela de layouts avisa.

Token da integração com o sistema de captura: `php artisan replay:token captura-producao`.

Transmissão ao vivo (RePET › Transmissões): é o Lara que chama o servidor do rePET.

```env
REPET_API_URL=http://IP-DO-SERVIDOR-REPET:8000
# Chave nomeada gerada no servidor do rePET para o Lara. Só no .env do servidor.
REPET_API_TOKEN=
```

Confira sem efeito colateral com `php artisan tinker --execute="dump(app(App\Services\Replay\RepetClient::class)->status());"`.

## Filas (processamento assíncrono)

O webhook do WhatsApp é processado por um **Job** (`ProcessWhatsAppWebhook`) na fila
`database`. Para processá-la:

```bash
php artisan queue:work
```

## Deploy

O repositório inclui `deploy_hml.sh` (homologação) e `deploy_prod.sh` (produção). O de produção
faz, nesta ordem: backup do banco, `git pull`, `composer install`, `npm ci` + build, migrations,
o seed padrão de permissões (`PermissionCatalogSeeder`), caches, permissões de pasta, worker de
filas, cron e reinício do servidor web. Ele para no primeiro erro e diz em que linha parou.

### Chaves do `.env.example` que faltam no `.env`

**Um worker de fila só.** Os dois scripts garantem que a fila tenha exatamente um `queue:work`,
o programa `lara-queue` do Supervisor. A cada deploy: outro programa do Supervisor que rode o
`queue:work` desta instalação é parado e o arquivo dele em `/etc/supervisor/conf.d/` é renomeado
para `.desativado-<data>` (guardado, não apagado); o `numprocs` do `lara-queue` volta a 1; o
`lara-queue` é reiniciado; e `queue:work` aberto à mão recebe `TERM` (termina o job em andamento
e sai). No fim o script diz quantos workers ficaram no ar. Dois workers já fizeram o bot do
WhatsApp responder com configuração antiga (o deploy reiniciava um só) e podem processar fora de
ordem duas mensagens da mesma conversa. Um worker de fila dedicada (comando com `--queue=`) não
é tratado como duplicata e fica.

A cada deploy, logo depois do `git pull` e de novo no fim, o `deploy_prod.sh` lista as chaves
que existem no `.env.example` e **não** existem no `.env` do servidor, cada uma com o comentário
que a antecede no `.env.example` (o bloco de linhas com `#` logo acima; chaves seguidas sob o
mesmo comentário o compartilham). É só aviso — o deploy não para por isso: quem decide se a chave
precisa de valor naquele servidor é quem está fazendo o deploy, e o comentário diz para que ela
serve. Chave comentada no `.env` (`# CHAVE=...`) conta como ausente.

Por isso, **toda chave nova entra no `.env.example` com um comentário acima** dizendo para que
serve: é esse texto que aparece no deploy.

### "Há arquivos versionados alterados direto no servidor"

Antes do `git pull`, o `deploy_prod.sh` confere se alguém editou arquivo versionado direto no
servidor — e para, em vez de sobrescrever. Três coisas aparecem diferentes **sempre**, sem ninguém
ter editado nada, e o script as trata sozinho:

| O que aparece | Por quê | O que o script faz |
|---|---|---|
| `.gitignore` de `storage/` e `bootstrap/cache/` | o próprio deploy dá `chmod 775` nessas pastas, e o git vê a troca de permissão como alteração | `git config core.fileMode false`: modo de arquivo não conta como mudança |
| `bootstrap/cache/packages.php` e `services.php` | cache de pacotes do Laravel, refeito pelo `composer install` | restaura antes do pull; os arquivos **não são mais versionados** |
| `package-lock.json` | um `npm install` antigo o alterava | restaura antes do pull (o deploy usa `npm ci`, que não o altera) |

Arquivo **novo**, não versionado (`??` no `git status`) — imagem enviada pelo sistema em
`public/images`, por exemplo — não bloqueia o deploy nem entra na lista do aviso.

Se o aviso aparecer mesmo assim, é alteração de verdade: confira o arquivo, e use
`git checkout -- <arquivo>` para descartar ou `git stash` para guardar.

> Arquivo gerado em tempo de execução não deve ser versionado. Se um novo aparecer nessa lista a
> cada deploy, o conserto é tirá-lo do git (`git rm --cached`), e não acrescentar exceção.

## Testes

```bash
php artisan test     # ou ./vendor/bin/phpunit
```
Configuração em `phpunit.xml` (usa banco em memória/sqlite por padrão para testes).
