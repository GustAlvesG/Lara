<?php

namespace App\Services\Signature\Contracts\Import;

use App\Services\Signature\SignatureFieldTypes;
use App\Support\Cpf;

/**
 * Tira da abertura e das assinaturas de um Word importado os dados que o
 * Lara escreve sozinho (10/12/2026): por qual CNPJ do clube é o contrato, a
 * contratada (nome, CNPJ/CPF conferido, endereço, representante, termo),
 * e as testemunhas. A abertura e o fecho do Word não entram no texto — a
 * qualificação e as assinaturas saem das Partes.
 *
 * É um palpite conferido: documento só vale com dígito certo, e o que não se
 * acha fica em branco para a pessoa completar em Partes.
 */
class QualificationParser
{
    private const CNPJ = '/(?<![\d])(\d{2}\.?\d{3}\.?\d{3}\s?\/?\s?\d{4}\s?-?\s?\d{2})(?![\d])/u';
    private const CPF = '/(?<![\d\/])(\d{3}\.?\d{3}\.?\d{3}\s?-?\s?\d{2})(?![\d\/])/u';

    /**
     * @param  array<string, array<string, mixed>>  $establishments  config('signature.contracts.establishments')
     * @return array{establishment: ?string, contractor_term: ?string, party: ?array<string, string>, witnesses: array<int, array{name: string, cpf: string}>, notes: array<int, string>}
     */
    public function parse(string $abertura, string $fecho, array $establishments): array
    {
        $abertura = trim((string) preg_replace('/\s+/u', ' ', $abertura));
        $notas = [];

        // CNPJs da abertura: os do clube dizem o estabelecimento; o primeiro outro, válido, é da contratada.
        $clubes = [];

        foreach ($establishments as $chave => $e) {
            $clubes[preg_replace('/\D/', '', (string) ($e['cnpj'] ?? ''))] = $chave;
        }

        $estabelecimento = null;
        $docContratada = null;
        $posDoc = null;

        preg_match_all(self::CNPJ, $abertura, $achados, PREG_OFFSET_CAPTURE);

        foreach ($achados[1] as [$bruto, $pos]) {
            $digitos = preg_replace('/\D/', '', $bruto);

            if (isset($clubes[$digitos])) {
                $estabelecimento ??= $clubes[$digitos];
                continue;
            }

            [$valido] = SignatureFieldTypes::parse(['type' => SignatureFieldTypes::CNPJ], $digitos);

            if ($valido !== null && $docContratada === null) {
                $docContratada = $digitos;
                $posDoc = $pos;
            }
        }

        $tipo = 'pj';

        // Sem CNPJ válido: pessoa física, pelo primeiro CPF válido que não é de representante.
        if ($docContratada === null) {
            preg_match_all(self::CPF, $abertura, $cpfs, PREG_OFFSET_CAPTURE);

            foreach ($cpfs[1] as [$bruto, $pos]) {
                $digitos = Cpf::digits($bruto);
                $antes = mb_strtolower(substr($abertura, max(0, $pos - 160), min(160, $pos)));

                if (Cpf::isValid($digitos) && !preg_match('/representad[ao]/u', $antes)) {
                    $docContratada = $digitos;
                    $posDoc = $pos;
                    $tipo = 'pf';
                    break;
                }
            }
        }

        $termoClube = $this->term($abertura, 0, $posDoc ?? strlen($abertura));
        $parte = null;

        if ($docContratada !== null) {
            $trecho = $this->partySegment($abertura, (int) $posDoc);
            $nome = $this->name($trecho);
            $relPos = strpos($trecho, substr($abertura, (int) $posDoc, 8));

            $parte = array_filter([
                'kind' => $tipo,
                'name' => $nome,
                'document' => $docContratada,
                'address' => $this->address($trecho),
                'rep_name' => $tipo === 'pj' ? $this->representative($trecho) : '',
                'rep_cpf' => $tipo === 'pj' ? $this->representativeCpf($trecho, $relPos === false ? 0 : $relPos) : '',
                'email' => $this->email($trecho),
                'phone' => $this->phone($trecho),
                'term' => $this->term($trecho, 0, strlen($trecho)) ?? '',
                'gender' => $tipo === 'pf' && preg_match('/\b(brasileira|casada|solteira|divorciada|vi[uú]va|portadora|inscrita|residente e domiciliada)\b/iu', $trecho) ? 'f' : '',
            ], fn($v) => $v !== '' && $v !== null);

            $notas[] = 'Achei a contratada na abertura do Word (' . ($parte['name'] ?? 'sem nome') . ', '
                . ($tipo === 'pj' ? 'CNPJ' : 'CPF') . ' conferido). Confira os dados em Partes.';
        } else {
            $notas[] = 'Não achei na abertura do Word um CNPJ ou CPF válido da contratada: preencha em Partes.';
        }

        if ($estabelecimento === null && preg_match('/0005-?40|tabajaras|\bPET\b/iu', $abertura)) {
            $estabelecimento = 'pet';
        }

        return [
            'establishment' => $estabelecimento !== null && isset($establishments[$estabelecimento]) ? $estabelecimento : null,
            'contractor_term' => $termoClube,
            'party' => $parte,
            'witnesses' => $this->witnesses($fecho),
            'notes' => $notas,
        ];
    }

