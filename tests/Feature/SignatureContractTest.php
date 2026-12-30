<?php

namespace Tests\Feature;

use App\Exceptions\ContractException;
use App\Mail\SignatureContractDecisionMail;
use App\Mail\SignatureContractReviewMail;
use App\Models\Sector;
use App\Models\SignatureContract;
use App\Models\SignatureContractModel;
use App\Models\SignatureContractParty;
use App\Models\SignatureContractVersion;
use App\Models\SignatureDocument;
use App\Models\User;
use App\Services\Signature\Contracts\ContractContent;
use App\Services\Signature\Contracts\ContractDocxExporter;
use App\Services\Signature\Contracts\ContractRecipients;
use App\Services\Signature\Contracts\ContractRenderer;
use App\Services\Signature\Contracts\ContractService;
use App\Services\Signature\Directors\DirectorAreaService;
use App\Services\Signature\SignatureFieldTypes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesContractSchema;
use Tests\Concerns\MocksSignatureUser;
use Tests\TestCase;

/**
 * Contratos (Assinaturas → Contratos): redigir em cláusulas, validar na
 * Gerência e gerar o documento de assinatura em rascunho.
 *
 * O que estes testes travam: numeração e remissão automáticas (a remissão
 * acompanha a cláusula quando a ordem muda), extenso, a lista de problemas
 * que trava o envio, o ciclo enviar → devolver → reenviar → aprovar com
 * versões e observações, o número único para todos os setores dado na
 * aprovação, o documento congelado e enviado na aprovação (desde
 * 11/12/2026: o Clube primeiro, a contratada depois do presidente), aditivo,
 * reabertura e o recorte por setor (só a Gerência vê todos e valida).
 */
class SignatureContractTest extends TestCase
{
    use CreatesContractSchema;
    use MocksSignatureUser;

    private Sector $compras;
    private Sector $rh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createContractSchema();
        $this->createPermissionSchema();

        Storage::fake(config('signature.disk'));
        Queue::fake();
        Mail::fake();

        $this->compras = Sector::create(['name' => 'Compras']);
        $this->rh = Sector::create(['name' => 'RH']);

        $this->criaPresidente();

        // Destinatários e diretores consultam `users` (conexão mysql): trocados aqui.
        $destinatarios = \Mockery::mock(ContractRecipients::class);
        $destinatarios->shouldReceive('reviewers')->andReturn(['coordenador.gerencia@example.com']);
        $destinatarios->shouldReceive('author')->andReturn('compradora@example.com');
        $this->app->instance(ContractRecipients::class, $destinatarios);

