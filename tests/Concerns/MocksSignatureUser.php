<?php

namespace Tests\Concerns;

use App\Models\User;
use Mockery;

/**
 * Usuário falso para os testes web do módulo de assinatura.
 *
 * Mesmo motivo de {@see MocksPlacarUser}: o model User está preso à conexão
 * `mysql` e os testes só rodam em SQLite — qualquer consulta de verdade
 * (permissões do Spatie, setores, notificações) tentaria abrir a conexão do
 * `.env` de dentro da suíte.
 *
 * Aqui o ponto interceptado é `can()`/`canAny()`, e não os métodos de setor:
 *
 *  - o middleware `permission:` do Spatie chama `canAny()`;
 *  - a Policy chama `can()`;
 *  - e o menu do layout, que renderiza em TODA tela, pergunta por `can()`
 *    para cada item — incluindo os Gates de freelancer, cotação e placar, que
 *    por baixo chamariam métodos do model que vão ao banco.
 *
 * `hasRole`, `isCoordinator` e `unreadNotifications` entram pelo mesmo motivo
 * registrado em MocksPlacarUser: são as três checagens do layout que não
 * passam por `can()`.
 */
trait MocksSignatureUser
{
    /**
     * @param  array<int, string>  $permissoes  nomes das permissões que este usuário tem
     * @param  array<int, string>  $acessoTotal  setores de acesso total dele (Gerência, Diretoria, TI)
     */
    protected function usuarioComPermissoes(array $permissoes = [], array $acessoTotal = []): User
    {
        $user = Mockery::mock(User::class)->makePartial();

        // O acesso efetivo é o que o Gate::before do catálogo consulta — pela
        // rota (`can:`), pela policy e pelo menu. Devolvido pronto, nada vai
        // ao banco (o User é preso à conexão mysql).
        $user->shouldReceive('access')->andReturn(new \App\Authorization\UserAccess($permissoes, $acessoTotal));

        $user->shouldReceive('hasRole')->andReturn(false);
        $user->shouldReceive('isCoordinator')->andReturn(false);

        // Setor 1 (ver CreatesSignatureSchema). `byDefault`: o teste que precisa
        // de outro setor, ou da Gerência, redefine.
        $user->shouldReceive('sectorIds')->andReturn([1])->byDefault();
        $user->shouldReceive('isManagementMember')->andReturn(false)->byDefault();

        $semNotificacoes = Mockery::mock();
        $semNotificacoes->shouldReceive('latest')->andReturnSelf();
        $semNotificacoes->shouldReceive('limit')->andReturnSelf();
        $semNotificacoes->shouldReceive('get')->andReturn(collect());
        $user->shouldReceive('unreadNotifications')->andReturn($semNotificacoes);

        $user->id = 1;
        $user->name = 'Atendente de Teste';

        return $user;
    }
}