    /** O pedaço da abertura que fala da contratada: entre os ";" / "de outro lado" em volta do documento. */
    private function partySegment(string $texto, int $pos): string
    {
        $antes = substr($texto, 0, $pos);
        $depois = substr($texto, $pos);

        $inicio = 0;

        if (preg_match_all('/\be,?\s+de\s+outr[oa](?:\s+(?:lado|parte))?\b,?|\bde\s+outro\s+lado\b,?|;|\bde\s+um\s+lado\b,?/iu', $antes, $m, PREG_OFFSET_CAPTURE)) {
            $ultimo = end($m[0]);
            $inicio = $ultimo[1] + strlen($ultimo[0]);
        }

        $fim = strlen($depois);

        if (preg_match('/;|\bde outro lado\b|\bt[eê]m entre si\b|\bresolvem\b|\bcelebram\b/iu', $depois, $m2, PREG_OFFSET_CAPTURE)) {
            $fim = $m2[0][1];
        }

        return trim(substr($antes, $inicio) . substr($depois, 0, $fim), " ,;\t");
    }

    private function name(string $trecho): string
    {
        $t = (string) preg_replace('/^\s*(e\s*,?\s*)?(de outro lado\s*,?\s*)?(como\s+)?(a\s+|o\s+)?/iu', '', $trecho);
        $nome = trim((string) preg_split('/,|\s+(pessoa jur[ií]dica|inscrit[ao]|com sede|portador[a]?|brasileir[ao]|CNPJ|CPF)\b/iu', $t)[0]);

        return mb_substr(trim($nome, " .:-–—\"'“”"), 0, 200);
    }

    private function address(string $trecho): string
    {
        if (preg_match('/\b(?:com\s+sede|sediad[ao]|estabelecid[ao]|residente\s+e\s+domiciliad[ao]|domiciliad[ao]|situad[ao]|localizad[ao]|com\s+endere[cç]o)\s*(?:na|no|em|à|a)?\s*:?\s*(?<e>.+?)(?=,?\s*(?:neste\s+ato|inscrit[ao]|portador|doravante|representad|devidamente|CNPJ|CPF|e-?mail|telefone)\b|;|$)/iu', $trecho, $m)) {
            return mb_substr(trim($m['e'], " ,.;"), 0, 300);
        }

        return '';
    }

    private function representative(string $trecho): string
    {
        if (preg_match('/representad[ao]\s+(?:neste\s+ato\s+)?(?:legalmente\s+)?(?:por\s+)?(?:seu|sua|seus)?\s*(?:(?:s[óo]ci[oa](?:[\s\-]+(?:administrador[a]?|gerente|propriet[aá]ri[oa]))?|diretor[a]?(?:[\s\-]+\w+)?|procurador[a]?|administrador[a]?|propriet[aá]ri[oa]|titular|representante\s+legal)\s*,?\s*)?(?:(?:o|a)\s+)?(?:sr\.?a?|sra\.?|senhor[a]?)?\s*(?<n>\p{Lu}[\p{L}\'\.]+(?:\s+(?:d[aeo]s?|e)?\s*\p{Lu}[\p{L}\'\.]+){1,7})/u', $trecho, $m)) {
            return mb_substr(trim($m['n'], ' ,.'), 0, 200);
        }

        return '';
    }

