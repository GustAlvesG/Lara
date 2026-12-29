<?php

/*
|--------------------------------------------------------------------------
| Login integrado (SSO) com a Plataforma HAL (Django) — desde 28/12/2026
|--------------------------------------------------------------------------
|
| O Lara é quem confere a senha; a Plataforma nunca vê senha nenhuma. Quem
| clica no item do menu (ou chega pela tela de login da Plataforma) passa por
| /sso/entrar, ganha um código de uso único e a Plataforma troca o código
| pelos dados da pessoa em POST /api/sso/exchange. Detalhes em
| docs/funcionalidades/sso-plataforma.md.
|
| Sem SSO_CALLBACK_URL o SSO fica desligado: o item some do menu e
| /sso/entrar responde 404.
*/

return [
    // Nome do sistema no menu e nas telas do Lara.
    'name' => env('SSO_APP_NAME', 'HAL'),

    // Para onde o Lara manda o navegador com o código (rota da Plataforma).
    'callback_url' => env('SSO_CALLBACK_URL'),

    // Aviso de saída (back-channel): o Lara faz POST {sid} aqui quando a
    // pessoa sai do Lara. Só um aviso: a Plataforma confirma no Lara pelo
    // GET /api/sso/sessions/{sid} antes de derrubar a sessão. Vazio = sem aviso
    // (a Plataforma ainda descobre na próxima conferência).
    'backchannel_logout_url' => env('SSO_BACKCHANNEL_LOGOUT_URL'),

    // Para onde a Plataforma volta depois de sair pelo Lara (/sso/sair). Vazio
    // = tela de login do Lara.
    'post_logout_url' => env('SSO_POST_LOGOUT_URL'),

    // Validade do código de uso único, em segundos.
    'code_ttl_seconds' => (int) env('SSO_CODE_TTL_SECONDS', 60),

    // A conferência (GET /api/sso/sessions/{sid}) com a pessoa ativa renova a
    // sessão do Lara: usar a Plataforma conta como usar o Lara (28/12/2026).
    // false = a sessão do Lara vence por falta de uso do próprio Lara.
    'check_renews_session' => filter_var(env('SSO_CHECK_RENEWS_SESSION', true), FILTER_VALIDATE_BOOL),
];
