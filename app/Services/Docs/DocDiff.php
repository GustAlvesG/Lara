<?php

namespace App\Services\Docs;

/**
 * Diferença linha a linha entre duas versões de uma documentação (sobre o
 * `source`, o que a pessoa escreveu). LCS clássico, com as linhas iguais do
 * começo e do fim tiradas antes — o caso comum é mexer num trecho só. Acima
 * de MAX_CELLS a tabela não é montada e a tela mostra as duas versões
 * inteiras.
 */
class DocDiff
{
    private const MAX_CELLS = 600_000; // ~775 x 775 linhas mudadas; a tabela é array PHP, cara em memória

    /**
     * @return list<array{op: string, old: ?int, new: ?int, text: string}>|null  null = grande demais
     */
    public function lines(string $old, string $new): ?array
    {
        $a = $this->split($old);
        $b = $this->split($new);

        $prefix = 0;
        while ($prefix < count($a) && $prefix < count($b) && $a[$prefix] === $b[$prefix]) {
            $prefix++;
        }

        $suffix = 0;
        while ($suffix < count($a) - $prefix && $suffix < count($b) - $prefix
            && $a[count($a) - 1 - $suffix] === $b[count($b) - 1 - $suffix]) {
            $suffix++;
        }

        $midA = array_slice($a, $prefix, count($a) - $prefix - $suffix);
        $midB = array_slice($b, $prefix, count($b) - $prefix - $suffix);

        if ((count($midA) + 1) * (count($midB) + 1) > self::MAX_CELLS) {
            return null;
        }

        $out = [];
        for ($i = 0; $i < $prefix; $i++) {
            $out[] = ['op' => 'same', 'old' => $i + 1, 'new' => $i + 1, 'text' => $a[$i]];
        }

        foreach ($this->lcs($midA, $midB) as [$op, $i, $j]) {
            $out[] = [
                'op' => $op,
                'old' => $i === null ? null : $prefix + $i + 1,
                'new' => $j === null ? null : $prefix + $j + 1,
                'text' => $op === 'add' ? $midB[$j] : $midA[$i],
            ];
        }

        for ($k = $suffix; $k > 0; $k--) {
            $out[] = ['op' => 'same', 'old' => count($a) - $k + 1, 'new' => count($b) - $k + 1, 'text' => $a[count($a) - $k]];
        }

        return $out;
    }

    /**
     * Junta linhas iguais longas: mostra 3 de contexto em volta de cada
     * mudança e troca o resto por um marcador "… N linhas iguais".
     *
     * @param list<array{op: string, old: ?int, new: ?int, text: string}> $lines
     * @return list<array{op: string, old: ?int, new: ?int, text: string}>
     */
    public function collapse(array $lines, int $context = 3): array
    {
        $keep = [];
        foreach ($lines as $index => $line) {
            if ($line['op'] !== 'same') {
                for ($k = max(0, $index - $context); $k <= min(count($lines) - 1, $index + $context); $k++) {
                    $keep[$k] = true;
                }
            }
        }

        $out = [];
        $skipped = 0;
        foreach ($lines as $index => $line) {
            if (isset($keep[$index])) {
                if ($skipped) {
                    $out[] = ['op' => 'skip', 'old' => null, 'new' => null, 'text' => (string) $skipped];
                    $skipped = 0;
                }
                $out[] = $line;
            } else {
                $skipped++;
            }
        }

        if ($skipped) {
            $out[] = ['op' => 'skip', 'old' => null, 'new' => null, 'text' => (string) $skipped];
        }

        return $out;
    }

    /** @return list<string> */
    private function split(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return $text === '' ? [] : explode("\n", $text);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{0: string, 1: ?int, 2: ?int}>
     */
    private function lcs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);

        // Tabela de comprimentos, de trás para frente, em linhas compactas.
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $a[$i] === $b[$j]
                    ? $len[$i + 1][$j + 1] + 1
                    : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }

        $ops = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $ops[] = ['same', $i++, $j++];
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $ops[] = ['del', $i++, null];
            } else {
                $ops[] = ['add', null, $j++];
            }
        }
        while ($i < $n) {
            $ops[] = ['del', $i++, null];
        }
        while ($j < $m) {
            $ops[] = ['add', null, $j++];
        }

        return $ops;
    }
}
