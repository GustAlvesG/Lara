# HAL (Plataforma) — resumo para quem vai mexer

A Plataforma HAL (Django) — não confundir com o HAL (IA), o chat do Lara, resumido em `HAL (IA).md`.

Documentação completa: [sso-plataforma.md](../funcionalidades/sso-plataforma.md). Guia do usuário:
[docs/guias/plataforma.md](../guias/plataforma.md).

## Em uma frase

A Plataforma (Django, sistema da casa) usa o login do Lara (SSO, desde 28/12/2026). O item
"HAL" do menu (nome do `SSO_APP_NAME`) leva ao `/sso/entrar`, que entrega um código de uso único à Plataforma. O
servidor dela troca o código pelo `sid` e pela pessoa (setores e permissões) e confere o `sid` a
cada minuto. Sair de um sai do outro.

## Regras que não podem quebrar

- `sso_sessions` se grava e se revoga **só** pelo `App\Services\Sso\SsoBroker`.
- O destino do redirect é sempre o `SSO_CALLBACK_URL`, nunca um parâmetro da requisição.
- O código só existe como hash. Código, `sid` e id da sessão nunca vão para log.
- `user` na API nunca leva senha, PIN, CPF nem telefone. Campo novo exige atualizar o prompt do
  Django.
- O listener do `Logout` (`SsoBroker::handleLogout`, no `AppServiceProvider`) é o que derruba a
  Plataforma quando a pessoa sai do Lara. Não tire.
- `/sso/sair` só desloga se o `sid` for da sessão do navegador.
- A conferência viva renova a sessão do Lara (`SsoBroker::renewLaraSession`, desde 28/12/2026): mexe só
  no `last_activity`, depois de confirmar que a sessão está viva (vencida não ressuscita). Desliga com
  `SSO_CHECK_RENEWS_SESSION=false`.
- Rotas `/api/sso/*` com `api_token:sso`.
- O item do menu tem `'config' => 'sso.callback_url'`: some sem configuração. O `Navigation::build`
  respeita essa chave para qualquer item.

## Peças

`config/sso.php`, `SsoBroker`, `SsoController` (web), `SsoApiController` (API), `SsoSession`,
migration `2026_12_28_120000_create_sso_sessions_table`, teste `tests/Feature/Sso/SsoPlatformTest.php`,
prompt `docs/prompts/Django/sso-plataforma-prompt.md`.

## Mudou algo?

Mudou a API, o formato de `user`, o `state` ou a saída: atualize `sso-plataforma.md`, gere ou
atualize o prompt em `docs/prompts/Django/` e, se o funcionário perceber, o guia.

## Permissões

`hal.atendimento`, `hal.editor`, `hal.admin` (grupo HAL): o Lara só repassa; a Plataforma tira o nível
(admin > editor > atendimento). O acesso total também as alcança, por decisão de 28/12/2026.
