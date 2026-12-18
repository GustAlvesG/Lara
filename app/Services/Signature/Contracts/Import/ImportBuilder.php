<?php

namespace App\Services\Signature\Contracts\Import;

use App\Services\Signature\Contracts\ContractContent;
use Illuminate\Support\Str;

/**
 * Monta o conteúdo do contrato (a entrada do ContractContent) a partir dos
 * parágrafos do Word e do papel de cada um (10/12/2026).
 *
 *  - Título do contrato: as linhas de título do alto do Word.
 *  - Considerandos: um por "CONSIDERANDO", com as linhas que o continuam.
 *  - Cláusulas: título, itens e subitens; a continuação entra no item
 *    anterior como parágrafo novo; tabela fica tabela.
 *  - O número digitado sai do texto: o Lara numera sozinho.
 *  - Remissão digitada ("conforme o item 2.3") vira remissão de verdade
 *    (`[[ref:uid]]`) pelo número ORIGINAL — se o Word numerava errado, ela
 *    aponta para o que o autor quis dizer e acompanha a renumeração.
 *  - Abertura e fecho não entram no texto: viram Partes (QualificationParser).
 *  - Desde 16/12/2026: o alinhamento do parágrafo vem junto (o justificado é
 *    o padrão e não é marcado) e a quebra de página do Word vira `<hr>` no
 *    fim do item anterior.
 *
 * Nada aqui muda palavra do texto. Nada vira variável (decisão do usuário).
 */
class ImportBuilder
{
    public function __construct(private QualificationParser $qualification)
    {
    }

