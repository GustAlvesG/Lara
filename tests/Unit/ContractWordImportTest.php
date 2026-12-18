<?php

namespace Tests\Unit;

use App\Exceptions\ContractException;
use App\Services\Signature\Contracts\Import\DocxParagraphReader;
use App\Services\Signature\Contracts\Import\ImportBuilder;
use App\Services\Signature\Contracts\Import\StructureDetector;
use Tests\Concerns\BuildsContractDocx;
use Tests\TestCase;

/**
 * Novo contrato a partir de um Word (10/12/2026): ler o .docx, achar as
 * cláusulas e os itens e montar o conteúdo do editor.
 *
 * O que estes testes travam: o Word "do mundo real" (número digitado e
 * automático misturados, título na linha de baixo, alíneas e parágrafo único
 * dentro do item, frase quebrada com Enter, Shift+Enter, numeração pulando)
 * vira cláusulas e itens do Lara; a remissão digitada vira remissão
 * automática; a contratada e as testemunhas saem da abertura e do fecho; o
 * que ficou em dúvida é apontado; e a marcação manual manda no resultado.
 */
class ContractWordImportTest extends TestCase
{
    use BuildsContractDocx;

    /** @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>} */
    private function importa(array $paragrafos): array
    {
        $lidos = (new DocxParagraphReader())->read($this->docx($paragrafos));

        return [$lidos['paragraphs'], (new StructureDetector())->detect($lidos['paragraphs'])];
    }

