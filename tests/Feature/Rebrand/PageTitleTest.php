<?php

namespace Tests\Feature\Rebrand;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\View\PageTitle;
use Illuminate\Support\Facades\Blade;
use Tests\Feature\Rebrand\Concerns\RendersScreens;
use Tests\TestCase;

/** Título da guia do navegador: "Lara - X", X sendo a página aberta. */
class PageTitleTest extends TestCase
{
    use RendersScreens;

    private function guia(string $blade, string $rota = 'fleet.index'): string
    {
        config(['app.name' => 'Lara']);
        $this->actingAs($this->usuario(new UserAccess([P::SIV_FROTA])));
        $this->requisicaoEm($rota);

        preg_match('#<title>(.*?)</title>#s', Blade::render($blade), $m);

        return $m[1];
    }

    public function test_usa_o_titulo_da_tela(): void
    {
        $this->assertSame('Lara - Histórico de viagens', $this->guia(
            '<x-app-layout><x-page-title title="Histórico de viagens" /><h2>Outra seção</h2></x-app-layout>'
        ));
    }

    public function test_titulo_informado_vence_o_da_tela(): void
    {
        $this->assertSame('Lara - Dashboard', $this->guia(
            '<x-app-layout page-title="Dashboard"><h1>Olá, Pessoa</h1></x-app-layout>'
        ));
    }

    public function test_sem_titulo_na_tela_vale_o_nome_no_menu(): void
    {
        $this->assertSame('Lara - Frota', $this->guia('<x-app-layout><p>Nada</p></x-app-layout>'));
    }

    public function test_nome_com_caractere_especial_sai_escapado_uma_vez(): void
    {
        $this->assertSame('Lara - Som &amp; Luz &lt;b&gt;', $this->guia(
            '<x-app-layout><x-page-title :title="\'Som & Luz <b>\'" /></x-app-layout>'
        ));
    }

    public function test_titulo_pula_script_e_texto_so_do_alpine(): void
    {
        $this->assertSame('Quinta 12 de março', PageTitle::heading(
            '<script>x = "<h1>Relatório</h1>"</script><h1 x-text="a > b"></h1><h2>Quinta<span>12 de março</span></h2>'
        ));
        $this->assertNull(PageTitle::heading('', '<p>Nada</p>'));
    }

    public function test_sem_pagina_fica_so_o_nome_do_sistema(): void
    {
        config(['app.name' => 'Lara']);

        $this->assertSame('Lara', PageTitle::make());
    }
}
