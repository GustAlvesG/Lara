<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Models\WorkSchedule\WorkSchedule;
use App\Notifications\BrowserPushMessage;
use App\Notifications\WorkScheduleReview;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\Concerns\MigratesAccessSchema;
use Tests\Concerns\SharesSqliteWithUserConnection;
use Tests\TestCase;

/**
 * Notificação push no computador (28/12/2026): o navegador inscreve o
 * computador; aviso do sino com `popup: true` vira push; logout desinscreve.
 * O canal de push de verdade é trocado por um falso — nada sai para o
 * Google/Microsoft.
 */
class BrowserPushTest extends TestCase
{
    use MigratesAccessSchema;
    use SharesSqliteWithUserConnection;

    private const FCM = 'https://fcm.googleapis.com/fcm/send/abc123:APA91b-teste';

    /** @var \ArrayObject<int, array{user: int, notification: BaseNotification}> */
    private \ArrayObject $pushed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAccessSchema();
        Artisan::call('migrate', ['--path' => [
            'database/migrations/2026_12_28_100000_create_push_subscriptions_table.php',
            'database/migrations/2026_06_10_000001_create_notifications_table.php',
            'database/migrations/2026_06_10_000002_create_avisos_table.php',
            'database/migrations/2026_06_10_000003_avisos_privacy_and_lembretes.php',
            'database/migrations/2026_06_10_000004_create_aviso_views_table.php',
            'database/migrations/2026_06_10_000006_create_tags_tables.php',
            'database/migrations/2026_06_12_000002_create_aviso_user_table.php',
            'database/migrations/2026_07_31_120000_add_mandatory_reading_to_avisos.php',
        ]]);
        $this->shareSqliteWithUserConnection();

        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);

        $this->pushed = new \ArrayObject();
        $this->app->instance(WebPushChannel::class, new class($this->pushed) {
            public function __construct(private \ArrayObject $pushed) {}

            public function send($notifiable, BaseNotification $notification): void
            {
                $this->pushed->append(['user' => $notifiable->id, 'notification' => $notification]);
            }
        });
    }

    private function subscribe(User $user, string $endpoint = self::FCM): void
    {
        $user->updatePushSubscription($endpoint, 'BPublicKeyDoNavegador', 'authToken', 'aes128gcm');
    }

    private function review(): WorkScheduleReview
    {
        $schedule = new WorkSchedule();
        $schedule->id = 7;

        return new WorkScheduleReview($schedule, 'submitted', 'Escala para aprovar', 'Fulano enviou a escala de Portaria — janeiro de 2027.');
    }

    public function test_aviso_com_popup_vira_push_so_para_quem_tem_computador_inscrito(): void
    {
        $withPc = $this->makeUser('Com Computador');
        $withoutPc = $this->makeUser('Sem Computador');
        $this->subscribe($withPc);

        Notification::send([$withPc, $withoutPc], $this->review());

        // As duas no sino; o push, só para quem inscreveu um computador.
        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertCount(1, $this->pushed);
        $this->assertSame($withPc->id, $this->pushed[0]['user']);

        $push = $this->pushed[0]['notification'];
        $this->assertInstanceOf(BrowserPushMessage::class, $push);
        $id = DB::table('notifications')->where('notifiable_id', $withPc->id)->value('id');
        $payload = $push->toWebPush($withPc, $push)->toArray();
        $this->assertSame('Escala para aprovar', $payload['title']);
        $this->assertStringContainsString('Fulano enviou a escala', $payload['body']);
        // Abre marcando como lida; a tag (id do sino) evita aviso repetido.
        $this->assertSame(route('notifications.markRead', $id, false), $payload['data']['url']);
        $this->assertSame($id, $payload['tag']);
        $this->assertSame(BrowserPushMessage::TTL_SECONDS, $push->toWebPush($withPc, $push)->getOptions()['TTL']);
    }

    public function test_aviso_sem_popup_ou_sem_chaves_nao_vira_push(): void
    {
        $user = $this->makeUser('Inscrito');
        $this->subscribe($user);

        $plain = new class extends BaseNotification {
            public function via($n): array { return ['database']; }
            public function toArray($n): array { return ['title' => 'Aviso comum', 'message' => 'x']; }
        };
        $user->notify($plain);
        $this->assertCount(0, $this->pushed, 'Sem popup: só o sino.');

        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);
        $user->notify($this->review());
        $this->assertCount(0, $this->pushed, 'Sem as chaves VAPID o push fica desligado.');
        $this->assertSame(2, DB::table('notifications')->count());
    }

    public function test_inscricao_aceita_so_servico_de_push_conhecido_e_o_teste_vai_so_para_este_computador(): void
    {
        $user = $this->makeUser('Do RH');
        $body = ['endpoint' => self::FCM, 'keys' => ['p256dh' => 'BKey', 'auth' => 'Auth'], 'contentEncoding' => 'aes128gcm'];

        // Endereço da rede interna: recusado (o servidor faria um POST nele).
        $this->actingAs($user)->postJson(route('notifications.push.store'), ['endpoint' => 'https://10.0.0.5/admin'] + $body)
            ->assertStatus(422);
        $this->actingAs($user)->postJson(route('notifications.push.store'), ['endpoint' => 'http://fcm.googleapis.com/x'] + $body)
            ->assertStatus(422);
        $this->assertSame(0, $user->pushSubscriptions()->count());

        $other = 'https://wns2-bl2p.notify.windows.com/w/?token=outro';
        $this->subscribe($user, $other);

        $this->actingAs($user)->postJson(route('notifications.push.store'), $body + ['test' => true])
            ->assertOk()->assertSessionHas('push_endpoint', self::FCM);
        $this->assertSame(2, $user->pushSubscriptions()->count());

        // O aviso de teste: só para o computador que acabou de ligar.
        $this->assertCount(1, $this->pushed);
        $test = $this->pushed[0]['notification'];
        $this->assertSame(self::FCM, $test->onlyEndpoint);
        $this->assertSame([self::FCM], $user->routeNotificationForWebPush($test)->pluck('endpoint')->all());
        $this->assertCount(2, $user->fresh()->routeNotificationForWebPush($this->review()));

        // Computador compartilhado: o mesmo navegador passa para quem logou.
        $colleague = $this->makeUser('Colega');
        $this->actingAs($colleague)->postJson(route('notifications.push.store'), $body)->assertOk();
        $this->assertSame(1, $user->pushSubscriptions()->count());
        $this->assertSame(1, $colleague->pushSubscriptions()->count());

        // Desligar neste computador.
        $this->actingAs($colleague)->deleteJson(route('notifications.push.destroy'), ['endpoint' => self::FCM])->assertOk();
        $this->assertSame(0, $colleague->pushSubscriptions()->count());
    }

    public function test_sair_do_lara_desinscreve_este_navegador(): void
    {
        $user = $this->makeUser('Sai do Lara');
        $this->subscribe($user);
        $this->subscribe($user, 'https://fcm.googleapis.com/fcm/send/outro-computador');

        // A sessão guarda o endpoint deste navegador (gravado na inscrição).
        $this->actingAs($user)->withSession(['push_endpoint' => self::FCM])->post(route('logout'));

        $this->assertSame(['https://fcm.googleapis.com/fcm/send/outro-computador'], $user->pushSubscriptions()->pluck('endpoint')->all());
    }

    public function test_sem_chaves_nao_inscreve_nem_mostra_o_botao(): void
    {
        $user = $this->makeUser('Qualquer');

        $this->actingAs($user)->get(route('avisos.index'))->assertOk()
            ->assertSee('data-push-box', false)->assertSee('/sw.js', false);

        config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

        $this->actingAs($user)->postJson(route('notifications.push.store'), [
            'endpoint' => self::FCM, 'keys' => ['p256dh' => 'BKey', 'auth' => 'Auth'],
        ])->assertNotFound();
        $this->actingAs($user)->get(route('avisos.index'))->assertOk()->assertDontSee('/sw.js', false);
    }
}