    private function plano(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function test_word_baguncado_vira_clausulas_e_itens(): void
    {
        [$ps, $deteccao] = $this->importa($this->contratoBaguncado());

        $this->assertSame('word', $deteccao['pattern']);
        $this->assertSame(4, $deteccao['clauses']);

        $montado = app(ImportBuilder::class)->build($ps, $deteccao);
        $clausulas = $montado['content']['clauses'];

        $this->assertSame(['Do objeto', 'Do preço', 'Do prazo', 'Do foro'], array_column($clausulas, 'title'));

        // Frase partida com Enter: juntada num item só.
        $this->assertSame('O presente contrato tem por objeto a reforma dos jardins da praça central do clube, conforme a proposta anexa.', $this->plano($clausulas[0]['items'][0]['html']));

        // O número digitado sai (o Lara numera); 2.1.1 vira subitem; alíneas e "Parágrafo único" ficam dentro do item.
        $preco = $clausulas[1]['items'];
        $this->assertCount(3, $preco);
        $this->assertSame([1, 2, 1], array_column($preco, 'level'));
        $this->assertStringStartsWith('O valor global', $this->plano($preco[0]['html']));
        $this->assertStringContainsString('<p>a) metade na assinatura;</p>', $preco[1]['html']);
        $this->assertStringContainsString('Parágrafo único.', $preco[2]['html']);

        // "item 1.1" e "cláusula 4" viraram remissões para o item e a cláusula certos.
        $this->assertStringContainsString('[[ref:' . $clausulas[0]['items'][0]['uid'] . ']]', $preco[2]['html']);
        $this->assertStringContainsString('[[ref:' . $clausulas[3]['uid'] . ']]', $preco[2]['html']);

        // "CLÁUSULA TERCEIRA – DO PRAZO: O prazo…": título e texto na mesma linha.
        $this->assertSame('O prazo de execução é de 10 (dez) dias.', $this->plano($clausulas[2]['items'][0]['html']));

        // Shift+Enter entre 4.1 e 4.2: dois itens.
        $this->assertCount(2, $clausulas[3]['items']);

        // 2.1 → 2.3: o Lara renumera e aponta a dúvida no item.
        $duvida = collect($montado['report']['doubts'])->firstWhere('kind', 'sequence');
        $this->assertNotNull($duvida);
        $this->assertSame($preco[2]['uid'], $duvida['target']);

        // Abertura: o clube (CNPJ do PET) e a contratada com o representante.
        $this->assertSame('pet', $montado['content']['establishment']);
        $this->assertSame('VERDE VIVO PAISAGISMO LTDA', $montado['party']['name']);
        $this->assertSame('11222333000181', preg_replace('/\D/', '', $montado['party']['document']));
        $this->assertSame('MARINA DUARTE COUTO', $montado['party']['rep_name']);

        // Fecho: a testemunha vira quem assina; o fecho do Word não entra no texto.
        $testemunha = collect($montado['content']['signers'])->firstWhere('party', 'testemunha');
        $this->assertSame('Paulo Henrique Lemos', $testemunha['name']);
        $this->assertSame('52998224725', $testemunha['cpf']);
        $texto = collect($clausulas)->flatMap(fn($c) => array_column($c['items'], 'html'))->implode(' ');
        $this->assertStringNotContainsString('justas e contratadas', $texto);

        $this->assertSame('Contrato de prestação de serviços de paisagismo', $montado['content']['title']);
    }

    public function test_word_com_o_clube_contratado_nasce_com_o_clube_contratado(): void
    {
        // 18/12/2026: a outra parte na frente, como CONTRATANTE; o clube como CONTRATADO.
        $paragrafos = $this->contratoBaguncado();
        $paragrafos[1] = 'Pelo presente instrumento particular, de um lado VERDE VIVO PAISAGISMO LTDA, inscrita no CNPJ sob o nº 11.222.333/0001-81, com sede na Rua das Flores, nº 10, Centro, Volta Redonda/RJ, neste ato representada por MARINA DUARTE COUTO, inscrita no CPF sob o nº 123.456.789-09, doravante denominada CONTRATANTE; e de outro lado o CLUBE DOS FUNCIONÁRIOS DA CSN, inscrito no CNPJ sob o nº 32.500.951/0005-40, doravante denominado CONTRATADO, têm entre si justo e contratado o seguinte:';

        [$ps, $deteccao] = $this->importa($paragrafos);
        $conteudo = \App\Services\Signature\Contracts\ContractContent::normalize(app(ImportBuilder::class)->build($ps, $deteccao)['content']);

        $this->assertSame('contratada', $conteudo['club_role']);
        $this->assertSame('CONTRATANTE', $conteudo['parties'][0]['term']);
        $this->assertNotSame('CONTRATANTE', $conteudo['contractor_term']);
    }

    public function test_numeracao_automatica_do_word_e_tabela(): void
    {
        [$ps, $deteccao] = $this->importa([
            ['text' => 'CONTRATO DE LOCAÇÃO', 'bold' => true],
            'De um lado o CLUBE, CNPJ 32.500.951/0001-16; de outro lado, JOÃO DA SILVA, brasileiro, inscrito no CPF sob o nº 529.982.247-25, residente na Rua A, nº 1, Volta Redonda/RJ, doravante denominado LOCATÁRIO.',
            ['text' => 'DO OBJETO', 'bold' => true, 'num' => 0],
            ['text' => 'A locação do salão.', 'num' => 1],
            ['text' => 'O salão inclui:', 'num' => 1],
            ['text' => 'mesas;', 'num' => 2],
            ['text' => 'DO PREÇO', 'bold' => true, 'num' => 0],
            ['text' => 'O aluguel é de R$ 500,00.', 'num' => 1],
            ['table' => [['Parcela', 'Valor'], ['1ª', 'R$ 250,00'], ['2ª', 'R$ 250,00']]],
            'Volta Redonda, 10 de dezembro de 2026.',
        ]);

        $montado = app(ImportBuilder::class)->build($ps, $deteccao);
        $clausulas = $montado['content']['clauses'];

        $this->assertSame(['Do objeto', 'Do preço'], array_column($clausulas, 'title'));
        $this->assertSame([1, 1, 2], array_column($clausulas[0]['items'], 'level'));
        // A tabela de dados fica dentro do item, como tabela.
        $this->assertStringContainsString('<table', $clausulas[1]['items'][0]['html']);

        $this->assertSame('pf', $montado['party']['kind']);
        $this->assertSame('JOÃO DA SILVA', $montado['party']['name']);
        $this->assertSame('LOCATÁRIO', $montado['party']['term']);
    }

    public function test_so_titulos_em_maiusculas_tambem_viram_clausulas_com_aviso(): void
    {
        [$ps, $deteccao] = $this->importa([
            'CONTRATO',
            'Pelo presente, de um lado o CLUBE e de outro a EMPRESA X, CNPJ 11.222.333/0001-81, têm entre si justo:',
            'DO OBJETO',
            'Prestação de serviços de limpeza.',
            'Os serviços incluem a área da piscina.',
            'DO PRAZO',
            'Doze meses.',
            'DO FORO',
            'Volta Redonda.',
        ]);

        $this->assertSame('caps', $deteccao['pattern']);
        $this->assertSame(3, $deteccao['clauses']);

        $montado = app(ImportBuilder::class)->build($ps, $deteccao);

        $this->assertSame(['Do objeto', 'Do prazo', 'Do foro'], array_column($montado['content']['clauses'], 'title'));
        $this->assertNotEmpty($montado['report']['doubts']);
        $this->assertSame('EMPRESA X', $montado['party']['name']);
    }

    public function test_marcacao_manual_manda_no_resultado(): void
    {
        $lidos = (new DocxParagraphReader())->read($this->docx($this->contratoBaguncado()));
        $ps = $lidos['paragraphs'];

        // A pessoa juntou "Do preço" e "Do prazo" numa cláusula só e ignorou o foro.
        $deteccao = (new StructureDetector())->fromSegments($ps, [
            ['start' => 0, 'end' => 1, 'type' => 'opening'],
            ['start' => 2, 'end' => 3, 'type' => 'clause'],
            ['start' => 4, 'end' => 12, 'type' => 'clause'],
            ['start' => 13, 'end' => 15, 'type' => 'ignore'],
            ['start' => 16, 'end' => count($ps) - 1, 'type' => 'closing'],
        ]);

        $montado = app(ImportBuilder::class)->build($ps, $deteccao);
        $clausulas = $montado['content']['clauses'];

        $this->assertCount(2, $clausulas);
        $this->assertSame(['Do objeto', 'Do preço'], array_column($clausulas, 'title'));
        $texto = collect($clausulas)->flatMap(fn($c) => array_column($c['items'], 'html'))->implode(' ');
        $this->assertStringContainsString('prazo de execução', $texto);
        $this->assertStringNotContainsString('foro de Volta Redonda', $texto);
        // A abertura marcada continua alimentando a contratada.
        $this->assertSame('VERDE VIVO PAISAGISMO LTDA', $montado['party']['name']);
    }

    public function test_considerandos_viram_considerandos(): void
    {
        [$ps, $deteccao] = $this->importa([
            ['text' => 'CONTRATO DE PRESTAÇÃO DE SERVIÇOS', 'bold' => true],
            'Pelo presente instrumento, de um lado o CLUBE DOS FUNCIONÁRIOS DA CSN e de outro lado ACME LTDA, CNPJ 11.222.333/0001-81:',
            'CONSIDERANDO QUE:',
            'I – o clube precisa reformar a quadra;',
            'II – a ACME apresentou a melhor proposta;',
            ['text' => 'CLÁUSULA PRIMEIRA – DO OBJETO', 'bold' => true],
            '1.1 Reforma da quadra.',
            ['text' => 'CLÁUSULA SEGUNDA – DO FORO', 'bold' => true],
            '2.1 Volta Redonda.',
        ]);

        $montado = app(ImportBuilder::class)->build($ps, $deteccao);

        $this->assertCount(2, $montado['content']['considerations']);
        // O "I –" do Word sai: o Lara numera os considerandos (I), (II)…
        $this->assertSame('o clube precisa reformar a quadra;', $this->plano($montado['content']['considerations'][0]));
        $this->assertCount(2, $montado['content']['clauses']);
    }

    public function test_marcadores_reconhecidos(): void
    {
        $this->assertSame('clause', StructureDetector::marker('CLÁUSULA DÉCIMA SEGUNDA – DO FORO')['type']);
        $this->assertSame(12, StructureDetector::marker('CLÁUSULA DÉCIMA SEGUNDA – DO FORO')['int']);
        $this->assertSame('path', StructureDetector::marker('3.2.1 – Texto')['type']);
        $this->assertSame('alinea', StructureDetector::marker('b) texto')['type']);
        $this->assertSame('paragrafo', StructureDetector::marker('Parágrafo único. Texto')['type']);
        $this->assertSame('paragrafo', StructureDetector::marker('§ 2º Texto')['type']);
        $this->assertNull(StructureDetector::marker('Texto corrido sem marcador')['type']);
        $this->assertSame(12, StructureDetector::ordinalToInt('décima segunda'));
    }

    public function test_cor_alinhamento_tabela_e_quebra_de_pagina_vem_do_word(): void
    {
        $r = fn(string $t, string $rPr = '') => '<w:r>' . ($rPr !== '' ? '<w:rPr>' . $rPr . '</w:rPr>' : '') . '<w:t xml:space="preserve">' . $t . '</w:t></w:r>';
        $tc = fn(string $t, string $tcPr = '', string $jc = '') => '<w:tc>' . ($tcPr !== '' ? '<w:tcPr>' . $tcPr . '</w:tcPr>' : '')
            . '<w:p>' . ($jc !== '' ? '<w:pPr><w:jc w:val="' . $jc . '"/></w:pPr>' : '') . $r($t) . '</w:p></w:tc>';

        [$ps, $deteccao] = $this->importa([
            ['text' => 'CLÁUSULA PRIMEIRA - DO OBJETO', 'bold' => true],
            'O objeto é a poda das árvores do clube.',
            ['xml' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr>' . $r('O serviço é ') . $r('urgente', '<w:color w:val="C00000"/>') . $r(' e ')
                . $r('marcado', '<w:highlight w:val="yellow"/>') . $r(' e preto.', '<w:color w:val="000000"/>') . '</w:p>'],
            ['xml' => '<w:p><w:pPr><w:jc w:val="both"/></w:pPr>' . $r('A poda segue a norma técnica.') . '<w:r><w:br w:type="page"/></w:r></w:p>'],
            ['text' => 'CLÁUSULA SEGUNDA - DO PREÇO', 'bold' => true],
            ['xml' => '<w:tbl><w:tblGrid><w:gridCol w:w="3000"/><w:gridCol w:w="7000"/></w:tblGrid>'
                . '<w:tr>' . $tc('Serviço', '<w:shd w:val="clear" w:color="auto" w:fill="D9E2F3"/>', 'center') . $tc('Valor', '<w:shd w:val="clear" w:color="auto" w:fill="FFFFFF"/>') . '</w:tr>'
                . '<w:tr>' . $tc('Poda') . $tc('R$ 100,00', '', 'right') . '</w:tr></w:tbl>'],
            ['xml' => '<w:p><w:pPr><w:pageBreakBefore/></w:pPr>' . $r('O pagamento é mensal.') . '</w:p>'],
        ]);

        $conteudo = \App\Services\Signature\Contracts\ContractContent::normalize(app(ImportBuilder::class)->build($ps, $deteccao)['content']);
        $objeto = implode('', array_column($conteudo['clauses'][0]['items'], 'html'));
        $preco = implode('', array_column($conteudo['clauses'][1]['items'], 'html'));

        // Cor e realce do trecho; preto não conta. Centralizado fica; justificado é o padrão e não é marcado.
        $this->assertStringContainsString('<p style="text-align: center;">O serviço é <span style="color: #c00000;">urgente</span> e <span style="background-color: #ffff00;">marcado</span> e preto.</p>', $objeto);
        $this->assertStringContainsString('<p>A poda segue a norma técnica.</p>', $objeto);

        // Ctrl+Enter depois do texto: a quebra fica no fim da cláusula 1 (a 2 começa em folha nova).
        $this->assertStringEndsWith('<hr>', $objeto);

        // Tabela: fundo e alinhamento da célula, largura das colunas na 1ª linha; fundo branco não conta.
        $this->assertStringContainsString('<td style="text-align: center; background-color: #d9e2f3; width: 30%;">Serviço</td><td style="width: 70%;">Valor</td>', $preco);
        $this->assertStringContainsString('<td>Poda</td><td style="text-align: right;">R$ 100,00</td>', $preco);

        // "Quebra de página antes": entre a tabela e o parágrafo.
        $this->assertMatchesRegularExpression('#</table><hr>.*O pagamento é mensal\.#s', $preco);
    }

    public function test_arquivo_que_nao_e_docx_e_recusado(): void
    {
        $caminho = tempnam(sys_get_temp_dir(), 'ctx');
        file_put_contents($caminho, 'não sou um Word');

        $this->expectException(ContractException::class);

        (new DocxParagraphReader())->read($caminho);
    }
}