    /**
     * @param  array<int, array<string, mixed>>  $ps  parágrafos (DocxParagraphReader)
     * @param  array{roles: array<int, array<string, mixed>>, doubts: array<int, array<string, mixed>>, clauses: int, pattern: ?string}  $deteccao
     * @return array{content: array<string, mixed>, party: ?array<string, string>, witnesses: array<int, array{name: string, cpf: string}>, report: array<string, mixed>}
     */
    public function build(array $ps, array $deteccao): array
    {
        $roles = $deteccao['roles'];
        $titulo = [];
        $abertura = [];
        $fecho = [];
        $considerandos = [];
        $clausulas = [];
        $mapa = [];
        $origClausulas = [];
        $origItens = [];
        $porIndice = [];

        foreach ($ps as $i => $p) {
            $r = $roles[$i] ?? ['role' => 'ignore'];

            // Quebra de página do Word antes deste parágrafo (16/12/2026): entra no fim do
            // último item escrito — o que vem depois (item, cláusula, assinaturas) começa em folha nova.
            if (!empty($p['break'])) {
                $this->breakAfterLastItem($clausulas);
            }

            // Alinhamento do parágrafo no Word (16/12/2026); sem ele, o justificado do contrato.
            $abre = isset($p['align']) && in_array($p['align'], ['left', 'center', 'right'], true)
                ? '<p style="text-align: ' . $p['align'] . '">'
                : '<p>';

            switch ($r['role']) {
                case 'title':
                    $titulo[] = $p['text'];
                    break;

                case 'opening':
                    $abertura[] = $p['text'];
                    break;

                case 'closing':
                case 'signature':
                    $fecho[] = $p['text'];
                    break;

                case 'consideration':
                    $html = $this->stripConsiderando((string) $p['html']);

                    if (($r['cont'] ?? false) && $considerandos !== []) {
                        $considerandos[count($considerandos) - 1] .= $abre . $html . '</p>';
                    } elseif (trim(strip_tags($html)) !== '') {
                        $considerandos[] = $abre . $html . '</p>';
                    }
                    break;

                case 'heading':
                case 'heading_title':
                case 'item':
                case 'continuation':
                    $k = (int) ($r['clause'] ?? 0);

                    if (!isset($porIndice[$k])) {
                        $porIndice[$k] = count($clausulas);
                        $clausulas[] = ['uid' => ContractContent::uid(null), 'title' => '', 'items' => []];
                    }

                    $c = &$clausulas[$porIndice[$k]];

                    if ($r['role'] === 'heading') {
                        $c['title'] = (string) ($r['title'] ?? '');
                        $mapa[$i] = $c['uid'];

                        if (!empty($r['orig'])) {
                            $origClausulas[(string) $r['orig']] = $c['uid'];
                        }

                        if (!empty($r['carry'])) {
                            $html = $this->stripVisible((string) $p['html'], (int) ($r['strip'] ?? 0));

                            if (trim(strip_tags($html)) !== '') {
                                $uid = ContractContent::uid(null);
                                // O resto da linha do título: o alinhamento era o do título (às vezes centralizado), não o do texto.
                                $c['items'][] = ['uid' => $uid, 'level' => 1, 'html' => '<p>' . $html . '</p>'];

                                if (!empty($r['carry_orig'])) {
                                    $origItens[(string) $r['carry_orig']] = $uid;
                                }
                            }
                        }
                    } elseif ($r['role'] === 'heading_title') {
                        $mapa[$i] = $c['uid'];
                    } else {
                        $html = $this->stripVisible((string) $p['html'], (int) ($r['strip'] ?? 0));

                        if (!empty($r['prefix'])) {
                            $html = e((string) $r['prefix']) . $html;
                        }

                        $bloco = ($p['kind'] ?? 'p') === 'table' ? $html : $abre . $html . '</p>';

                        if ($r['role'] === 'continuation' && $c['items'] !== []) {
                            $ultimo = count($c['items']) - 1;
                            $c['items'][$ultimo]['html'] .= $bloco;
                            $mapa[$i] = $c['items'][$ultimo]['uid'];
                        } else {
                            $uid = ContractContent::uid(null);
                            $c['items'][] = ['uid' => $uid, 'level' => (int) ($r['level'] ?? 1) === 2 && $c['items'] !== [] ? 2 : 1, 'html' => $bloco];
                            $mapa[$i] = $uid;

                            if (!empty($r['orig'])) {
                                $origItens[(string) $r['orig']] = $uid;
                            }
                        }
                    }

                    unset($c);
                    break;
            }
        }

        $duvidas = $deteccao['doubts'];
        $notas = [];

        // Remissões digitadas → remissões de verdade.
        [$clausulas, $convertidas, $perdidas, $porExtenso] = $this->references($clausulas, $origClausulas, $origItens);

        if ($convertidas > 0) {
            $notas[] = $convertidas === 1
                ? 'Uma remissão digitada (ex.: "conforme o item 2.3") virou remissão automática: o número acompanha se a ordem mudar.'
                : $convertidas . ' remissões digitadas (ex.: "conforme o item 2.3") viraram remissões automáticas: o número acompanha se a ordem mudar.';
        }

        foreach ($perdidas as [$uid, $numero]) {
            $duvidas[] = ['p' => null, 'target' => $uid, 'kind' => 'ref', 'message' => 'O texto cita "' . $numero . '", que não existe no Word importado. Confira a remissão.'];
        }

        foreach ($porExtenso as [$uid, $trecho]) {
            $duvidas[] = ['p' => null, 'target' => $uid, 'kind' => 'ref', 'message' => 'Remissão por extenso ("' . $trecho . '"): o número não acompanha se a ordem mudar. Se quiser, troque por "Inserir › Remissão".'];
        }

        $qualificacao = $this->qualification->parse(
            implode(' ', $abertura),
            implode("\n", $fecho),
            (array) config('signature.contracts.establishments', []),
        );

        if ($abertura !== []) {
            $notas[] = 'A abertura do Word (' . count($abertura) . ' parágrafo' . (count($abertura) > 1 ? 's' : '')
                . ') não entra no texto: o Lara escreve a qualificação pelos dados de Partes.';
        }

        if ($fecho !== []) {
            $notas[] = 'O fecho e as assinaturas do Word não entram no texto: o Lara escreve o fecho e põe quem assina pelas Partes.';
        }

        $notas = array_merge($notas, $qualificacao['notes']);

        if (count($clausulas) > ContractContent::MAX_CLAUSES) {
            $duvidas[] = ['p' => null, 'kind' => 'limit', 'message' => 'O Word tem ' . count($clausulas) . ' cláusulas e o Lara aceita até '
                . ContractContent::MAX_CLAUSES . '. As últimas ficaram de fora: junte cláusulas no Word e importe de novo.'];
        }

        foreach ($clausulas as $c) {
            if (count($c['items']) > ContractContent::MAX_ITEMS) {
                $duvidas[] = ['p' => null, 'target' => $c['uid'], 'kind' => 'limit', 'message' => 'A cláusula "' . $c['title'] . '" tem mais de '
                    . ContractContent::MAX_ITEMS . ' itens: os últimos ficaram de fora.'];
            }
        }

        // A dúvida aponta para a cláusula ou o item em que o parágrafo foi parar.
        foreach ($duvidas as &$d) {
            if (!isset($d['target']) && isset($d['p']) && $d['p'] !== null) {
                $d['target'] = $mapa[$d['p']] ?? null;
            }
        }
        unset($d);

        $signers = [];

        foreach ($qualificacao['witnesses'] as $t) {
            $signers[] = ['party' => ContractContent::SIGNER_TESTEMUNHA, 'source' => 'person', 'name' => $t['name'], 'cpf' => $t['cpf']];
        }

        // O Word chama o clube de CONTRATADO (ou a outra parte de CONTRATANTE)? O clube é o
        // contratado (18/12/2026); os termos padrão seguem o papel.
        $termoClube = mb_strtoupper((string) ($qualificacao['contractor_term'] ?? ''));
        $termoParte = mb_strtoupper((string) ($qualificacao['party']['term'] ?? ''));
        $papelClube = preg_match('/^CONTRATAD[OA]$/u', $termoClube) || $termoParte === 'CONTRATANTE'
            ? ContractContent::CLUB_CONTRATADA
            : ContractContent::CLUB_CONTRATANTE;

        // Com a outra parte na frente, o leitor da abertura pode dar ao clube o termo dela.
        if ($papelClube === ContractContent::CLUB_CONTRATADA && $termoClube === $termoParte) {
            $termoClube = '';
        }

        $conteudo = [
            'title' => $this->title($titulo),
            'establishment' => $qualificacao['establishment'] ?? array_key_first((array) config('signature.contracts.establishments', [])),
            'club_role' => $papelClube,
            'contractor_term' => $termoClube !== '' ? $termoClube : ContractContent::CLUB_TERMS[$papelClube],
            'parties' => [['role' => ContractContent::ROLE_CONTRATADA, 'term' => $termoParte !== '' ? $termoParte : ContractContent::PARTY_TERMS[$papelClube], 'kind' => $qualificacao['party']['kind'] ?? 'pj']],
            'variables' => [],
            'considerations' => $considerandos,
            'clauses' => $clausulas,
            'signers' => array_merge([['party' => ContractContent::SIGNER_CONTRATADA, 'source' => 'person']], $signers),
        ];

        $itens = array_sum(array_map(fn($c) => count($c['items']), $clausulas));

        return [
            'content' => $conteudo,
            'party' => $qualificacao['party'],
            'witnesses' => $qualificacao['witnesses'],
            'report' => [
                'doubts' => array_values($duvidas),
                'notes' => $notas,
                'map' => $mapa,
                'pattern' => $deteccao['pattern'] ?? null,
                'clauses' => count($clausulas),
                'items' => $itens,
                'considerations' => count($considerandos),
            ],
        ];
    }