    private function representativeCpf(string $trecho, int $posDocumento): string
    {
        preg_match_all(self::CPF, $trecho, $cpfs, PREG_OFFSET_CAPTURE);

        foreach ($cpfs[1] as [$bruto, $pos]) {
            $digitos = Cpf::digits($bruto);

            if ($pos !== $posDocumento && Cpf::isValid($digitos)) {
                return $digitos;
            }
        }

        return '';
    }

    private function email(string $trecho): string
    {
        return preg_match('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/u', $trecho, $m) ? mb_strtolower($m[0]) : '';
    }

    private function phone(string $trecho): string
    {
        if (!preg_match('/(?:telefone|tel\.?|celular|whatsapp|contato)[^\d(]{0,12}(?<f>\(?\d{2}\)?\s?9?\d{4}[\s\-]?\d{4})/iu', $trecho, $m)) {
            return '';
        }

        $digitos = strlen((string) preg_replace('/\D/', '', $m['f']));

        return $digitos >= 10 && $digitos <= 11 ? trim($m['f']) : '';
    }

    /** "doravante (simplesmente) denominada CONTRATADA" → CONTRATADA. */
    private function term(string $texto, int $de, int $ate): ?string
    {
        $pedaco = substr($texto, $de, max(0, $ate - $de));

        if (preg_match('/(?:doravante|simplesmente|aqui)\s+(?:simplesmente\s+)?(?:denominad[ao]s?|designad[ao]s?|chamad[ao]s?)?\s*(?:como\s+|de\s+)?["“\']?(?<t>\p{Lu}{4,}(?:\s+\p{Lu}{2,})?)["”\']?/u', $pedaco, $m)) {
            return mb_substr(trim($m['t']), 0, 40);
        }

        return null;
    }

    /**
     * As testemunhas do fecho: "Nome: …" / linha com nome seguida do CPF.
     *
     * @return array<int, array{name: string, cpf: string}>
     */
    private function witnesses(string $fecho): array
    {
        $pos = preg_match('/testemunhas?/iu', $fecho, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null;

        if ($pos === null) {
            return [];
        }

        $trecho = substr($fecho, $pos);
        $linhas = preg_split('/\n|\s{3,}|(?=\b\d\s*[\).-]\s*_)/u', $trecho) ?: [];
        $saida = [];
        $nomePendente = null;

        foreach ($linhas as $linha) {
            $linha = trim((string) preg_replace('/_+/u', ' ', $linha));

            if ($linha === '' || preg_match('/^testemunhas?\s*:?$/iu', $linha)) {
                continue;
            }

            if (preg_match('/^(?:\d\s*[\).\-]\s*)?nome\s*:?\s*(?<n>.+)$/iu', $linha, $mn)) {
                $nomePendente = trim($mn['n']);
                continue;
            }

            if (preg_match(self::CPF, $linha, $mc)) {
                $cpf = Cpf::digits($mc[1]);
                $semCpf = trim((string) preg_replace(['/CPF\s*(n[º°o]\.?)?\s*:?/iu', self::CPF], '', $linha), " :,-");
                $nome = $nomePendente ?? ($semCpf !== '' && preg_match('/\p{L}{3,}/u', $semCpf) ? $semCpf : null);

                if ($nome !== null || Cpf::isValid($cpf)) {
                    $saida[] = ['name' => mb_substr((string) $nome, 0, 200), 'cpf' => Cpf::isValid($cpf) ? $cpf : ''];
                }

                $nomePendente = null;
                continue;
            }

            if (preg_match('/^\p{Lu}[\p{L}\'\.]+(?:\s+(?:d[aeo]s?|e)?\s*\p{Lu}[\p{L}\'\.]+){1,7}$/u', $linha)) {
                if ($nomePendente !== null) {
                    $saida[] = ['name' => mb_substr($nomePendente, 0, 200), 'cpf' => ''];
                }

                $nomePendente = $linha;
            }
        }

        if ($nomePendente !== null) {
            $saida[] = ['name' => mb_substr($nomePendente, 0, 200), 'cpf' => ''];
        }

        return array_slice($saida, 0, 4);
    }
}