        $diretores = \Mockery::mock(DirectorAreaService::class);
        $diretores->shouldReceive('options')->andReturn([]);
        $diretores->shouldReceive('signerData')->andReturnUsing(fn(int $area, int $user) => [
            'name' => 'Alex Ribeiro da Silva',
            'cpf' => '52998224725',
            'email' => 'presidente@example.com',
            'phone' => null,
            'member_id' => null,
            'user_id' => $user,
            'director_area_id' => $area,
            'director_area_name' => 'Presidência',
            'director_role' => 'primary',
        ]);
        $this->app->instance(DirectorAreaService::class, $diretores);
    }

    private function service(): ContractService
    {
        return app(ContractService::class);
    }

    private function renderer(): ContractRenderer
    {
        return app(ContractRenderer::class);
    }

    private function contrato(?Sector $setor = null, array $troca = []): SignatureContract
    {
        $contrato = $this->service()->create(($setor ?? $this->compras)->id, ($setor ?? $this->compras)->name, null, null, 7, 'Compradora');

        $contrato->forceFill(['content' => $this->conteudoCompleto($troca)])->save();

        return $contrato->fresh();
    }

    /** @param array<int, string> $permissoes */
    private function usuario(array $sectorIds, bool $gerencia = false, array $permissoes = ['assinatura.contratos']): User
    {
        $user = $this->usuarioComPermissoes($permissoes);
        $user->shouldReceive('sectorIds')->andReturn($sectorIds);
        $user->shouldReceive('isManagementMember')->andReturn($gerencia);

        return $user;
    }

    // ---------------------------------------------------------------- texto

    public function test_numera_clausulas_e_itens_e_escreve_o_extenso(): void
    {
        $html = $this->renderer()->html($this->conteudoCompleto(), null);

        $this->assertStringContainsString('CLÁUSULA PRIMEIRA – OBJETO', $html);
        $this->assertStringContainsString('CLÁUSULA TERCEIRA – MULTA', $html);
        $this->assertStringContainsString('<strong>1.1</strong> - Manutenção', $html);
        $this->assertStringContainsString('<strong>1.1.1</strong> - Pára-raios', $html);
        $this->assertStringContainsString('R$ 8.900,00 (oito mil e novecentos reais)', $html);
        $this->assertStringContainsString('10% (dez por cento)', $html);
        $this->assertStringContainsString('previsto no item 2.1', $html);
        $this->assertStringContainsString('A <strong>CONTRATADA</strong> é pessoa jurídica', $html);
        // Cabeçalho fixo desde 05/11/2026 (o título digitado é só o nome interno).
        $this->assertStringContainsString('CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS DA CSN E A.C.S TRADING LTDA.', $html);
        // O clube pelo CNPJ escolhido, representado pelo presidente.
        $this->assertStringContainsString('32.500.951/0005-40', $html);
        $this->assertStringContainsString('representado por seu Presidente, Alex Ribeiro da Silva', $html);
    }

    public function test_a_remissao_acompanha_a_clausula_quando_a_ordem_muda(): void
    {
        $conteudo = $this->conteudoCompleto();
        // A cláusula do Valor vai para o fim: o item citado passa de 2.1 para 3.1.
        $conteudo['clauses'] = [$conteudo['clauses'][0], $conteudo['clauses'][2], $conteudo['clauses'][1]];

        $html = $this->renderer()->html($conteudo, null);

        $this->assertStringContainsString('previsto no item 3.1', $html);
        $this->assertStringContainsString('CLÁUSULA SEGUNDA – MULTA', $html);
    }

    public function test_contrato_completo_nao_tem_erro(): void
    {
        $erros = collect($this->renderer()->problems($this->conteudoCompleto()))->where('level', 'error');

        $this->assertSame([], $erros->pluck('message')->all());
    }

    public function test_aponta_o_que_falta_e_o_que_parece_erro(): void
    {
        $conteudo = $this->conteudoCompleto([
            'clauses' => [
                ['uid' => 'clum000001', 'title' => 'Obrigações', 'items' => [
                    ['uid' => 'itum000011', 'level' => 1, 'html' => '<p>A CONTRADATA paga [[valor_inexistente]] conforme [[ref:naoexiste1]].</p>'],
                    ['uid' => 'itum000012', 'level' => 1, 'html' => '<p>Sujeita à cláusula penal do item 7.1.</p>'],
                ]],
            ],
        ]);
        $conteudo['parties'][0]['document'] = '11111111111111';

        $mensagens = collect($this->renderer()->problems($conteudo));
        $erros = $mensagens->where('level', 'error')->pluck('message')->join(' | ');
        $avisos = $mensagens->where('level', 'warning')->pluck('message')->join(' | ');

        $this->assertStringContainsString('[[valor_inexistente]]', $erros);
        $this->assertStringContainsString('Remissão no item 1.1 aponta para uma cláusula ou item que não existe mais', $erros);
        $this->assertStringContainsString('CNPJ de A.C.S TRADING LTDA inválido', $erros);
        $this->assertStringContainsString('"CONTRADATA"', $avisos);
        $this->assertStringContainsString('quis dizer CONTRATADA', $avisos);
        $this->assertStringContainsString('item 7.1', $avisos);
    }

    public function test_sem_presidente_o_contrato_nao_vai_a_gerencia(): void
    {
        \App\Models\SignatureDirectorAreaHolder::query()->update(['ended_at' => now()]);

        $erros = collect(app(ContractRenderer::class)->problems($this->conteudoCompleto()))->where('level', 'error');

        $this->assertTrue($erros->contains(fn($p) => str_contains($p['message'], 'Não há titular na área')));
    }

    public function test_texto_base_da_qualificacao_e_editavel_e_o_padrao_nao_muda(): void
    {
        $renderer = app(ContractRenderer::class);
        $padrao = \App\Services\Signature\Contracts\ContractContent::normalize($this->conteudoCompleto());

        // Em branco = o texto de sempre.
        $this->assertSame('', $padrao['qualification']['club']);
        $this->assertSame('', $padrao['parties'][0]['text']);
        $html = $renderer->html($padrao, null);
        $this->assertStringContainsString('Pelo presente instrumento particular, as partes a seguir qualificadas:', $html);
        $this->assertStringContainsString(', pessoa jurídica de direito privado, com sede à ', $html);
        $this->assertStringContainsString('neste ato representado por seu Presidente, ', $html);

        // Editado: as palavras mudam, os dados continuam vindo da aba Partes.
        $conteudo = $this->conteudoCompleto();
        $conteudo['qualification'] = ['intro' => 'Entre as partes abaixo:', 'club' => '{nome}, associação civil, CNPJ {cnpj}, pelo Presidente {presidente};'];
        $conteudo['parties'][0]['text'] = '{Nome}, empresa com endereço em {endereco}, CNPJ {documento}, aqui por {representante} <b>{campo errado}</b>;';
        $editado = \App\Services\Signature\Contracts\ContractContent::normalize($conteudo);
        $html = $renderer->html($editado, null);

        $this->assertStringContainsString('<p>Entre as partes abaixo:</p>', $html);
        $this->assertStringContainsString('associação civil, CNPJ ', $html);
        $this->assertStringContainsString('<strong>' . e($editado['parties'][0]['name']) . '</strong>, empresa com endereço em ' . e($editado['parties'][0]['address']), $html);
        $this->assertStringContainsString('&lt;b&gt;{campo errado}&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('pessoa jurídica de direito privado, com sede à ' . e($editado['parties'][0]['address']), $html);

        $avisos = collect($renderer->problems($editado))->pluck('message')->join(' | ');
        $this->assertStringContainsString('{campo errado} não é um campo conhecido', $avisos);

        // Escrever de novo o texto padrão volta a ser "padrão".
        $conteudo['parties'][0]['text'] = \App\Services\Signature\Contracts\ContractQualification::PJ;
        $this->assertSame('', \App\Services\Signature\Contracts\ContractContent::normalize($conteudo)['parties'][0]['text']);
    }

    // ---------------------------------------------------------------- ciclo

    public function test_envia_devolve_reenvia_e_aprova_congelando_e_enviando_ao_clube(): void
    {
        config(['signature.remote.site_url' => 'https://site.example']);
        $contrato = $this->contrato();

        $v1 = $this->service()->submit($contrato, 'Primeira versão', 7, 'Compradora');

        $this->assertSame(1, $v1->version);
        $this->assertSame(SignatureContract::STATUS_IN_REVIEW, $contrato->fresh()->status);
        Mail::assertSent(SignatureContractReviewMail::class, fn($m) => $m->hasTo('coordenador.gerencia@example.com'));

        $this->service()->returnToAuthor($contrato->fresh(), 'Rever o valor', ['clvalor001' => 'O valor está errado.'], 9, 'Gerente');

        $contrato = $contrato->fresh();
        $this->assertSame(SignatureContract::STATUS_RETURNED, $contrato->status);
        $this->assertSame(SignatureContractVersion::DECISION_RETURNED, $contrato->latestVersion()->decision);
        $this->assertSame(['clvalor001', null], $contrato->comments()->pluck('clause_uid')->sortDesc()->values()->all());
        Mail::assertSent(SignatureContractDecisionMail::class, fn($m) => $m->hasTo('compradora@example.com'));

        $input = $this->conteudoCompleto();
        $input['variables'][0]['value'] = '9.500,00';
        $this->service()->save($contrato, $input, 7, 'Compradora');
        $this->service()->submit($contrato->fresh(), null, 7, 'Compradora');

        $resultado = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        $contrato = $contrato->fresh();
        $this->assertSame(SignatureContract::STATUS_APPROVED, $contrato->status);
        $this->assertSame('CT-e - 1/' . now()->format('y'), $contrato->number);
        $this->assertSame(2, $contrato->current_version);

        /** @var SignatureDocument $documento */
        $documento = $resultado['document'];
        $this->assertNotNull($documento);
        $this->assertSame($documento->id, $contrato->signature_document_id);
        // Congelado na aprovação (11/12/2026; antes ficava em rascunho).
        $documento = $documento->fresh();
        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $documento->status);
        $this->assertNotNull($documento->frozen_at);
        $this->assertTrue($documento->template->single_use);
        $this->assertTrue($documento->template->requires_initials);
        $this->assertStringContainsString('R$ 9.500,00 (nove mil e quinhentos reais)', $documento->template->body_html);
        $this->assertStringContainsString('[[data_da_assinatura]]', $documento->template->body_html);
        $this->assertSame(SignatureFieldTypes::DATE_SIGNING_LONG, $documento->template->variables[0]['type']);
        $this->assertStringContainsString('[[assinatura:p1]]', $documento->template->body_html);
        $this->assertStringStartsWith('CT-e - 1/', $documento->title);

        // Presidente (diretor) + quem assina pela contratada + testemunha.
        $signers = $documento->signers()->orderBy('position')->get();
        $this->assertSame(['Alex Ribeiro da Silva', 'Maria Márcia Prazeres do Prado', 'Edalmo de Mendonça'], $signers->pluck('name')->all());
        $this->assertSame(50, $signers[0]->user_id);
        $this->assertSame('CONTRATANTE', $signers[0]->party_label);
        $this->assertSame('CONTRATADA — A.C.S TRADING LTDA', $signers[1]->party_label);
        $this->assertSame('Testemunha', $signers[2]->party_label);

        // O link foi para o presidente; a contratada espera; a testemunha sem e-mail fica pendente.
        $this->assertSame(1, $signers[0]->remoteLinks()->count());
        $this->assertNotNull($signers[0]->fresh()->director_notified_at, 'o link é o aviso do diretor');
        $this->assertSame(0, $signers[1]->remoteLinks()->count());
        $this->assertSame(0, $signers[2]->remoteLinks()->count());
        Mail::assertSent(\App\Mail\SignatureRemoteLinkMail::class, fn($m) => $m->hasTo('presidente@example.com'));
        Mail::assertNotSent(\App\Mail\SignatureRemoteLinkMail::class, fn($m) => $m->hasTo('contato@acs.example.com'));
        Queue::assertNotPushed(\App\Jobs\NotifySignatureDirector::class);
        $this->assertStringContainsString('Maria Márcia Prazeres do Prado recebe depois da assinatura do presidente', $resultado['summary']);
        $this->assertTrue(collect($resultado['warnings'])->contains(fn($w) => str_contains($w, 'Edalmo de Mendonça: sem e-mail')));
        $envio = $contrato->events()->where('event', 'signing_sent')->first();
        $this->assertSame(['Alex Ribeiro da Silva'], $envio->payload['para']);
        $this->assertSame(['Maria Márcia Prazeres do Prado'], $envio->payload['aguardam']);

        // A testemunha assinando não libera a contratada; o presidente, sim.
        $signers[2]->forceFill(['status' => \App\Models\SignatureSigner::STATUS_SIGNED, 'signed_at' => now()])->save();
        $this->service()->signatureSigned($documento->fresh(), $signers[2]->fresh());
        $this->assertSame(0, $signers[1]->remoteLinks()->count());

        $signers[0]->forceFill(['status' => \App\Models\SignatureSigner::STATUS_SIGNED, 'signed_at' => now()])->save();
        $this->service()->signatureSigned($documento->fresh(), $signers[0]->fresh());
        $this->assertSame(1, $signers[1]->remoteLinks()->count());
        Mail::assertSent(\App\Mail\SignatureRemoteLinkMail::class, fn($m) => $m->hasTo('contato@acs.example.com'));

        // Assinar de novo (outra assinatura) não manda um segundo link.
        $this->service()->signatureSigned($documento->fresh(), $signers[0]->fresh());
        $this->assertSame(1, $signers[1]->remoteLinks()->count());
    }

    public function test_sem_assinatura_remota_configurada_o_diretor_recebe_o_aviso_do_tablet(): void
    {
        config(['signature.remote.site_url' => '']);
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');

        $resultado = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $resultado['document']->fresh()->status);
        $this->assertSame([], $resultado['dispatch']['sent']);
        $this->assertTrue(collect($resultado['warnings'])->contains(fn($w) => str_contains($w, 'avisado para assinar no tablet')));
        Queue::assertPushed(\App\Jobs\NotifySignatureDirector::class);
    }

    public function test_aprovado_que_nao_congela_fica_em_rascunho_com_o_motivo(): void
    {
        config(['signature.remote.site_url' => 'https://site.example']);
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');

        // O congelamento recusa (aqui: conferência por e-mail e a testemunha sem e-mail).
        config(['signature.contracts.identity_check' => \App\Models\SignatureTemplate::IDENTITY_EMAIL]);
        $resultado = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        $this->assertSame(SignatureContract::STATUS_APPROVED, $contrato->fresh()->status);
        $this->assertSame(SignatureDocument::STATUS_DRAFT, $resultado['document']->fresh()->status);
        $this->assertStringContainsString('rascunho', $resultado['summary']);
        $this->assertTrue(collect($resultado['warnings'])->contains(fn($w) => str_contains($w, 'não foi enviado')));
        Mail::assertNotSent(\App\Mail\SignatureRemoteLinkMail::class);
    }

    public function test_nao_envia_com_problema_que_trava(): void
    {
        $contrato = $this->contrato(null, ['title' => '']);

        try {
            $this->service()->submit($contrato, null, 7, 'Compradora');
            $this->fail('Enviou contrato sem título.');
        } catch (ContractException $e) {
            $this->assertNotEmpty($e->problems);
        }

        $this->assertSame(SignatureContract::STATUS_DRAFT, $contrato->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_numero_e_uma_sequencia_so_para_todos_os_setores(): void
    {
        $a = $this->contrato($this->compras);
        $b = $this->contrato($this->rh);

        foreach ([$a, $b] as $c) {
            $this->service()->submit($c, null, 7, 'X');
            $this->service()->approve($c->fresh(), null, 9, 'Gerente');
        }

        $this->assertSame('CT-e - 1/' . now()->format('y'), $a->fresh()->number);
        $this->assertSame('CT-e - 2/' . now()->format('y'), $b->fresh()->number);
    }

    public function test_ajuste_da_gerencia_vira_versao_propria(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');

        $input = $this->conteudoCompleto();
        $input['clauses'][0]['title'] = 'Do objeto';
        $this->service()->save($contrato->fresh(), $input, 9, 'Gerente');
        $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        $versoes = $contrato->fresh()->versions()->get();
        $this->assertSame([2, 1], $versoes->pluck('version')->all());
        $this->assertTrue($versoes[0]->by_reviewer);
        $this->assertSame(SignatureContractVersion::DECISION_APPROVED, $versoes[0]->decision);
        $this->assertSame(SignatureContractVersion::DECISION_SUPERSEDED, $versoes[1]->decision);
    }

    public function test_aditivo_herda_as_partes_e_ganha_numero_do_original(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        // Aditivo só de contrato já assinado (05/11/2026).
        $contrato->fresh()->document->forceFill(['status' => SignatureDocument::STATUS_FINALIZED])->save();

        $aditivo = $this->service()->createAddendum($contrato->fresh(), 7, 'Compradora');

        $this->assertSame('A.C.S TRADING LTDA', $aditivo->counterpartyName());
        $this->assertCount(1, $aditivo->content['clauses']);
        $this->assertSame($contrato->sector_id, $aditivo->sector_id);

        $conteudo = $aditivo->content;
        $conteudo['clauses'][0]['items'][0]['html'] = '<p>Prorroga o prazo por 30 dias.</p>';
        $this->service()->save($aditivo, $conteudo, 7, 'Compradora');
        $this->service()->submit($aditivo->fresh(), null, 7, 'Compradora');
        $this->service()->approve($aditivo->fresh(), null, 9, 'Gerente');

        $this->assertSame($contrato->fresh()->number . ' A1', $aditivo->fresh()->number);
    }

    public function test_reabrir_depois_da_aprovacao_pede_cancelar_o_documento_congelado(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $documento = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente')['document'];

        // Aprovado já sai congelado (11/12/2026): reabrir pede cancelar o documento antes.
        try {
            $this->service()->reopen($contrato->fresh(), 7, 'Compradora');
            $this->fail('Reabriu com o documento congelado.');
        } catch (ContractException $e) {
            $this->assertStringContainsString('congelado', $e->getMessage());
        }

        app(\App\Services\Signature\SignatureDocumentService::class)->cancel($documento->fresh(), 'Ajustar o texto', 7);
        $this->service()->reopen($contrato->fresh(), 7, 'Compradora');

        $this->assertSame(SignatureContract::STATUS_DRAFT, $contrato->fresh()->status);
        $this->assertSame(SignatureDocument::STATUS_CANCELED, $documento->fresh()->status);
        // O número fica: é o mesmo contrato.
        $this->assertNotNull($contrato->fresh()->number);
    }

    /** Um PDF de verdade, com N páginas, para os anexos (16/12/2026). */
    private function pdfDeTeste(int $paginas = 2): string
    {
        $pdf = new \FPDF();
        $pdf->SetFont('Helvetica', '', 12);

        for ($n = 1; $n <= $paginas; $n++) {
            $pdf->AddPage();
            $pdf->Text(20, 20, 'Proposta - pagina ' . $n);
        }

        return $pdf->Output('S');
    }

    private function pngDeTeste(): string
    {
        $img = imagecreatetruecolor(300, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function paginas(string $pdf): int
    {
        return (new \setasign\Fpdi\Fpdi())->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
    }

    public function test_anexo_segue_para_o_documento_de_assinatura(): void
    {
        $contrato = $this->contrato();
        $this->service()->addAttachment($contrato, UploadedFile::fake()->createWithContent('proposta.pdf', $this->pdfDeTeste(2)), 'Anexo I — Proposta', 7, 'Compradora');

        $this->service()->submit($contrato, null, 7, 'Compradora');
        $documento = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente')['document'];

        $this->assertSame(['Anexo I — Proposta'], $documento->attachments()->pluck('label')->all());
    }

    public function test_anexo_entra_nas_paginas_do_documento_com_ou_sem_visto(): void
    {
        $contrato = $this->contrato();
        $this->service()->addAttachment($contrato, UploadedFile::fake()->createWithContent('proposta.pdf', $this->pdfDeTeste(2)), 'Anexo I — Proposta', 7, 'Compradora');
        $this->service()->addAttachment($contrato, UploadedFile::fake()->createWithContent('planta.png', $this->pngDeTeste()), 'Anexo II — Planta', 7, 'Compradora', false);

        $this->service()->submit($contrato, null, 7, 'Compradora');
        $documento = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente')['document']->fresh();

        $anexos = $documento->attachments()->get();
        $this->assertSame([true, true], $anexos->pluck('appendix')->all());
        $this->assertSame([true, false], $anexos->pluck('appendix_initials')->all());

        // O PDF congelado: o texto, as 2 páginas da proposta e a folha da planta.
        $renderer = app(\App\Services\Signature\SignatureDocumentRenderer::class);
        $original = Storage::disk(config('signature.disk'))->get($documento->original_path);
        // Sem os anexos: só o texto.
        \App\Models\SignatureAttachment::where('signature_document_id', $documento->id)->update(['appendix' => false]);
        $soTexto = $this->paginas($renderer->pdf($documento->fresh()));
        \App\Models\SignatureAttachment::where('signature_document_id', $documento->id)->update(['appendix' => true]);
        $this->assertSame($soTexto + 3, $this->paginas($original));

        // O final: o manifesto vem depois dos anexos.
        $final = $renderer->pdf($documento->fresh(), \App\Services\Signature\SignatureDocumentRenderer::MODE_FINAL);
        $this->assertGreaterThan($soTexto + 3, $this->paginas($final));

        // Na via à parte do servidor de arquivos o anexo não se repete: já está no PDF.
        config(['signature.archive.enabled' => true]);
        Storage::fake('signature_archive');
        $documento->forceFill([
            'status' => SignatureDocument::STATUS_FINALIZED,
            'final_path' => $documento->original_path,
            'final_sha256' => $documento->original_sha256,
            'finalized_at' => now(),
        ])->save();
        app(\App\Services\Signature\SignatureArchiver::class)->archive($documento->fresh());
        $this->assertCount(1, Storage::disk('signature_archive')->allFiles());
    }

    public function test_anexo_que_o_sistema_nao_le_e_recusado_no_envio(): void
    {
        $contrato = $this->contrato();

        $this->expectException(\App\Exceptions\ContractException::class);

        $this->service()->addAttachment($contrato, UploadedFile::fake()->createWithContent('proposta.pdf', "%PDF-1.4\n%%EOF\n"), 'Proposta', 7, 'Compradora');
    }

    public function test_visto_do_anexo_liga_e_desliga_e_a_validacao_mostra_os_anexos(): void
    {
        $contrato = $this->contrato();
        $anexo = $this->service()->addAttachment($contrato, UploadedFile::fake()->createWithContent('proposta.pdf', $this->pdfDeTeste(1)), 'Anexo I — Proposta', 7, 'Compradora');
        $this->assertTrue($anexo->with_initials, 'nasce com visto');
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $gerente = $this->usuario([999], true);

        $this->actingAs($gerente)
            ->patch(route('contracts.attachments.update', [$contrato, $anexo]), [])
            ->assertSessionHas('success');
        $this->assertFalse($anexo->fresh()->with_initials);

        // Na validação, o anexo vem depois do texto, como parte do documento.
        $this->actingAs($gerente)->get(route('contracts.show', $contrato))->assertOk()
            ->assertSee('id="ct-annex-1"', false)
            ->assertSee('data-ct-pdf="' . route('contracts.attachments.show', [$contrato, $anexo]) . '"', false)
            ->assertSee('Sem visto de página');

        // E no tablet.
        $detalhe = app(\App\Services\Signature\Contracts\ContractKioskService::class)->detail($contrato->id);
        $this->assertFalse($detalhe['attachments'][0]['initials']);

        // Aprovado, não muda mais.
        $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');
        $this->actingAs($gerente)
            ->patch(route('contracts.attachments.update', [$contrato, $anexo]), ['with_initials' => 1])
            ->assertSessionHas('warning');
        $this->assertFalse($anexo->fresh()->with_initials);
    }

    public function test_cabecalho_do_contrato_e_editavel(): void
    {
        $padrao = $this->renderer()->html($this->conteudoCompleto(), null);
        $this->assertStringContainsString('CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS DA CSN E A.C.S TRADING LTDA.', $padrao);

        $conteudo = \App\Services\Signature\Contracts\ContractContent::normalize(array_merge($this->conteudoCompleto(), [
            'qualification' => ['heading' => 'Contrato de locação de equipamentos entre o Clube e {contratada} {sede}'],
        ]));
        $html = $this->renderer()->html($conteudo, null);

        $this->assertStringContainsString('Contrato de locação de equipamentos entre o Clube e A.C.S TRADING LTDA {sede}', $html);
        $this->assertStringNotContainsString('QUE ENTRE SI FAZEM', $html);
        $this->assertContains('Cabeçalho do contrato: {sede} não é um campo conhecido e sai como está escrito.', collect($this->renderer()->problems($conteudo))->pluck('message')->all());

        // Escrito igual ao padrão, volta a acompanhar o padrão.
        $igual = \App\Services\Signature\Contracts\ContractContent::normalize(['qualification' => ['heading' => \App\Services\Signature\Contracts\ContractQualification::HEADING]]);
        $this->assertSame('', $igual['qualification']['heading']);
    }

    // ---------------------------------------------------------- clube contratado (18/12/2026)

    public function test_clube_contratado_troca_termos_cabecalho_ordem_e_marcadores(): void
    {
        $CC = \App\Services\Signature\Contracts\ContractContent::class;

        // O padrão continua o de sempre: o clube contrata.
        $padrao = $CC::normalize($this->conteudoCompleto());
        $this->assertSame('contratante', $padrao['club_role']);
        $this->assertFalse($CC::clubIsContracted($padrao));

        // Trocar o papel troca os termos que estão no padrão; o considerando com [[contratada]]
        // passa a falar do clube.
        $conteudo = $CC::withClubRole($this->conteudoCompleto(), 'contratada');
        $this->assertSame('contratada', $conteudo['club_role']);
        $this->assertSame('CONTRATADO', $conteudo['contractor_term']);
        $this->assertSame('CONTRATANTE', $conteudo['parties'][0]['term']);

        $html = $this->renderer()->html($conteudo, null);

        $this->assertStringContainsString('CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: A.C.S TRADING LTDA E CLUBE DOS FUNCIONÁRIOS DA CSN.', $html);
        // Quem contrata vem primeiro na qualificação.
        $this->assertLessThan(strpos($html, '<strong>CONTRATADO:</strong>'), strpos($html, '<strong>CONTRATANTE:</strong>'));
        $this->assertStringContainsString('A <strong>CONTRATADO</strong> é pessoa jurídica', $html);

        // Os erros falam da contratante (a outra parte).
        $semParte = $CC::withClubRole($this->conteudoCompleto(['parties' => [], 'signers' => []]), 'contratada');
        $mensagens = collect($this->renderer()->problems($semParte))->pluck('message')->all();
        $this->assertContains('Informe a contratante (a outra parte do contrato).', $mensagens);
        $this->assertContains('Informe quem assina pela contratante.', $mensagens);

        // Termo próprio não é trocado; voltar ao contratante devolve os padrões.
        $locacao = $CC::withClubRole($this->conteudoCompleto(['contractor_term' => 'LOCADOR']), 'contratada');
        $this->assertSame('LOCADOR', $locacao['contractor_term']);
        $volta = $CC::withClubRole($conteudo, 'contratante');
        $this->assertSame('CONTRATANTE', $volta['contractor_term']);
        $this->assertSame('CONTRATADA', $volta['parties'][0]['term']);

        // Rótulos de quem assina.
        $this->assertSame('Pela contratante', $CC::signerParties($conteudo)['contratada']);
        $this->assertSame('Pelo clube (Contratado)', $CC::signerParties($conteudo)['contratante']);
    }

    public function test_criar_com_o_clube_contratado_e_salvar_sem_o_campo_mantem_o_papel(): void
    {
        $compradora = $this->usuario([$this->compras->id]);

        $this->actingAs($compradora)->get(route('contracts.create'))->assertOk()->assertSee('name="club_role"', false);

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->compras->id, 'club_role' => 'qualquer', 'party' => $this->contratadoDoPasso()])
            ->assertSessionHasErrors('club_role');

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->compras->id, 'club_role' => 'contratada', 'party' => $this->contratadoDoPasso()])
            ->assertSessionHasNoErrors();

        $contrato = SignatureContract::latest('id')->first();
        $this->assertTrue($contrato->clubIsContracted());
        $this->assertSame('CONTRATADO', $contrato->content['contractor_term']);
        $this->assertSame('CONTRATANTE', $contrato->content['parties'][0]['term']);

        // Quem grava sem mandar o campo (tablet da Gerência, formulário antigo) não volta o clube a contratante.
        $semCampo = $contrato->content;
        unset($semCampo['club_role']);
        $this->service()->save($contrato, $semCampo, $compradora->id, $compradora->name);
        $this->assertTrue($contrato->fresh()->clubIsContracted());

        // Trocado na gravação, os termos padrão acompanham.
        $this->service()->save($contrato->fresh(), ['club_role' => 'contratante'] + $contrato->fresh()->content, $compradora->id, $compradora->name);
        $this->assertSame('CONTRATANTE', $contrato->fresh()->content['contractor_term']);
        $this->assertSame('CONTRATADA', $contrato->fresh()->content['parties'][0]['term']);

        // O editor recebe os rótulos dos dois papéis.
        $this->actingAs($compradora)->get(route('contracts.edit', $contrato))
            ->assertOk()
            ->assertSee('signerPartiesContracted', false);
    }

    public function test_guarda_a_contratada_para_o_proximo_contrato(): void
    {
        $contrato = $this->contrato();
        $this->service()->save($contrato, $this->conteudoCompleto(), 7, 'Compradora');

        $parte = SignatureContractParty::where('document', '04758575000129')->first();

        $this->assertSame('A.C.S TRADING LTDA', $parte?->name);
        $this->assertSame('Maria Márcia Prazeres do Prado', $parte->data['rep_name']);
    }

    public function test_exporta_word(): void
    {
        $bytes = app(ContractDocxExporter::class)->export($this->contrato());

        $arquivo = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($arquivo, $bytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($arquivo) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($arquivo);

        $this->assertStringContainsString('CLÁUSULA PRIMEIRA – OBJETO', $xml);
        $this->assertStringContainsString('oito mil e novecentos reais', $xml);
        $this->assertStringContainsString('1.1.1 - ', $xml);

        // Assinaturas em duas colunas, numa tabela sem borda cuja linha não se parte
        // entre folhas, e a linha "____" presa ao nome (05/11/2026).
        $this->assertMatchesRegularExpression('#<w:pPr><w:keepNext/><w:keepLines/>[^<]*<w:spacing[^>]*/><w:jc w:val="left"/></w:pPr><w:r><w:t[^>]*>_{10,}#', $xml);
        $this->assertStringContainsString('<w:top w:val="nil"', $xml);
        $this->assertMatchesRegularExpression('#<w:tr><w:trPr><w:cantSplit/></w:trPr><w:tc>.*?_{10,}.*?</w:tc><w:tc>.*?_{10,}#s', $xml);
        $this->assertNotFalse(@simplexml_load_string($xml));
    }

    /** @return array<string, string> as partes do .docx, por nome */
    private function partesDoWord(string $bytes): array
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($arquivo, $bytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($arquivo) === true);
        $partes = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string) $zip->getNameIndex($i);
            $partes[$nome] = (string) $zip->getFromIndex($i);
        }

        $zip->close();
        @unlink($arquivo);

        return $partes;
    }

    public function test_word_sai_no_papel_timbrado(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk(config('signature.disk'))->put('signature/layouts/cab.png', $png);
        Storage::disk(config('signature.disk'))->put('signature/layouts/rod.png', $png);
        \App\Models\SignatureLayout::create([
            'header_path' => 'signature/layouts/cab.png',
            'footer_path' => 'signature/layouts/rod.png',
            'header_height_mm' => 22,
            'footer_height_mm' => 16,
            'footer_text' => 'Rua 90, 1000 — Volta Redonda/RJ',
            'align' => 'center',
        ]);

        $partes = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contrato()));

        // Cabeçalho e rodapé ligados à seção, com as imagens dentro do pacote.
        $this->assertStringContainsString('<w:headerReference w:type="default" r:id="rIdheader"/>', $partes['word/document.xml']);
        $this->assertStringContainsString('<w:footerReference w:type="default" r:id="rIdfooter"/>', $partes['word/document.xml']);
        $this->assertStringContainsString('r:embed="rIdImgHeader"', $partes['word/header1.xml']);
        $this->assertStringContainsString('<w:jc w:val="center"/>', $partes['word/header1.xml']);
        $this->assertStringContainsString('Rua 90, 1000', $partes['word/footer1.xml']);
        $this->assertStringContainsString('r:embed="rIdImgFooter"', $partes['word/footer1.xml']);
        $this->assertSame($png, $partes['word/media/header-rIdImgHeader.png']);
        $this->assertStringContainsString('media/footer-rIdImgFooter.png', $partes['word/_rels/footer1.xml.rels']);
        $this->assertStringContainsString('Extension="png"', $partes['[Content_Types].xml']);

        // Todo XML do pacote abre.
        foreach ($partes as $nome => $conteudo) {
            if (str_ends_with($nome, '.xml') || str_ends_with($nome, '.rels')) {
                $this->assertNotFalse(@simplexml_load_string($conteudo), "XML inválido: {$nome}");
            }
        }
    }

    public function test_word_sem_papel_timbrado_leva_o_cabecalho_de_texto(): void
    {
        $partes = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contrato()));

        $this->assertStringContainsString('Clube dos Funcionários da CSN', $partes['word/header1.xml']);
        $this->assertArrayNotHasKey('word/footer1.xml', $partes);
        $this->assertNotFalse(@simplexml_load_string($partes['word/header1.xml']));
    }

    public function test_modelo_do_setor_nao_leva_partes_nem_valores(): void
    {
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');

        $this->assertSame('', $modelo->content['parties'][0]['name']);
        $this->assertSame('', $modelo->content['variables'][0]['value']);
        $this->assertSame([], $modelo->content['signers']);

        $novo = $this->service()->create($this->compras->id, 'Compras', null, $modelo, 7, 'Compradora');

        $this->assertCount(3, $novo->content['clauses']);
        // Uid novo: o contrato do modelo não divide cláusula com o original.
        $this->assertNotSame('clobjeto01', $novo->content['clauses'][0]['uid']);
        // E a remissão interna foi junto para a cópia.
        $this->assertStringContainsString('[[ref:' . $novo->content['clauses'][1]['items'][0]['uid'] . ']]', $novo->content['clauses'][2]['items'][0]['html']);
    }

    // ---------------------------------------------------------------- acesso e telas

    public function test_cada_setor_so_ve_os_proprios_contratos(): void
    {
        $doRh = $this->contrato($this->rh);
        $deCompras = $this->contrato($this->compras);

        $compradora = $this->usuario([$this->compras->id]);

        $this->actingAs($compradora)->get(route('contracts.show', $doRh))->assertForbidden();
        $this->actingAs($compradora)->get(route('contracts.show', $deCompras))->assertOk()->assertSee('A.C.S TRADING LTDA');

        $this->actingAs($compradora)->get(route('contracts.index'))
            ->assertOk()
            ->assertSee(route('contracts.show', $deCompras))
            ->assertDontSee(route('contracts.show', $doRh));
    }

    public function test_so_a_gerencia_valida_e_ve_todos(): void
    {
        $contrato = $this->contrato($this->rh);
        $this->service()->submit($contrato, null, 7, 'X');

        $outroSetor = $this->usuario([$this->rh->id]);
        $this->actingAs($outroSetor)
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'])
            ->assertForbidden();

        $gerente = $this->usuario([999], true);
        $this->vistoDeTeste($gerente->id);
        $this->actingAs($gerente)->get(route('contracts.show', $contrato))->assertOk()->assertSee('Validação da Gerência');
        $this->actingAs($gerente)
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'])
            ->assertRedirect(route('contracts.show', $contrato));

        $this->assertSame(SignatureContract::STATUS_APPROVED, $contrato->fresh()->status);
    }

    public function test_tela_do_contrato_mostra_a_folha_com_sumario_e_as_marcas_na_clausula(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $this->service()->returnToAuthor($contrato->fresh(), 'Rever o todo', ['clvalor001' => 'O valor está errado.'], 9, 'Gerente');

        // Muda um item da Multa e reenvia: a Gerência vê "mudou" na cláusula e no sumário.
        $conteudo = $this->conteudoCompleto();
        $conteudo['clauses'][2]['items'][0]['html'] = '<p>Multa de [[multa]] sobre o valor do item [[ref:itvalor011]].</p>';
        $this->service()->save($contrato->fresh(), $conteudo, 7, 'Compradora');
        $this->service()->submit($contrato->fresh(), null, 7, 'Compradora');

        $gerente = $this->usuario([999], true);
        $resposta = $this->actingAs($gerente)->get(route('contracts.show', $contrato))->assertOk();
        $html = $resposta->getContent();

        // A folha e a barra de leitura.
        $resposta->assertSee('data-reader-sheet', false)->assertSee('Sumário')->assertSee('Tela cheia');
        $resposta->assertSee('href="#ct-front"', false)->assertSee('href="#ct-cons"', false)->assertSee('href="#ct-end"', false);
        $this->assertStringContainsString('<a id="ct-front" class="ct-anchor"></a>', $html);
        $this->assertStringContainsString('<a id="ct-end" class="ct-anchor"></a>', $html);
        // A observação da cláusula aparece dentro dela; a geral, no alto da folha.
        $this->assertMatchesRegularExpression('~id="ct-clvalor001".*?O valor está errado\..*?</section>~s', $html);
        $this->assertStringContainsString('Observação geral', $html);
        // "mudou" na Multa, e o item mudado marcado.
        $this->assertMatchesRegularExpression('~id="ct-clmulta001".*?mudou desde a v1~s', $html);
        $this->assertStringContainsString('class="ct-item is-changed" data-item="itmulta011"', $html);
        // Quem valida escreve a observação na cláusula; o campo vai com o formulário do painel.
        $this->assertStringContainsString('id="ctDecide"', $html);
        $this->assertStringContainsString('form="ctDecide" name="comments[clobjeto01]"', $html);

        // O documento de assinatura não leva âncora nenhuma.
        $documento = $this->renderer()->html($this->conteudoCompleto(), 'CT-e - 1/26', ContractRenderer::MODE_DOCUMENT);
        $this->assertStringNotContainsString('ct-anchor', $documento);

        // A observação por cláusula escrita na folha chega na devolução.
        $this->actingAs($gerente)->post(route('contracts.decide', $contrato), [
            'decision' => 'return',
            'comments' => ['clobjeto01' => 'Detalhar o objeto.'],
        ])->assertRedirect();
        $this->assertSame('Detalhar o objeto.', $contrato->comments()->where('clause_uid', 'clobjeto01')->value('body'));
    }

    public function test_cria_pela_tela_no_proprio_setor(): void
    {
        $compradora = $this->usuario([$this->compras->id]);

        $this->actingAs($compradora)->get(route('contracts.create'))->assertOk();

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->rh->id])
            ->assertSessionHasErrors('sector_id');

        $resposta = $this->actingAs($compradora)->post(route('contracts.store'), [
            'sector_id' => $this->compras->id,
            'title' => 'Contrato de locação de imóvel',
            'party' => $this->contratadoDoPasso(),
        ]);

        $contrato = SignatureContract::latest('id')->first();
        // Abre no passo "Variáveis": o contratado já foi dito.
        $resposta->assertRedirect(route('contracts.edit', ['signatureContract' => $contrato, 'passo' => 1]));
        $this->assertSame('Contrato de locação de imóvel', $contrato->title);
        $this->assertSame('Compras', $contrato->sector_name);
    }

    /** Passo "Contratado" da criação (04/11/2026). */
    private function contratadoDoPasso(array $troca = []): array
    {
        return array_merge([
            'kind' => 'pj',
            'name' => 'ELLO SERVIÇOS ESPECIALIZADOS LTDA',
            'document' => '04.758.575/0001-29',
            'address' => 'Av. Dezessete de Julho, nº 29, Aterrado, Volta Redonda/RJ',
            'rep_name' => 'Alexandre Henrique de Azevedo',
            'rep_cpf' => '529.982.247-25',
            'email' => 'ello@example.com',
            'phone' => '(24) 99834-0467',
        ], $troca);
    }

    public function test_criar_pede_o_contratado_e_ja_o_poe_como_parte_e_signatario(): void
    {
        $compradora = $this->usuario([$this->compras->id]);

        $this->actingAs($compradora)->get(route('contracts.create'))
            ->assertOk()
            ->assertSee('data-step="Outra parte"', false);

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->compras->id])
            ->assertSessionHasErrors(['party.kind', 'party.name', 'party.document', 'party.address']);

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->compras->id, 'party' => $this->contratadoDoPasso(['document' => '11.111.111/1111-11', 'rep_cpf' => ''])])
            ->assertSessionHasErrors(['party.document', 'party.rep_cpf']);

        $this->actingAs($compradora)
            ->post(route('contracts.store'), ['sector_id' => $this->compras->id, 'party' => $this->contratadoDoPasso()])
            ->assertSessionHasNoErrors();

        $conteudo = SignatureContract::latest('id')->first()->content;
        $parte = $conteudo['parties'][0];

        $this->assertSame('ELLO SERVIÇOS ESPECIALIZADOS LTDA', $parte['name']);
        $this->assertSame('04758575000129', $parte['document']);
        $this->assertSame('CONTRATADA', $parte['term']);

        $assina = collect($conteudo['signers'])->firstWhere('party', 'contratada');
        $this->assertSame('Alexandre Henrique de Azevedo', $assina['name']);
        $this->assertSame('52998224725', $assina['cpf']);
        $this->assertSame('ello@example.com', $assina['email']);

        // Guardado no cadastro para o próximo contrato.
        $this->assertSame('ELLO SERVIÇOS ESPECIALIZADOS LTDA', SignatureContractParty::where('document', '04758575000129')->value('name'));

        // O editor em passos (o anterior, em ?classico=1 desde 10/12/2026) abre em
        // "Variáveis" e, ao salvar, volta no passo em que estava — e nele mesmo.
        $contrato = SignatureContract::latest('id')->first();
        $this->actingAs($compradora)->get(route('contracts.edit', ['signatureContract' => $contrato, 'passo' => 1, 'classico' => 1]))
            ->assertOk()
            ->assertSee('data-step-start="1"', false)
            ->assertSee('data-step="Variáveis"', false)
            ->assertSee('data-step="Quem assina"', false);

        $this->actingAs($compradora)
            ->put(route('contracts.update', $contrato), $contrato->content + ['passo' => 2, 'classico' => 1])
            ->assertRedirect(route('contracts.edit', ['signatureContract' => $contrato, 'passo' => 2, 'classico' => 1]));
    }

    public function test_contratado_pessoa_fisica_assina_ele_mesmo_e_o_termo_do_modelo_fica(): void
    {
        $compradora = $this->usuario([$this->compras->id]);

        $modelo = \App\Models\SignatureContractModel::create([
            'sector_id' => $this->compras->id,
            'sector_name' => 'Compras',
            'name' => 'Locação',
            'content' => ContractContent::normalize([
                'title' => 'Contrato de locação',
                'contractor_term' => 'LOCADOR',
                'parties' => [['role' => 'contratada', 'term' => 'LOCATÁRIA', 'kind' => 'pj']],
                'clauses' => [['title' => 'Objeto', 'items' => [['html' => 'Locação.']]]],
            ]),
        ]);

        $this->actingAs($compradora)->post(route('contracts.store'), [
            'sector_id' => $this->compras->id,
            'model_id' => $modelo->id,
            'party' => [
                'kind' => 'pf',
                'gender' => 'f',
                'name' => 'Denise Frizas Pires Grijó',
                'document' => '111.444.777-35',
                'address' => 'Rua 657, nº 118, Siderópolis, Volta Redonda/RJ',
                // Sobra de quando estava marcado "Empresa": ignorado na pessoa física.
                'rep_name' => 'X',
                'rep_cpf' => '123',
            ],
        ])->assertSessionHasNoErrors();

        $conteudo = SignatureContract::latest('id')->first()->content;

        $this->assertSame('LOCATÁRIA', $conteudo['parties'][0]['term']);
        $this->assertSame('pf', $conteudo['parties'][0]['kind']);
        $this->assertSame('', $conteudo['parties'][0]['rep_name']);
        $assina = collect($conteudo['signers'])->firstWhere('party', 'contratada');
        $this->assertSame('Denise Frizas Pires Grijó', $assina['name']);
        $this->assertSame('11144477735', $assina['cpf']);
    }

    public function test_editor_salva_e_mostra_a_previa(): void
    {
        $contrato = $this->contrato();
        $compradora = $this->usuario([$this->compras->id]);

        // O editor em tela cheia (10/12/2026) desenha a página no navegador: o
        // servidor manda o conteúdo, a moldura (qualificação e assinaturas) e as rotas.
        $this->actingAs($compradora)->get(route('contracts.edit', $contrato))
            ->assertOk()
            ->assertSee('id="ce"', false)
            ->assertSee('window.CT_EDITOR', false)
            ->assertSee('itvalor011', false)
            ->assertViewHas('editorConfig', fn(array $c) => $c['urls']['autosave'] === route('contracts.autosave', $contrato)
                && $c['urls']['classic'] === route('contracts.edit', ['signatureContract' => $contrato, 'classico' => 1]));

        // O editor anterior continua em ?classico=1.
        $this->actingAs($compradora)->get(route('contracts.edit', ['signatureContract' => $contrato, 'classico' => 1]))
            ->assertOk()
            ->assertSee('CLÁUSULA PRIMEIRA – OBJETO', false);

        $input = $this->conteudoCompleto();
        $input['clauses'][0]['title'] = 'Do objeto do contrato';

        $this->actingAs($compradora)
            ->put(route('contracts.update', $contrato), $input)
            ->assertRedirect(route('contracts.edit', $contrato));

        $this->assertSame('Do objeto do contrato', $contrato->fresh()->content['clauses'][0]['title']);

        $this->actingAs($compradora)
            ->postJson(route('contracts.preview', $contrato), $input)
            ->assertOk()
            ->assertJsonPath('problems', fn($p) => collect($p)->where('level', 'error')->isEmpty())
            ->assertJsonFragment(['uid' => 'itvalor011', 'number' => '2.1'])
            ->assertJsonStructure(['frame' => ['front', 'back', 'intro_considerations', 'outro_considerations', 'intro_plain', 'values']]);
    }

    public function test_editor_em_tela_cheia_envia_o_conteudo_em_json(): void
    {
        // O editor novo manda o conteúdo inteiro num campo só (content_json) ao
        // enviar à Gerência ou pedir a análise do Claude.
        $contrato = $this->contrato();
        $compradora = $this->usuario([$this->compras->id]);

        $input = $this->conteudoCompleto();
        $input['clauses'][0]['title'] = 'Objeto do contrato pelo editor novo';

        $this->actingAs($compradora)
            ->put(route('contracts.update', $contrato), [
                'revision' => $contrato->content_revision,
                'content_json' => json_encode($input),
            ])
            ->assertRedirect(route('contracts.edit', $contrato));

        $this->assertSame('Objeto do contrato pelo editor novo', $contrato->fresh()->content['clauses'][0]['title']);
    }

    public function test_texto_e_saneado(): void
    {
        $conteudo = ContractContent::normalize([
            'clauses' => [['title' => 'X', 'items' => [['html' => '<p onclick="x()">Oi<script>alert(1)</script></p>']]]],
        ]);

        $this->assertSame('<p>Oi</p>', $conteudo['clauses'][0]['items'][0]['html']);
    }

    // -------------------------------------- módulo Contratos (04/11/2026)

    /** Contrato aprovado, com o documento de assinatura em rascunho. */
    private function contratoAprovado(?Sector $setor = null): SignatureContract
    {
        $contrato = $this->contrato($setor);
        $this->service()->submit($contrato->fresh(), null, 7, 'Compradora');
        $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        return $contrato->fresh();
    }

    /** Contrato aguarda assinatura sem prazo (30/12/2026); os 7 dias são só de Assinaturas. */
    public function test_documento_de_contrato_nao_expira(): void
    {
        $documento = $this->contratoAprovado()->document;

        // Falta gente de fora da diretoria: em Assinaturas haveria prazo.
        $this->assertFalse($documento->waitsOnlyForDirectors());
        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $documento->status);
        $this->assertNull($documento->expires_at);
        $this->assertNull(app(\App\Services\Signature\SignatureDeadlineService::class)->forGovbr($documento));

        $this->travel(60)->days();
        $this->artisan('signature:expire')->assertSuccessful();
        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $documento->fresh()->status);
    }

    /** Congelado na regra antiga: vencido ou não, perde o prazo e continua aguardando. */
    public function test_contrato_com_prazo_antigo_perde_o_prazo_em_vez_de_expirar(): void
    {
        $documento = $this->contratoAprovado()->document;

        foreach ([now()->addDays(3), now()->subMinute()] as $i => $prazo) {
            $documento->forceFill(['expires_at' => $prazo])->save();
            $this->artisan('signature:expire')->assertSuccessful();

            $documento->refresh();
            $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $documento->status);
            $this->assertNull($documento->expires_at);
            $this->assertSame($i + 1, \App\Models\SignatureAuditEvent::where('event', \App\Models\SignatureAuditEvent::EVENT_DEADLINE_REMOVED)->count());
        }
    }

    public function test_aba_assinaturas_de_contratos_lista_e_abre_o_documento_do_setor(): void
    {
        $contrato = $this->contratoAprovado();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        // Só a permissão da aba: sem `assinatura.documentos`.
        $assina = $this->usuario([$this->compras->id], false, ['contratos.assinatura']);

        $this->actingAs($assina)->get(route('contract-signatures.index'))
            ->assertOk()
            ->assertSee('Assinaturas dos contratos')
            ->assertSee($documento->title)
            ->assertDontSee('Novo documento')
            ->assertSee(route('contract-signatures.show', $documento), false);

        // O mesmo processo de Assinaturas, com os links na aba de Contratos
        // (o documento já chega congelado desde 11/12/2026).
        $this->actingAs($assina)->get(route('contract-signatures.show', $documento))
            ->assertOk()
            ->assertSee(route('contract-signatures.cancel', $documento), false)
            ->assertDontSee(route('signature-documents.cancel', $documento), false);

        $this->assertTrue($assina->can('release', $documento));
        // Congelado na aprovação: o texto não se edita mais.
        $this->assertFalse($assina->can('update', $documento->fresh()));
        // Assinaturas segue fechado para ela.
        $this->actingAs($assina)->get(route('signature-documents.index'))->assertForbidden();
    }

    public function test_aba_assinaturas_nao_abre_contrato_de_outro_setor(): void
    {
        $contrato = $this->contratoAprovado();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        $doRh = $this->usuario([$this->rh->id], false, ['contratos.assinatura']);

        $this->actingAs($doRh)->get(route('contract-signatures.index'))->assertOk()->assertDontSee($documento->title);
        $this->actingAs($doRh)->get(route('contract-signatures.show', $documento))->assertForbidden();
        $this->assertFalse($doRh->can('release', $documento));
    }

    public function test_aba_assinaturas_so_abre_documento_de_contrato(): void
    {
        // Um documento de Assinaturas, que nunca veio de contrato.
        $documento = $this->criaDocumentoDeAssinatura(['title' => 'Termo da piscina']);

        $atendente = $this->usuario([$this->compras->id], false, ['assinatura.documentos', 'contratos.assinatura']);

        $this->actingAs($atendente)->get(route('contract-signatures.show', $documento))->assertNotFound();
        $this->actingAs($atendente)->get(route('signature-documents.show', $documento))->assertOk();
    }

    // ------------------------- cada documento num módulo só (14/12/2026)

    public function test_documento_de_contrato_so_aparece_no_modulo_contratos(): void
    {
        $contrato = $this->contratoAprovado();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        $this->criaDocumentoDeAssinatura(['title' => 'Termo da piscina']);

        // A origem fica gravada no documento.
        $this->assertSame($contrato->id, $documento->signature_contract_id);

        $atendente = $this->usuario([$this->compras->id], false, ['assinatura.documentos', 'contratos.assinatura']);

        // Assinaturas: só os documentos dele.
        $this->actingAs($atendente)->get(route('signature-documents.index'))
            ->assertOk()->assertSee('Termo da piscina')->assertDontSee($documento->title);
        // Contratos: só os contratos.
        $this->actingAs($atendente)->get(route('contract-signatures.index'))
            ->assertOk()->assertSee($documento->title)->assertDontSee('Termo da piscina');

        // O endereço de Assinaturas (e-mail, link antigo) leva à aba de Contratos,
        // com o mesmo método (307) e a query.
        $this->actingAs($atendente)->get(route('signature-documents.show', $documento) . '?aba=x')
            ->assertStatus(307)
            ->assertRedirect(route('contract-signatures.show', $documento) . '?aba=x');
        $this->actingAs($atendente)->post(route('signature-documents.cancel', $documento), ['reason' => 'x'])
            ->assertStatus(307)
            ->assertRedirect(route('contract-signatures.cancel', $documento));
    }

    public function test_documento_que_o_contrato_soltou_continua_em_contratos(): void
    {
        $contrato = $this->contratoAprovado();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        // Reaberto ou recusado: o contrato solta o documento (signature_document_id nulo).
        $contrato->forceFill(['signature_document_id' => null])->save();

        $compras = $this->usuario([$this->compras->id], false, ['contratos.assinatura']);
        $doRh = $this->usuario([$this->rh->id], false, ['contratos.assinatura']);
        $atendente = $this->usuario([$this->rh->id], false, ['assinatura.documentos']);

        $this->actingAs($compras)->get(route('contract-signatures.index'))->assertOk()->assertSee($documento->title);
        $this->actingAs($compras)->get(route('contract-signatures.show', $documento))->assertOk();
        // O setor do contrato de origem continua valendo.
        $this->actingAs($doRh)->get(route('contract-signatures.index'))->assertOk()->assertDontSee($documento->title);
        $this->actingAs($doRh)->get(route('contract-signatures.show', $documento))->assertForbidden();
        // E não volta para a lista de Assinaturas.
        $this->actingAs($atendente)->get(route('signature-documents.index'))->assertOk()->assertDontSee($documento->title);
        $this->actingAs($atendente)->get(route('signature-documents.show', $documento))->assertStatus(307);
    }

    public function test_migration_preenche_a_origem_dos_documentos_que_ja_existem(): void
    {
        $atual = $this->criaDocumentoDeAssinatura(['title' => 'Atual']);
        $pelaTrilha = $this->criaDocumentoDeAssinatura(['title' => 'Pela trilha']);
        $peloModelo = $this->criaDocumentoDeAssinatura([
            'title' => 'Pelo modelo',
            'template' => $this->criaModeloDeAssinatura([
                'name' => 'CT-e - 1/26', 'single_use' => true,
                'description' => 'Contrato redigido no módulo Contratos (contrato #77).',
            ]),
        ]);
        $deAssinaturas = $this->criaDocumentoDeAssinatura(['title' => 'Termo comum']);

        $contrato = $this->contrato();
        $contrato->forceFill(['signature_document_id' => $atual->id])->save();
        \App\Models\SignatureContractEvent::create([
            'signature_contract_id' => $contrato->id,
            'event' => 'document_generated',
            'payload' => ['documento' => $pelaTrilha->id],
        ]);

        (require base_path('database/migrations/2026_12_14_100000_add_contract_origin_to_signature_documents.php'))->up();

        $this->assertSame($contrato->id, $atual->fresh()->signature_contract_id);
        $this->assertSame($contrato->id, $pelaTrilha->fresh()->signature_contract_id);
        $this->assertSame(77, $peloModelo->fresh()->signature_contract_id);
        $this->assertNull($deAssinaturas->fresh()->signature_contract_id);
    }

    public function test_tablet_da_diretoria_separa_contratos_dos_documentos(): void
    {
        $contrato = $this->contratoAprovado();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        $doPresidente = $documento->signers()->whereNotNull('director_area_id')->firstOrFail();

        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $documento->status);

        // Um documento de Assinaturas para o mesmo diretor, já na vez dele.
        $termo = $this->criaDocumentoDeAssinatura(['title' => 'Termo para a diretoria'], [
            'name' => 'Alex Ribeiro da Silva',
            'user_id' => $doPresidente->user_id,
            'director_area_id' => $doPresidente->director_area_id,
        ]);
        $termo->forceFill(['status' => SignatureDocument::STATUS_AWAITING_SIGNATURE])->save();
        $doTermo = $termo->signers()->firstOrFail();

        $presidente = $this->usuarioComPermissoes([]);
        $presidente->id = $doPresidente->user_id;

        $kiosk = app(\App\Services\Signature\Directors\DirectorKioskService::class);
        $modulos = collect($kiosk->pendingPayload($presidente))->pluck('module', 'signer_id');

        $this->assertSame('contratos', $modulos[$doPresidente->id]);
        $this->assertSame('assinaturas', $modulos[$doTermo->id]);

        // O lote é de uma lista só.
        try {
            $kiosk->openBatch($presidente, [$doPresidente->id, $doTermo->id]);
            $this->fail('O lote misturou contrato e documento.');
        } catch (\App\Services\Signature\Directors\DirectorException $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('lotes separados', $e->getMessage());
        }

        // A tela do tablet tem as duas listas.
        $this->get(route('quiosque.index'))->assertOk()->assertSee('dModContratos', false)->assertSee('dModDocumentos', false);
    }

    public function test_endereco_antigo_de_contratos_redireciona(): void
    {
        $contrato = $this->contrato();
        $user = $this->usuario([$this->compras->id]);

        $this->actingAs($user)->get('/assinatura/contratos/' . $contrato->id . '?aba=x')
            ->assertStatus(301)
            ->assertRedirect('/contratos/' . $contrato->id . '?aba=x');
        $this->actingAs($user)->get('/assinatura/contratos')->assertRedirect('/contratos');
        $this->assertSame(url('/contratos/' . $contrato->id), route('contracts.show', $contrato));
    }

    /** O visto do gerente de teste (id 1) já enviado em "Meu visto"; nada vai no formulário. */
    private function vistoWeb(): array
    {
        return $this->vistoDeTeste(1);
    }

    public function test_aprovar_exige_o_visto_enviado_em_png(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $gerente = $this->usuario([999], true);

        // Sem visto: a tela avisa, leva a "Meu visto" e não aprova.
        $this->actingAs($gerente)->get(route('contracts.show', $contrato))
            ->assertOk()
            ->assertSee('Você ainda não enviou o seu visto')
            ->assertSee(route('contracts.initials.edit'), false)
            ->assertDontSee('data-initials-pad', false);
        $this->actingAs($gerente)
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'])
            ->assertRedirect()
            ->assertSessionHas('warning', fn($m) => str_contains($m, 'Meu visto'));
        $this->assertSame(SignatureContract::STATUS_IN_REVIEW, $contrato->fresh()->status);

        // Envia o PNG em Meu visto: a tela mostra e a aprovação usa.
        $this->actingAs($gerente)->get(route('contracts.initials.edit'))->assertOk()->assertSee('Meu visto');
        $this->actingAs($gerente)
            ->post(route('contracts.initials.update'), ['initials' => UploadedFile::fake()->createWithContent('visto.png', $this->pngDeVisto())])
            ->assertRedirect(route('contracts.initials.edit'))
            ->assertSessionHas('success');
        $this->actingAs($gerente)->get(route('contracts.initials.image'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($gerente)->get(route('contracts.show', $contrato))->assertSee(route('contracts.initials.image'), false);

        $this->actingAs($gerente)
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'])
            ->assertSessionHas('success');
        $this->assertSame(SignatureContract::STATUS_APPROVED, $contrato->fresh()->status);
    }

    public function test_meu_visto_so_aceita_png_e_so_da_gerencia(): void
    {
        $gerente = $this->usuario([999], true);

        $this->actingAs($gerente)
            ->post(route('contracts.initials.update'), ['initials' => UploadedFile::fake()->createWithContent('visto.jpg', 'nao e png')])
            ->assertSessionHasErrors('initials');
        $this->actingAs($gerente)
            ->post(route('contracts.initials.update'), ['initials' => UploadedFile::fake()->createWithContent('visto.png', 'nao e png')])
            ->assertSessionHas('error', 'O visto precisa ser um arquivo PNG.');
        $this->assertFalse(app(\App\Services\Signature\Contracts\ContractApprovalInitials::class)->has($gerente->id));

        // Quem não é da Gerência não envia nem vê.
        $outro = $this->usuario([$this->compras->id]);
        $this->actingAs($outro)->get(route('contracts.initials.edit'))->assertForbidden();
        $this->actingAs($outro)
            ->post(route('contracts.initials.update'), ['initials' => UploadedFile::fake()->createWithContent('visto.png', $this->pngDeVisto())])
            ->assertForbidden();

        // Remover tira o visto.
        $this->vistoDeTeste($gerente->id);
        $this->actingAs($gerente)->delete(route('contracts.initials.destroy'))->assertRedirect(route('contracts.initials.edit'));
        $this->assertFalse(app(\App\Services\Signature\Contracts\ContractApprovalInitials::class)->has($gerente->id));
    }

    public function test_visto_da_gerencia_vai_para_o_documento_em_todas_as_paginas(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');

        $this->actingAs($this->usuario([999], true))
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'] + $this->vistoWeb())
            ->assertSessionHas('success');

        $contrato = $contrato->fresh();
        $versao = SignatureContractVersion::find($contrato->approved_version_id);
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);

        $this->assertNotNull($versao->approval_initials_path);
        Storage::disk(config('signature.disk'))->assertExists($versao->approval_initials_path);
        // Uma CÓPIA na pasta do contrato: trocar o visto depois não muda o aprovado.
        $this->assertStringStartsWith('signature/contracts/' . $contrato->id . '/visto-aprovacao-', $versao->approval_initials_path);
        $this->assertSame($versao->approval_initials_path, $documento->approval_initials_path);
        $this->assertNotSame('', (string) $documento->approval_initials_label, 'o nome de quem aprovou');

        // A faixa do visto existe por causa dele, mesmo sem o visto dos signatários (gov.br).
        $renderer = app(\App\Services\Signature\SignatureDocumentRenderer::class);
        $this->assertTrue($renderer->geometry($documento)->initials);
        $documento->forceFill(['initials_waived_at' => now()])->save();
        $this->assertFalse($documento->fresh()->requiresInitials());
        $this->assertTrue($renderer->geometry($documento->fresh())->initials);

        // O PDF sai (o visto é desenhado em cada página) e o manifesto registra.
        $this->assertStringStartsWith('%PDF', $renderer->pdf($documento->fresh()));
        $manifesto = (new \ReflectionMethod($renderer, 'manifest'))->invoke($renderer, $documento->fresh());
        $this->assertStringContainsString('Visto da validação do contrato', $manifesto);
    }

    public function test_biblioteca_so_consulta_sem_a_permissao_da_biblioteca(): void
    {
        // Desde 04/11/2026, cadastrar/editar/excluir pede `contratos.biblioteca`.
        $redatora = $this->usuario([$this->compras->id]);

        $this->actingAs($redatora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id,
            'title' => 'Foro',
            'items' => [['html' => '<p>Foro.</p>', 'level' => 1]],
        ])->assertForbidden();

        $this->actingAs($redatora)->get(route('contract-library.index'))
            ->assertOk()
            ->assertSee('permissão da biblioteca')
            ->assertDontSee('id="libForm"', false);

        // Quem só cuida da biblioteca também a abre.
        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);
        $this->actingAs($curadora)->get(route('contract-library.index'))->assertOk()->assertSee('id="libForm"', false);
    }

    public function test_biblioteca_guarda_e_lista_por_setor(): void
    {
        $compradora = $this->usuario([$this->compras->id], false, ['assinatura.contratos', 'contratos.biblioteca']);

        $this->actingAs($compradora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id,
            'title' => 'Foro',
            'category' => 'Foro',
            'items' => [['html' => '<p>Fica eleito o Foro de Volta Redonda.</p>', 'level' => 1]],
        ])->assertOk();

        $this->actingAs($compradora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->rh->id,
            'title' => 'De outro setor',
            'items' => [['html' => '<p>x</p>']],
        ])->assertStatus(422);

        $this->actingAs($compradora)->get(route('contract-library.index'))->assertOk()->assertSee('Fica eleito o Foro');

        $contrato = $this->contrato();
        $this->actingAs($compradora)->getJson(route('contracts.library', $contrato))
            ->assertOk()
            ->assertJsonPath('0.title', 'Foro');
    }

    // ---------------------------------------------------------------- edição do modelo (06/11/2026)

    public function test_editar_modelo_pede_a_permissao_da_biblioteca_e_o_setor(): void
    {
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');

        // Quem só redige vê a biblioteca, mas não edita o modelo.
        $redatora = $this->usuario([$this->compras->id]);
        $this->actingAs($redatora)->get(route('contract-library.models.edit', $modelo))->assertForbidden();
        $this->actingAs($redatora)->get(route('contract-library.index'))
            ->assertDontSee(route('contract-library.models.edit', $modelo));

        // Curadora de outro setor também não.
        $doRh = $this->usuario([$this->rh->id], false, ['contratos.biblioteca']);
        $this->actingAs($doRh)->get(route('contract-library.models.edit', $modelo))->assertForbidden();
        $this->actingAs($doRh)->put(route('contract-library.models.update', $modelo), ['name' => 'Tomado'])->assertForbidden();

        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);
        $this->actingAs($curadora)->get(route('contract-library.index'))
            ->assertSee(route('contract-library.models.edit', $modelo));
        // Desde 11/12/2026 o modelo abre no editor em tela cheia, no modo modelo.
        $this->actingAs($curadora)->get(route('contract-library.models.edit', $modelo))
            ->assertOk()
            ->assertViewIs('signature.contracts.model-editor')
            ->assertSee('Modelo — Prestação de serviços')
            ->assertViewHas('editorConfig', fn(array $c) => $c['mode'] === 'model'
                && $c['urls']['save'] === route('contract-library.models.update', $modelo)
                && $c['contract']['canSubmit'] === false
                && $c['library']['sectorId'] === $this->compras->id);

        // O editor em passos continua em ?classico=1.
        $this->actingAs($curadora)->get(route('contract-library.models.edit', ['signatureContractModel' => $modelo, 'classico' => 1]))
            ->assertOk()
            ->assertSee('id="ctForm"', false)
            // O modelo não tem dados de pessoa nem preenchimento.
            ->assertDontSee('Buscar nos Prestadores')
            ->assertDontSee('>Preenchimento<', false);
    }

    public function test_editar_modelo_grava_por_cima_sem_dados_de_pessoa_e_nao_mexe_no_contrato_feito(): void
    {
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');
        $feito = $this->service()->create($this->compras->id, 'Compras', null, $modelo, 7, 'Compradora');
        $clausulasDoFeito = $feito->content['clauses'];

        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);

        $this->actingAs($curadora)->put(route('contract-library.models.update', $modelo), [
            'name' => 'Prestação de serviços (2026)',
            'title' => 'Contrato de manutenção',
            'establishment' => $modelo->content['establishment'],
            'contractor_term' => 'CONTRATANTE',
            // O que vier de pessoa é descartado: o modelo guarda só papel, termo e tipo.
            'parties' => [['role' => 'contratada', 'term' => 'prestadora', 'kind' => 'pj', 'name' => 'Não deve ficar', 'document' => '11222333000181']],
            'variables' => [['key' => '', 'label' => 'Valor mensal', 'type' => 'money', 'value' => '8.900,00']],
            'clauses' => [['title' => 'Objeto', 'items' => [['level' => 1, 'html' => '<p>Manutenção mensal por [[valor_mensal]].</p>']]]],
            'signers' => [
                ['party' => 'contratada', 'source' => 'person', 'name' => 'Fulano', 'cpf' => '52998224725', 'caption' => 'Sócio-administrador'],
                ['party' => 'testemunha', 'source' => 'person'],
            ],
            'validity' => ['months' => 12, 'until' => '2027-01-31'],
        ])->assertRedirect()->assertSessionHas('success');

        $modelo->refresh();
        $this->assertSame('Prestação de serviços (2026)', $modelo->name);
        $this->assertSame('Contrato de manutenção', $modelo->content['title']);
        $this->assertSame('PRESTADORA', $modelo->content['parties'][0]['term']);
        $this->assertSame('', $modelo->content['parties'][0]['name']);
        $this->assertSame('', $modelo->content['parties'][0]['document']);
        $this->assertSame('', $modelo->content['variables'][0]['value']);
        $this->assertSame('Sócio-administrador', $modelo->content['signers'][0]['caption']);
        $this->assertSame('', $modelo->content['signers'][0]['name']);
        $this->assertSame('', $modelo->content['signers'][0]['cpf']);
        // Do prazo, só os meses: data fixa venceria no modelo.
        $this->assertSame(['months' => 12, 'until' => null], $modelo->content['validity']);
        $this->assertCount(1, $modelo->content['clauses']);

        // O contrato já feito com o modelo não muda.
        $this->assertSame($clausulasDoFeito, $feito->fresh()->content['clauses']);

        // O próximo contrato sai do modelo editado, com quem assina do modelo.
        $novo = $this->service()->create($this->compras->id, 'Compras', null, $modelo, 7, 'Compradora');
        $this->assertSame('Objeto', $novo->content['clauses'][0]['title']);
        $this->assertSame('PRESTADORA', $novo->content['parties'][0]['term']);
        $this->assertCount(2, $novo->content['signers']);
    }

    public function test_editor_de_modelos_nao_apaga_o_texto_da_qualificacao(): void
    {
        // O texto das Partes (11/12/2026) só se edita no editor em tela cheia; o editor de
        // modelos (e o clássico) o leva oculto — salvar por eles não pode voltar ao padrão.
        $contrato = $this->contrato();
        $conteudo = $contrato->content;
        $conteudo['qualification'] = ['intro' => 'Entre as partes abaixo:', 'club' => '{nome}, associação civil;'];
        $conteudo['parties'][0]['text'] = '{nome}, empresa com sede em {endereco};';
        $contrato->update(['content' => \App\Services\Signature\Contracts\ContractContent::normalize($conteudo)]);

        $modelo = $this->service()->saveAsModel($contrato->fresh(), 'Com texto próprio', 7, 'Compradora');
        $this->assertSame('Entre as partes abaixo:', $modelo->content['qualification']['intro']);

        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);
        $this->actingAs($curadora)->get(route('contract-library.models.edit', ['signatureContractModel' => $modelo, 'classico' => 1]))->assertOk()
            ->assertSee('name="qualification[intro]" value="Entre as partes abaixo:"', false)
            ->assertSee('value="{nome}, empresa com sede em {endereco};"', false);

        // O que o formulário manda de volta (os campos ocultos inclusos) mantém o texto.
        $parte = $modelo->content['parties'][0];
        $this->actingAs($curadora)->put(route('contract-library.models.update', $modelo), [
            'name' => 'Com texto próprio',
            'title' => $modelo->content['title'],
            'establishment' => $modelo->content['establishment'],
            'contractor_term' => 'CONTRATANTE',
            'qualification' => ['intro' => 'Entre as partes abaixo:', 'club' => '{nome}, associação civil;'],
            'parties' => [['uid' => $parte['uid'], 'role' => $parte['role'], 'term' => $parte['term'], 'kind' => $parte['kind'], 'text' => $parte['text']]],
            'clauses' => $modelo->content['clauses'],
        ])->assertRedirect()->assertSessionHas('success');

        $modelo->refresh();
        $this->assertSame('{nome}, associação civil;', $modelo->content['qualification']['club']);
        $this->assertSame('{nome}, empresa com sede em {endereco};', $modelo->content['parties'][0]['text']);
    }

    public function test_previa_do_modelo_nao_cobra_o_que_so_o_contrato_preenche(): void
    {
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');
        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);

        $resposta = $this->actingAs($curadora)->postJson(route('contract-library.models.preview', $modelo), [
            'title' => 'Contrato',
            'establishment' => $modelo->content['establishment'],
            'parties' => [['role' => 'contratada', 'term' => 'CONTRATADA', 'kind' => 'pj']],
            'variables' => [['key' => 'valor_mensal', 'label' => 'Valor mensal', 'type' => 'money', 'value' => '']],
            'clauses' => [['title' => 'Objeto', 'items' => [['level' => 1, 'html' => '<p>Por [[valor_mensal]] e [[nao_existe]].</p>']]]],
        ])->assertOk();

        $mensagens = collect($resposta->json('problems'))->pluck('message')->implode(' | ');
        $this->assertStringNotContainsString('sem preenchimento', $mensagens);
        $this->assertStringNotContainsString('não foi preenchida', $mensagens);
        $this->assertStringNotContainsString('Informe quem assina', $mensagens);
        // Variável que não existe continua sendo erro do modelo.
        $this->assertStringContainsString('[[nao_existe]]', $mensagens);
    }

    // ---------------------------------------------------------------- biblioteca e modelos (11/12/2026)

    public function test_salvar_na_biblioteca_pelo_editor_pergunta_antes_de_repetir_o_titulo(): void
    {
        $curadora = $this->usuario([$this->compras->id], false, ['assinatura.contratos', 'contratos.biblioteca']);
        $item = [['html' => '<p>Fica eleito o Foro de Volta Redonda.</p>', 'level' => 1]];

        $this->actingAs($curadora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id, 'title' => 'Foro', 'category' => 'Foro', 'items' => $item,
        ])->assertOk();
        $primeira = \App\Models\SignatureContractClause::firstOrFail();

        // Mesmo título (sem acento e caixa) no mesmo setor: não grava, devolve a que existe.
        $this->actingAs($curadora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id, 'title' => ' FÓRO ', 'items' => [['html' => '<p>Foro de Barra Mansa.</p>']],
        ])->assertStatus(409)->assertJsonPath('duplicate.id', $primeira->id)->assertJsonPath('duplicate.title', 'Foro');
        $this->assertSame(1, \App\Models\SignatureContractClause::count());

        // "Salvar como outra".
        $this->actingAs($curadora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id, 'title' => 'Foro', 'items' => $item, 'as_new' => 1,
        ])->assertOk();
        $this->assertSame(2, \App\Models\SignatureContractClause::count());

        // "Substituir a da biblioteca": PUT na que existe, resposta em JSON.
        $this->actingAs($curadora)->putJson(route('contract-library.update', $primeira), [
            'sector_id' => $this->compras->id, 'title' => 'Foro', 'category' => 'Foro', 'items' => [['html' => '<p>Foro de Barra Mansa.</p>']],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('Barra Mansa', $primeira->fresh()->items[0]['html']);

        // A tela da biblioteca (formulário) não pergunta: grava.
        $this->actingAs($curadora)->post(route('contract-library.store'), [
            'sector_id' => $this->compras->id, 'title' => 'Foro', 'items' => $item,
        ])->assertRedirect();
        $this->assertSame(3, \App\Models\SignatureContractClause::count());

        // Setor que não é do usuário: a mensagem do servidor volta para a janela.
        $this->actingAs($curadora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->rh->id, 'title' => 'Multa', 'items' => $item,
        ])->assertStatus(422)->assertJsonPath('errors.sector_id.0', 'Escolha um dos seus setores.');
    }

    public function test_editor_do_contrato_leva_os_setores_e_as_categorias_da_biblioteca(): void
    {
        $curadora = $this->usuario([$this->compras->id], false, ['assinatura.contratos', 'contratos.biblioteca']);
        $this->actingAs($curadora)->postJson(route('contract-library.store'), [
            'sector_id' => $this->compras->id, 'title' => 'Foro', 'category' => 'Foro', 'items' => [['html' => '<p>Foro.</p>']],
        ])->assertOk();

        $this->actingAs($curadora)->get(route('contracts.edit', $this->contrato()))
            ->assertOk()
            ->assertViewHas('editorConfig', fn(array $c) => $c['mode'] === 'contract'
                && $c['library']['sectors'] === [['id' => $this->compras->id, 'name' => 'Compras']]
                && $c['library']['sectorId'] === $this->compras->id
                && $c['library']['categories'] === ['Foro']
                && isset($c['types'], $c['qualification'], $c['partyRoles']));
    }

    public function test_modelo_no_editor_em_tela_cheia_grava_pelo_botao_salvar(): void
    {
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');
        $curadora = $this->usuario([$this->compras->id], false, ['contratos.biblioteca']);
        $conteudo = $modelo->content;
        $conteudo['clauses'][0]['title'] = 'Objeto do serviço';

        $this->actingAs($curadora)->putJson(route('contract-library.models.update', $modelo), ['name' => 'Serviços 2027'] + $conteudo)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('name', 'Serviços 2027');
        $this->assertSame('Objeto do serviço', $modelo->fresh()->content['clauses'][0]['title']);

        $this->actingAs($curadora)->putJson(route('contract-library.models.update', $modelo), ['name' => ''] + $conteudo)
            ->assertStatus(422)->assertJsonPath('errors.name.0', 'Dê um nome ao modelo.');

        // A prévia do editor traz a moldura (cabeçalho, qualificação, fecho), como a do contrato.
        $this->actingAs($curadora)->postJson(route('contract-library.models.preview', $modelo), $conteudo)
            ->assertOk()
            ->assertJsonStructure(['frame' => ['front', 'back', 'values'], 'problems', 'usage', 'unknown']);
    }

    public function test_salvar_como_modelo_substitui_um_que_ja_existe_e_nao_repete_o_nome(): void
    {
        $compradora = $this->usuario([$this->compras->id], false, ['assinatura.contratos', 'contratos.biblioteca']);
        $modelo = $this->service()->saveAsModel($this->contrato(), 'Prestação de serviços', 7, 'Compradora');
        // Quem assina e a vigência só se definem no modelo: a substituição os mantém.
        $modelo->update(['content' => ['signers' => [['party' => 'testemunha', 'source' => 'person', 'caption' => 'Testemunha']], 'validity' => ['months' => 12, 'until' => null]] + $modelo->content]);

        $outro = $this->contrato();
        $conteudo = $outro->content;
        $conteudo['clauses'][0]['title'] = 'Cláusula nova do contrato';
        $outro->update(['content' => $conteudo]);

        // Nome repetido (sem caixa) não cria outro modelo.
        $this->actingAs($compradora)->from(route('contracts.show', $outro))
            ->post(route('contracts.save-model', $outro), ['name' => 'PRESTAÇÃO DE SERVIÇOS'])
            ->assertRedirect(route('contracts.show', $outro))
            ->assertSessionHas('warning');
        $this->assertSame(1, SignatureContractModel::count());

        // A tela do contrato oferece "Substituir".
        $this->actingAs($compradora)->get(route('contracts.show', $outro))->assertOk()->assertSee('Substituir: Prestação de serviços');

        $this->actingAs($compradora)->post(route('contracts.save-model', $outro), ['replace_id' => $modelo->id, 'name' => ''])
            ->assertRedirect()->assertSessionHas('success');

        $modelo->refresh();
        $this->assertSame(1, SignatureContractModel::count());
        $this->assertSame('Prestação de serviços', $modelo->name);
        $this->assertSame('Cláusula nova do contrato', $modelo->content['clauses'][0]['title']);
        $this->assertSame('Testemunha', $modelo->content['signers'][0]['caption']);
        $this->assertSame(12, $modelo->content['validity']['months']);
        $this->assertSame('', $modelo->content['parties'][0]['name']);

        // Só modelo do setor do contrato.
        $doRh = SignatureContractModel::create(['sector_id' => $this->rh->id, 'sector_name' => 'RH', 'name' => 'Do RH', 'content' => []]);
        $this->actingAs($compradora)->post(route('contracts.save-model', $outro), ['replace_id' => $doRh->id])->assertNotFound();
    }

    public function test_variavel_que_nao_esta_no_texto_nao_trava_nem_avisa(): void
    {
        $conteudo = $this->conteudoCompleto();
        $conteudo['variables'][] = ['key' => 'sobra', 'label' => 'Sobra', 'type' => 'money', 'value' => ''];
        $conteudo['variables'][] = ['key' => 'invalida_solta', 'label' => 'Inválida solta', 'type' => 'date', 'value' => '99/99/9999'];
        $mensagens = collect($this->renderer()->problems(ContractContent::normalize($conteudo)))->pluck('message')->implode(' | ');

        $this->assertStringNotContainsString('Sobra', $mensagens);
        $this->assertStringNotContainsString('Inválida solta', $mensagens);

        // Usada no texto e sem valor, continua travando.
        $conteudo['clauses'][0]['items'][0]['html'] = '<p>Pelo valor de [[sobra]].</p>';
        $problemas = collect($this->renderer()->problems(ContractContent::normalize($conteudo)));
        $this->assertTrue($problemas->contains(fn($p) => $p['level'] === 'error' && str_contains($p['message'], 'Variável "Sobra" sem preenchimento')));
    }

    // ------------------------------------------------ tabelas (11/12/2026)

    /** Um contrato com uma tabela de preços no item do valor (cabeçalho em th). */
    private function contratoComTabela(): SignatureContract
    {
        $contrato = $this->contrato();
        $conteudo = $contrato->content;
        $conteudo['clauses'][1]['items'][0]['html'] = '<p>O valor global é de [[valor_global]], assim:</p>'
            . '<table><tbody><tr><th>Serviço</th><th colspan="2" style="color:red">Valor</th></tr>'
            . '<tr><td>Preventiva</td><td><b>R$ 5.000,00</b></td></tr><tr><td>Corretiva</td><td></td></tr></tbody></table>';
        $this->service()->save($contrato, $conteudo, 7, 'Compradora');

        return $contrato->fresh();
    }

    public function test_tabela_no_item_e_guardada_com_o_cabecalho_e_sem_mesclar(): void
    {
        $html = $this->contratoComTabela()->content['clauses'][1]['items'][0]['html'];

        $this->assertStringContainsString('<th>Serviço</th>', $html);
        $this->assertStringContainsString('<td><b>R$ 5.000,00</b></td>', $html);
        $this->assertStringNotContainsString('colspan', $html, 'mesclar células não existe');
        $this->assertStringNotContainsString('color', $html);

        // A folha (prévia) e o documento mostram a tabela.
        $folha = $this->renderer()->html($this->contratoComTabela()->content, null);
        $this->assertMatchesRegularExpression('#<table>.*<th>Serviço</th>.*</table>#s', $folha);
    }

    public function test_tabela_sai_no_word_como_tabela(): void
    {
        $xml = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contratoComTabela()))['word/document.xml'];

        $this->assertSame(1, substr_count($xml, '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders><w:top w:val="single"'), 'uma tabela com borda');
        // Três linhas de duas colunas; a célula vazia vira parágrafo vazio (o Word exige).
        $tabela = substr($xml, strpos($xml, '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders><w:top w:val="single"'));
        $tabela = substr($tabela, 0, strpos($tabela, '</w:tbl>'));
        $this->assertSame(3, substr_count($tabela, '<w:tr>'));
        $this->assertSame(6, substr_count($tabela, '<w:tc>'));
        $this->assertStringContainsString('<w:p/>', $tabela);
        // Cabeçalho em negrito; o texto não fica emendado num parágrafo só.
        $this->assertMatchesRegularExpression('#<w:b/>.*Serviço#s', $tabela);
        $this->assertStringContainsString('Preventiva', $tabela);
        $this->assertStringNotContainsString('ServiçoValor', $xml);
    }

    // ------------------------------------- Cor e alinhamento (16/12/2026)

    private function contratoColorido(): SignatureContract
    {
        $contrato = $this->contrato();
        $conteudo = $contrato->content;
        $conteudo['clauses'][1]['items'][0]['html'] = '<p style="text-align: center; margin: 9px">Valor <span style="color: rgb(192, 0, 0); background-color: #fff2a8; font-size: 40px">em destaque</span>'
            . ' e <span style="color: url(javascript:alert(1))">sem cor</span>.</p>'
            . '<ul><li style="text-align: right">um</li></ul>'
            . '<table><tbody><tr><td style="text-align: center">meio</td><td style="text-align: middle">x</td></tr></tbody></table>'
            . '<p style="text-align: right"></p>';
        $this->service()->save($contrato, $conteudo, 7, 'Compradora');

        return $contrato->fresh();
    }

    public function test_cor_e_alinhamento_sao_guardados_e_o_resto_do_estilo_nao(): void
    {
        $html = $this->contratoColorido()->content['clauses'][1]['items'][0]['html'];

        $this->assertStringContainsString('<p style="text-align: center;">Valor', $html, 'alinhamento fica, margem sai');
        $this->assertStringContainsString('<span style="color: rgb(192, 0, 0); background-color: #fff2a8;">em destaque</span>', $html, 'cor e realce ficam, tamanho sai');
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringContainsString('<li style="text-align: right;">um</li>', $html);
        $this->assertStringContainsString('<td style="text-align: center;">meio</td>', $html);
        $this->assertStringContainsString('<td>x</td>', $html, 'alinhamento inválido sai');
        $this->assertStringNotContainsString('<p style="text-align: right;"></p>', $html, 'parágrafo vazio alinhado também some');

        // O número do item entra no parágrafo alinhado, e não num parágrafo à parte.
        $folha = $this->renderer()->html($this->contratoColorido()->content, null);
        $this->assertMatchesRegularExpression('#<p style="text-align: center;"><strong>2\.1</strong> - Valor#', $folha);
    }

    public function test_cor_e_alinhamento_saem_no_word(): void
    {
        $xml = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contratoColorido()))['word/document.xml'];

        $this->assertMatchesRegularExpression('#<w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">2\.1 - </w:t></w:r>#', $xml);
        $this->assertStringContainsString('<w:color w:val="C00000"/><w:shd w:val="clear" w:color="auto" w:fill="FFF2A8"/></w:rPr><w:t xml:space="preserve">em destaque</w:t>', $xml);
        $this->assertMatchesRegularExpression('#<w:jc w:val="right"/></w:pPr><w:r><w:t xml:space="preserve">•\t?#u', $xml);
        $this->assertMatchesRegularExpression('#<w:jc w:val="center"/></w:pPr><w:r><w:t xml:space="preserve">meio</w:t>#', $xml, 'célula centralizada');
        $this->assertMatchesRegularExpression('#<w:jc w:val="left"/></w:pPr><w:r><w:t xml:space="preserve">x</w:t>#', $xml, 'célula sem alinhamento: à esquerda');
    }

    public function test_infoclube_continua_sem_cor_do_texto_nem_alinhamento(): void
    {
        $limpo = \App\Support\HtmlSanitizer::clean('<p style="text-align:center">a <span style="color:red;background-color:#ff0">b</span></p><hr><table><tr><td style="width: 30%">c</td></tr></table>');

        $this->assertSame('<p>a <span style="background-color: #ff0;">b</span></p><table><tr><td>c</td></tr></table>', $limpo, 'nem quebra de página nem largura de coluna');
    }

    // ------------------------- Cor da célula, largura da coluna e quebra de página (16/12/2026)

    private function contratoComTabelaEQuebra(): SignatureContract
    {
        $contrato = $this->contrato();
        $conteudo = $contrato->content;
        $conteudo['clauses'][0]['items'][0]['html'] = '<hr><p>Começa em folha nova.</p>';
        $conteudo['clauses'][1]['items'][0]['html'] = '<p>Antes.</p><hr class="x" style="color: red">'
            . '<table><tbody><tr><td style="background-color: #d9e2f3; width: 30%">A</td><td style="width: 120px">B</td></tr>'
            . '<tr><td>C</td><td style="background-color: url(x); width: 101%">D</td></tr></tbody></table>';
        $this->service()->save($contrato, $conteudo, 7, 'Compradora');

        return $contrato->fresh();
    }

    public function test_cor_da_celula_largura_e_quebra_de_pagina_sao_guardadas(): void
    {
        $conteudo = $this->contratoComTabelaEQuebra()->content;
        $html = $conteudo['clauses'][1]['items'][0]['html'];

        $this->assertStringContainsString('<p>Antes.</p><hr><table>', $html, 'a quebra fica, sem atributo');
        $this->assertStringContainsString('<td style="background-color: #d9e2f3; width: 30%;">A</td>', $html);
        $this->assertStringContainsString('<td>B</td>', $html, 'largura que não é % sai');
        $this->assertStringContainsString('<td>D</td>', $html, 'cor inválida e largura acima de 100% saem');

        // Na tela e no PDF, <hr> vira folha nova; a quebra no começo do item vem antes do número.
        $folha = $this->renderer()->html($conteudo, null);
        $this->assertStringNotContainsString('<hr', $folha);
        $this->assertStringContainsString('Antes.</p><div class="ct-pagebreak" style="page-break-before: always;"></div><table>', $folha);
        $this->assertMatchesRegularExpression('#<div class="ct-pagebreak" style="page-break-before: always;"></div><p><strong>1\.1</strong> - Começa em folha nova\.#u', $folha);
    }

    public function test_cor_da_celula_largura_e_quebra_de_pagina_saem_no_word(): void
    {
        $xml = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contratoComTabelaEQuebra()))['word/document.xml'];

        // A quebra no começo do item: quebra de página e só depois o número.
        $this->assertMatchesRegularExpression('#<w:p><w:r><w:br w:type="page"/></w:r></w:p><w:p><w:pPr>.*?</w:pPr><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">1\.1 - </w:t></w:r><w:r><w:t xml:space="preserve">Começa em folha nova\.#u', $xml);
        $this->assertMatchesRegularExpression('#Antes\.</w:t></w:r></w:p><w:p><w:r><w:br w:type="page"/></w:r></w:p><w:tbl>#', $xml);

        // 30% na 1ª coluna; a 2ª, sem largura, fica com o resto. Grade fixa, como no editor.
        $this->assertStringContainsString('<w:tblLayout w:type="fixed"/>', $xml);
        $this->assertStringContainsString('<w:gridCol w:w="2806"/><w:gridCol w:w="6547"/>', $xml);
        $this->assertStringContainsString('<w:tcW w:w="2806" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="D9E2F3"/></w:tcPr>', $xml);
    }

    // ------------------------------------- NAS: cópia parcial (11/12/2026)

    public function test_nas_recebe_o_documento_na_aprovacao_e_troca_a_cada_assinatura(): void
    {
        config(['signature.archive.enabled' => true]);
        Storage::fake('signature_archive');
        $arquivo = app(\App\Services\Signature\SignatureArchiver::class);

        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $documento = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente')['document']->fresh();

        Queue::assertPushed(\App\Jobs\ArchiveSignatureProgress::class, fn($j) => $j->documentId === $documento->id);
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle($arquivo);

        $documento = $documento->fresh();
        $this->assertNotNull($documento->archive_path);
        $this->assertNull($documento->archived_at, 'parcial: ainda não é o arquivado final');
        $nas = Storage::disk('signature_archive');
        $this->assertSame(Storage::disk(config('signature.disk'))->get($documento->original_path), $nas->get($documento->archive_path), 'antes de assinar: o PDF congelado');

        // Uma assinatura: a cópia é trocada no MESMO caminho.
        $caminho = $documento->archive_path;
        $testemunha = $documento->signers()->where('name', 'Edalmo de Mendonça')->first();
        $testemunha->forceFill(['status' => \App\Models\SignatureSigner::STATUS_SIGNED, 'signed_at' => now()])->save();
        $this->service()->signatureSigned($documento->fresh(), $testemunha->fresh());
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle($arquivo);

        $this->assertSame($caminho, $documento->fresh()->archive_path);
        $this->assertCount(1, $nas->allFiles(), 'um arquivo só, trocado');
        $this->assertSame(2, $documento->auditEvents()->where('event', \App\Models\SignatureAuditEvent::EVENT_ARCHIVED_PROGRESS)->count());

        // A final (todos assinaram) usa o mesmo caminho.
        $documento->fresh()->forceFill([
            'status' => SignatureDocument::STATUS_FINALIZED,
            'final_path' => $documento->original_path,
            'final_sha256' => $documento->original_sha256,
            'finalized_at' => now(),
        ])->save();
        $arquivo->archive($documento->fresh());
        $this->assertSame($caminho, $documento->fresh()->archive_path);
        $this->assertNotNull($documento->fresh()->archived_at);
        $this->assertCount(1, $nas->allFiles());

        // Depois da final, uma parcial atrasada não escreve por cima.
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle($arquivo);
        $this->assertSame(1, $documento->auditEvents()->where('event', \App\Models\SignatureAuditEvent::EVENT_ARCHIVED)->count());
    }

    public function test_nas_guarda_o_contrato_na_pasta_contratos_da_contratada(): void
    {
        $documento = SignatureDocument::findOrFail($this->contratoAprovado()->signature_document_id);
        $contrato = $documento->originContract;
        $caminho = app(\App\Services\Signature\SignatureArchiver::class)->pathFor($documento);

        $this->assertStringStartsWith('Lara/Contratos/A.C.S TRADING LTDA/' . now()->format('Y-m-d') . ' - ', $caminho);
        $this->assertSame(3, substr_count($caminho, '/'), 'a barra do número não abre pasta');
        $this->assertStringContainsString(str_replace('/', '-', $contrato->number), $caminho);
        $this->assertStringNotContainsString('avulsos', $caminho);

        // Digitada de outro jeito, a mesma contratada fica na mesma pasta.
        $conteudo = $contrato->content;
        $conteudo['parties'][0]['name'] = mb_strtolower($conteudo['parties'][0]['name']);
        $contrato->forceFill(['content' => $conteudo])->save();
        $this->assertSame($caminho, app(\App\Services\Signature\SignatureArchiver::class)->pathFor($documento->fresh()));

        // Contrato excluído: a pasta sai do título do documento.
        $documento = $documento->fresh();
        $documento->setRelation('originContract', null)->setRelation('contract', null);
        $this->assertSame($caminho, app(\App\Services\Signature\SignatureArchiver::class)->pathFor($documento));
    }

    public function test_comando_leva_as_copias_antigas_de_contrato_para_a_pasta_contratos(): void
    {
        config(['signature.archive.enabled' => true]);
        Storage::fake('signature_archive');
        $nas = Storage::disk('signature_archive');

        $documento = SignatureDocument::findOrFail($this->contratoAprovado()->signature_document_id);
        $pasta = 'Lara/DocumentosAssinados/Documentos avulsos/Alex Ribeiro da Silva/';
        $antigo = $pasta . '2026-12-01 - Contrato - ABC.pdf';
        $nas->put($antigo, 'pdf');
        $nas->put($pasta . '2026-12-01 - Contrato - ABC - anexo 1 - RG.jpg', 'rg');
        $nas->put($pasta . '2026-12-01 - Outro - XYZ.pdf', 'de outro documento');
        $documento->forceFill(['archive_path' => $antigo])->save();

        $this->artisan('signature:archive --organizar-contratos')
            ->expectsOutputToContain('1 cópia(s) movida(s), 0 falha(s)')
            ->assertSuccessful();

        $novo = $documento->fresh()->archive_path;
        $this->assertStringStartsWith('Lara/Contratos/A.C.S TRADING LTDA/2026-12-01 - ', $novo);
        $this->assertSame('pdf', $nas->get($novo));
        $this->assertSame('rg', $nas->get(preg_replace('/\.pdf$/', '', $novo) . ' - anexo 1 - RG.jpg'));
        $this->assertSame([$pasta . '2026-12-01 - Outro - XYZ.pdf'], $nas->files(rtrim($pasta, '/')), 'só o do contrato saiu');

        // De novo: nada a mover.
        $this->artisan('signature:archive --organizar-contratos')
            ->expectsOutputToContain('0 cópia(s) movida(s), 0 falha(s)')
            ->assertSuccessful();

        // Cópia que sumiu do servidor: falha e o caminho gravado não muda.
        $documento->fresh()->forceFill(['archive_path' => $antigo])->save();
        $nas->delete($novo);
        $this->artisan('signature:archive --organizar-contratos')->assertFailed();
        $this->assertSame($antigo, $documento->fresh()->archive_path);
    }

    public function test_nas_nao_grava_o_original_no_lugar_do_parcial_e_a_rotina_recupera(): void
    {
        config(['signature.archive.enabled' => true]);
        Storage::fake('signature_archive');

        $documento = SignatureDocument::findOrFail($this->contratoAprovado()->signature_document_id);
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle(app(\App\Services\Signature\SignatureArchiver::class));
        $documento = $documento->fresh();
        $nas = Storage::disk('signature_archive');
        $antes = $nas->get($documento->archive_path);
        $this->assertCount(0, app(\App\Services\Signature\SignatureArchiver::class)->staleProgress(), 'em dia');

        $documento->signers()->where('name', 'Edalmo de Mendonça')->first()
            ->forceFill(['status' => \App\Models\SignatureSigner::STATUS_SIGNED, 'signed_at' => now()])->save();

        // A montagem com as assinaturas falha: o job falha (a fila tenta de novo) e não finge que atualizou.
        $quebrado = \Mockery::mock(\App\Services\Signature\SignatureDocumentRenderer::class)->makePartial();
        $quebrado->shouldReceive('currentPdf')->andThrow(new \RuntimeException('montagem falhou'));
        $this->app->instance(\App\Services\Signature\SignatureDocumentRenderer::class, $quebrado);

        try {
            (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle(app(\App\Services\Signature\SignatureArchiver::class));
            $this->fail('A falha da montagem foi engolida.');
        } catch (\RuntimeException $e) {
            $this->assertSame('montagem falhou', $e->getMessage());
        }

        $this->assertSame(1, $documento->auditEvents()->where('event', \App\Models\SignatureAuditEvent::EVENT_ARCHIVED_PROGRESS)->count());

        // A rotina de hora em hora acha a cópia atrasada e a atualiza.
        $this->app->forgetInstance(\App\Services\Signature\SignatureDocumentRenderer::class);
        $this->assertCount(1, app(\App\Services\Signature\SignatureArchiver::class)->staleProgress());
        $this->artisan('signature:archive')->assertSuccessful();
        $this->assertNotSame($antes, $nas->get($documento->archive_path));
        $this->assertCount(1, $nas->allFiles());
        $this->assertCount(0, app(\App\Services\Signature\SignatureArchiver::class)->staleProgress());
    }

    public function test_pdf_atual_abre_pela_web_em_cada_etapa(): void
    {
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $this->actingAs($this->usuario([999], true))
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'] + $this->vistoWeb())
            ->assertSessionHas('success');
        $contrato = $contrato->fresh();
        $documento = SignatureDocument::findOrFail($contrato->signature_document_id);
        $original =Storage::disk(config('signature.disk'))->get($documento->original_path);
        $user = $this->usuario([$this->compras->id], false, ['assinatura.contratos', 'contratos.assinatura']);
        $url = route('contract-signatures.pdf', [$documento, 'versao' => 'atual']);

        // Aprovado pela Gerência: o PDF congelado, que já tem o visto.
        $this->assertNotNull($documento->approval_initials_path);
        $this->actingAs($user)->get(route('contracts.show', $contrato))->assertOk()->assertSee($url, false);
        $this->actingAs($user)->get(route('contract-signatures.show', $documento))->assertOk()
            ->assertSee('PDF atual (0 de ' . $documento->signers()->count());
        $resposta = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($original, $resposta->getContent());

        // Alguém assinou: outro PDF, com a assinatura.
        $documento->signers()->where('name', 'Edalmo de Mendonça')->first()
            ->forceFill(['status' => \App\Models\SignatureSigner::STATUS_SIGNED, 'signed_at' => now()])->save();
        $resposta = $this->actingAs($user)->get($url)->assertOk();
        $this->assertStringStartsWith('%PDF', $resposta->getContent());
        $this->assertNotSame($original, $resposta->getContent());
        $this->actingAs($user)->get(route('contract-signatures.show', $documento))->assertSee('PDF atual (1 de ');

        // Outro setor continua sem acesso.
        $this->actingAs($this->usuario([$this->rh->id], false, ['contratos.assinatura']))->get($url)->assertForbidden();
    }

    public function test_nas_tira_a_copia_parcial_do_documento_cancelado(): void
    {
        config(['signature.archive.enabled' => true]);
        Storage::fake('signature_archive');
        $arquivo = app(\App\Services\Signature\SignatureArchiver::class);

        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $documento = $this->service()->approve($contrato->fresh(), null, 9, 'Gerente')['document'];
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle($arquivo);
        $this->assertCount(1, Storage::disk('signature_archive')->allFiles());

        app(\App\Services\Signature\SignatureDocumentService::class)->cancel($documento->fresh(), 'Desistência', 7);
        Queue::assertPushed(\App\Jobs\ArchiveSignatureProgress::class, 2);
        (new \App\Jobs\ArchiveSignatureProgress($documento->id))->handle($arquivo);

        $this->assertSame([], Storage::disk('signature_archive')->allFiles());
        $this->assertNull($documento->fresh()->archive_path);
    }

    public function test_nas_desligado_nao_envia_nada(): void
    {
        config(['signature.archive.enabled' => false]);
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $this->service()->approve($contrato->fresh(), null, 9, 'Gerente');

        Queue::assertNotPushed(\App\Jobs\ArchiveSignatureProgress::class);
    }

    public function test_contrato_sai_em_calibri_com_espacamento_um_e_meio(): void
    {
        // Word: Calibri e 1,5 (360/240) como padrão do documento.
        $estilos = $this->partesDoWord(app(ContractDocxExporter::class)->export($this->contrato()))['word/styles.xml'];
        $this->assertStringContainsString('<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>', $estilos);
        $this->assertStringContainsString('<w:spacing w:line="360" w:lineRule="auto"/>', $estilos);

        // Os outros Word (modelos de Assinaturas) continuam como eram.
        $outro = \App\Support\DocxWriter::package(\App\Support\DocxWriter::paragraph([]));
        $this->assertStringContainsString('w:ascii="Arial"', $this->partesDoWord($outro)['word/styles.xml']);

        // PDF: a Carlito (medidas da Calibri) embutida, porque o servidor não tem a Calibri.
        $contrato = $this->contrato();
        $this->service()->submit($contrato, null, 7, 'Compradora');
        $this->actingAs($this->usuario([999], true))
            ->post(route('contracts.decide', $contrato), ['decision' => 'approve'] + $this->vistoWeb());
        $documento = SignatureDocument::findOrFail($contrato->fresh()->signature_document_id);
        $this->assertStringContainsString('Carlito', app(\App\Services\Signature\SignatureDocumentRenderer::class)->pdf($documento->fresh()));
    }
}