    /** "CONTRATO DE PRESTAÇÃO DE SERVIÇOS" → "Contrato de prestação de serviços". */
    private function title(array $linhas): string
    {
        $titulo = trim((string) preg_replace('/\s+/u', ' ', implode(' ', array_slice($linhas, 0, 3))));

        if ($titulo === '') {
            return 'Contrato importado do Word';
        }

        if (mb_strtoupper($titulo) === $titulo) {
            $titulo = Str::ucfirst(mb_strtolower($titulo));
        }

        return mb_substr(trim($titulo, " .:-–—"), 0, 200);
    }

    /**
     * Quebra de página (`<hr>`, 16/12/2026) no fim do último item já escrito.
     * Antes do primeiro item (título, partes, considerandos) não há onde pôr:
     * a quebra se perde.
     *
     * @param  array<int, array<string, mixed>>  $clausulas
     */
    private function breakAfterLastItem(array &$clausulas): void
    {
        for ($k = count($clausulas) - 1; $k >= 0; $k--) {
            if ($clausulas[$k]['items'] !== []) {
                $ultimo = count($clausulas[$k]['items']) - 1;

                if (!str_ends_with($clausulas[$k]['items'][$ultimo]['html'], '<hr>')) {
                    $clausulas[$k]['items'][$ultimo]['html'] .= '<hr>';
                }

                return;
            }
        }
    }

    private function stripConsiderando(string $html): string
    {
        // Tira o "CONSIDERANDO (QUE)" do começo: o Lara escreve "CONSIDERANDO QUE:" uma vez só.
        $visivel = $this->visibleText($html);

        if (preg_match('/^\s*considerando\s*(?:,\s*)?(?:ainda\s+)?(?:que\s*)?[,:\-–—]?\s*/iu', $visivel, $m)) {
            $html = $this->stripVisible($html, mb_strlen(rtrim($m[0])));
            $visivel = $this->visibleText($html);
        }

        // "I –", "a)", "1." da lista do Word: o Lara numera os considerandos (I), (II)…
        $marcador = StructureDetector::marker($visivel);

        if (in_array($marcador['type'], ['roman', 'alinea', 'int', 'bullet'], true) && $marcador['len'] > 0) {
            $html = $this->stripVisible($html, $marcador['len']);
        }

        return $html;
    }

