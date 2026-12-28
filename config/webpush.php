<?php

/*
 * Notificação push no computador (28/12/2026), pelo pacote
 * laravel-notification-channels/webpush. Chega com o Chrome/Edge rodando em
 * segundo plano, mesmo sem nenhuma janela do Lara aberta. Ver
 * docs/funcionalidades/notificacoes-push.md.
 *
 * As chaves VAPID se geram UMA vez por servidor (`php artisan webpush:vapid`,
 * que grava no .env) e não mudam mais: trocar invalida a inscrição de todos
 * os computadores. Sem as chaves, o push fica desligado e o resto (sino,
 * pop-up dentro do Lara) segue igual.
 */
return [

    'vapid' => [
        // Vazio: o pacote usa o endereço do Lara (APP_URL).
        'subject' => env('VAPID_SUBJECT'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    'model' => \NotificationChannels\WebPush\PushSubscription::class,

    'table_name' => 'push_subscriptions',

    // A mesma conexão do User (presa a `mysql`, ver o model): a inscrição é
    // uma relação morph do usuário.
    'database_connection' => 'mysql',

    // Push sai pela fila; mesmo assim, não deixar um serviço de push lento
    // segurar o worker.
    'client_options' => ['timeout' => 10, 'connect_timeout' => 5],

    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),

];
