<?php

namespace Tests\Concerns;

use ZipArchive;

/**
 * Monta um .docx de teste para a importação de contratos (10/12/2026).
 *
 * Cada parágrafo é uma string (texto simples) ou um array:
 *   ['text' => '…', 'bold' => true, 'style' => 'Heading1', 'num' => [ilvl], 'br' => true (Shift+Enter → "\n" no texto)]
 * `num` usa uma lista multinível decimal ("1.", "1.1.", "1.1.1.") com numId 1.
 * ['table' => [['a', 'b'], ['c', 'd']]] vira uma tabela.
 * ['xml' => '<w:p>…</w:p>'] entra como está.
 */
trait BuildsContractDocx
{
    /** @param  array<int, string|array<string, mixed>>  $paragrafos */
    protected function docx(array $paragrafos, array $extras = []): string
    {
        $corpo = '';

        foreach ($paragrafos as $p) {
            $p = is_string($p) ? ['text' => $p] : $p;

            // XML do Word pronto (16/12/2026: cor, alinhamento, quebra de página, tabela com grade).
            if (isset($p['xml'])) {
                $corpo .= $p['xml'];
                continue;
            }

            if (isset($p['table'])) {
                $corpo .= '<w:tbl>';

                foreach ($p['table'] as $linha) {
                    $corpo .= '<w:tr>';

                    foreach ($linha as $celula) {
                        $corpo .= '<w:tc><w:p>' . $this->wordRun((string) $celula, false) . '</w:p></w:tc>';
                    }

                    $corpo .= '</w:tr>';
                }

                $corpo .= '</w:tbl>';
                continue;
            }

            $pPr = '';

            if (isset($p['style'])) {
                $pPr .= '<w:pStyle w:val="' . $p['style'] . '"/>';
            }

            if (isset($p['num'])) {
                $pPr .= '<w:numPr><w:ilvl w:val="' . (int) $p['num'] . '"/><w:numId w:val="1"/></w:numPr>';
            }

            $corpo .= '<w:p>' . ($pPr !== '' ? '<w:pPr>' . $pPr . '</w:pPr>' : '') . $this->wordRun((string) $p['text'], (bool) ($p['bold'] ?? false)) . '</w:p>';
        }

        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';

        $estilos = '<?xml version="1.0" encoding="UTF-8"?><w:styles ' . $ns . '>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr></w:style>'
            . '</w:styles>';

        $niveis = '';

        foreach (['%1.', '%1.%2.', '%1.%2.%3.'] as $nivel => $texto) {
            $niveis .= '<w:lvl w:ilvl="' . $nivel . '"><w:start w:val="1"/><w:numFmt w:val="decimal"/><w:lvlText w:val="' . $texto . '"/></w:lvl>';
        }

        $numeracao = '<?xml version="1.0" encoding="UTF-8"?><w:numbering ' . $ns . '>'
            . '<w:abstractNum w:abstractNumId="0">' . $niveis . '</w:abstractNum>'
            . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>';

        $caminho = tempnam(sys_get_temp_dir(), 'ctdocx') . '.docx';
        $zip = new ZipArchive();
        $zip->open($caminho, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document ' . $ns . '><w:body>' . $corpo . '</w:body></w:document>');
        $zip->addFromString('word/styles.xml', $estilos);
        $zip->addFromString('word/numbering.xml', $numeracao);

        foreach ($extras as $nome => $xml) {
            $zip->addFromString($nome, $xml);
        }

        $zip->close();

        return $caminho;
    }

    private function wordRun(string $texto, bool $negrito): string
    {
        $rPr = $negrito ? '<w:rPr><w:b/></w:rPr>' : '';
        $partes = explode("\n", $texto);
        $xml = '';

        foreach ($partes as $k => $parte) {
            if ($k > 0) {
                $xml .= '<w:r>' . $rPr . '<w:br/></w:r>';
            }

            $xml .= '<w:r>' . $rPr . '<w:t xml:space="preserve">' . htmlspecialchars($parte, ENT_XML1) . '</w:t></w:r>';
        }

        return $xml;
    }

    /**
     * Um contrato "do mundo real", mal formatado: número digitado e automático
     * misturados, título na linha de baixo, alíneas, parágrafo único, frase
     * quebrada com Enter, remissão digitada, numeração pulando e testemunhas.
     *
     * @return array<int, string|array<string, mixed>>
     */
    protected function contratoBaguncado(): array
    {
        return [
            ['text' => 'CONTRATO DE PRESTAÇÃO DE SERVIÇOS DE PAISAGISMO', 'bold' => true],
            'Pelo presente instrumento particular, de um lado o CLUBE DOS FUNCIONÁRIOS DA CSN, inscrito no CNPJ sob o nº 32.500.951/0005-40, doravante denominado CONTRATANTE; e de outro lado, VERDE VIVO PAISAGISMO LTDA, inscrita no CNPJ sob o nº 11.222.333/0001-81, com sede na Rua das Flores, nº 10, Centro, Volta Redonda/RJ, CEP 27250-000, neste ato representada por sua sócia-administradora MARINA DUARTE COUTO, brasileira, inscrita no CPF sob o nº 123.456.789-09, doravante denominada CONTRATADA, têm entre si justo e contratado o seguinte:',
            ['text' => 'CLÁUSULA PRIMEIRA - DO OBJETO', 'bold' => true],
            'O presente contrato tem por objeto a reforma dos jardins da',
            'praça central do clube, conforme a proposta anexa.',
            ['text' => 'Cláusula 2ª', 'bold' => true],
            ['text' => 'DO PREÇO', 'bold' => true],
            '2.1 – O valor global é de R$ 18.500,00 (dezoito mil e quinhentos reais).',
            '2.1.1 O pagamento será feito da seguinte forma:',
            'a) metade na assinatura;',
            'b) metade na entrega.',
            '2.3 A multa por atraso é de 10% do valor.',
            'Parágrafo único. A multa observa o item 1.1 e a cláusula 4.',
            ['text' => 'CLÁUSULA TERCEIRA – DO PRAZO: O prazo de execução é de 10 (dez) dias.', 'bold' => false],
            ['text' => 'CLÁUSULA QUARTA - DO FORO', 'bold' => true],
            "4.1 Fica eleito o foro de Volta Redonda.\n4.2 As partes renunciam a qualquer outro.",
            'E por estarem assim justas e contratadas, as partes assinam o presente em duas vias.',
            'Volta Redonda, 10 de dezembro de 2026.',
            '______________________________',
            'CONTRATANTE',
            'Testemunhas:',
            'Nome: Paulo Henrique Lemos',
            'CPF: 529.982.247-25',
        ];
    }
}