    /**
     * Converte "item 2.3" / "cláusula 5" em remissão quando o número existe
     * no Word; o resto fica como está e vira dúvida.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: array<int, array{0: string, 1: string}>, 3: array<int, array{0: string, 1: string}>}
     */
    private function references(array $clausulas, array $origClausulas, array $origItens): array
    {
        $convertidas = 0;
        $perdidas = [];
        $porExtenso = [];

        foreach ($clausulas as &$c) {
            foreach ($c['items'] as &$item) {
                $item['html'] = (string) preg_replace_callback(
                    '/\b(?<w>cl[aá]usulas?|subcl[aá]usulas?|itens|item|subitens|subitem)(?<sep>\s+(?:n[º°o]\.?\s*)?)(?<n>\d{1,3}(?:\.\d{1,3}){0,3})(?![\d,]|\.\d)(?<suf>\s*[ªº°])?/iu',
                    function (array $m) use ($origClausulas, $origItens, $item, &$convertidas, &$perdidas) {
                        $numero = rtrim($m['n'], '.');
                        $palavra = mb_strtolower($m['w']);
                        $alvo = str_contains($numero, '.')
                            ? ($origItens[$numero] ?? null)
                            : (str_starts_with($palavra, 'cl') ? ($origClausulas[$numero] ?? null) : null);

                        if ($alvo === null) {
                            // "item 5" sem ponto é ambíguo: fica como está, sem dúvida.
                            if (str_contains($numero, '.') || str_starts_with($palavra, 'cl')) {
                                $perdidas[] = [$item['uid'], $m['w'] . ' ' . $numero];
                            }

                            return $m[0];
                        }

                        $convertidas++;

                        return $m['w'] . $m['sep'] . '[[ref:' . $alvo . ']]';
                    },
                    $item['html'],
                );

                if (preg_match('/\bcl[aá]usula\s+((?:d[eé]cima|vig[eé]sima|trig[eé]sima|primeira|segunda|terceira|quarta|quinta|sexta|s[eé]tima|oitava|nona)(?:\s+(?:primeira|segunda|terceira|quarta|quinta|sexta|s[eé]tima|oitava|nona))?)\b/iu', strip_tags($item['html']), $m)) {
                    $porExtenso[] = [$item['uid'], $m[0]];
                }
            }
            unset($item);
        }
        unset($c);

        return [$clausulas, $convertidas, array_slice($perdidas, 0, 20), array_slice($porExtenso, 0, 10)];
    }

    /** O texto visível de um trecho de HTML (o <br> vira quebra de linha). */
    public function visibleText(string $html): string
    {
        $t = (string) preg_replace('#<br\s*/?>#i', "\n", $html);

        return html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Tira os $n primeiros caracteres VISÍVEIS do HTML, mantendo as tags —
     * contando espaços seguidos como um só, como o texto do parágrafo conta
     * (DocxParagraphReader). Depois tira o que sobrar de separador ("- ", ": ").
     */
    public function stripVisible(string $html, int $n): string
    {
        if ($n <= 0) {
            return $html;
        }

        preg_match_all('/<[^>]*>|&[a-zA-Z0-9#]+;|./su', $html, $tokens);

        $saida = '';
        $contados = 0;
        $espacoAntes = false;
        $comecou = false;
        $limpando = true;

        foreach ($tokens[0] as $tok) {
            if ($tok[0] === '<' && $tok !== '<') {
                $ehBr = (bool) preg_match('#^<br#i', $tok);

                if (!$ehBr || $contados >= $n) {
                    if (!$ehBr || !$limpando) {
                        $saida .= $tok;
                    }

                    if ($ehBr && $contados >= $n) {
                        $limpando = false;
                    }

                    continue;
                }

                $contados++;
                continue;
            }

            $char = $tok[0] === '&' ? html_entity_decode($tok, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $tok;
            $espaco = (bool) preg_match('/^[ \t\x{00A0}]$/u', $char);

            if ($contados < $n) {
                if ($espaco && (!$comecou || $espacoAntes)) {
                    continue;
                }

                $comecou = true;
                $espacoAntes = $espaco;
                $contados++;
                continue;
            }

            if ($limpando && preg_match('/^[\s\x{00A0}\-–—:.)]$/u', $char)) {
                continue;
            }

            $limpando = false;
            $saida .= $tok;
        }

        // Tags que ficaram vazias no começo ("<strong></strong>") saem.
        return trim((string) preg_replace('#<(strong|em|u|b|i)>\s*</\1>#i', '', $saida));
    }
}
