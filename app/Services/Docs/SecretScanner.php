<?php

namespace App\Services\Docs;

/**
 * Procura no texto de uma documentação algo com cara de senha ou token. Só
 * AVISA ao salvar — não bloqueia: documentação técnica cita "PASSWORD =
 * '********'" e `-P $senha` o tempo todo, e quem escreve decide. A regra da
 * casa é nenhuma senha real em documentação (cofre de senhas).
 */
class SecretScanner
{
    private const PATTERNS = [
        'senha' => '/\b(?:password|passwd|pwd|senha)\b[^:=\n]{0,25}?[:=]\s*["\']?(?!\*{3,})([^\s"\'<>;,]{4,})/i',
        'token' => '/\bBearer\s+([A-Za-z0-9._~+\/=-]{16,})/',
        'chave' => '/\b(?:api[_-]?key|secret|client[_-]?secret|token|stream[_-]?key)\b\s*[:=]\s*["\']?([A-Za-z0-9._~+\/=-]{12,})/i',
        'chave privada' => '/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/',
        'URL com senha' => '#\b[a-z][a-z0-9+.-]*://[^\s:/@]+:([^\s@/]{3,})@#i',
    ];

    /** Valores que são exemplo, não segredo. */
    private const PLACEHOLDERS = ['senha', 'password', 'xxxx', 'xxxxx', 'changeme', 'sua_senha', 'suasenha', 'null', 'true', 'false', '$senha', '$password'];

    /**
     * Devolve só o tipo e a linha — nunca o trecho: o aviso vai para a sessão
     * e a tela, e o segredo não deve ser copiado para mais um lugar.
     *
     * @return list<array{kind: string, line: int}>
     */
    public function scan(string $text): array
    {
        $found = [];

        foreach (preg_split('/\R/', $text) as $index => $line) {
            foreach (self::PATTERNS as $kind => $pattern) {
                if (! preg_match($pattern, $line, $m)) {
                    continue;
                }

                $value = $m[1] ?? '';
                if ($value !== '' && (str_starts_with($value, '$') || str_starts_with($value, '{') || in_array(strtolower($value), self::PLACEHOLDERS, true))) {
                    continue;
                }

                $found[] = [
                    'kind' => $kind,
                    'line' => $index + 1,
                ];
                break;
            }

            if (count($found) >= 10) {
                break;
            }
        }

        return $found;
    }
}
