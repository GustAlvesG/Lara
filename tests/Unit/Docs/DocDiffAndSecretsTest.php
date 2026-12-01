<?php

namespace Tests\Unit\Docs;

use App\Services\Docs\DocDiff;
use App\Services\Docs\SecretScanner;
use PHPUnit\Framework\TestCase;

/**
 * As duas peças sem banco do módulo Docs: a comparação linha a linha do
 * histórico e o aviso de senha ao salvar.
 */
class DocDiffAndSecretsTest extends TestCase
{
    public function test_diff_marca_linhas_novas_e_tiradas(): void
    {
        $lines = (new DocDiff())->lines("a\nb\nc\nd", "a\nB\nc\nd\ne");

        $this->assertSame(
            [['same', 'a'], ['del', 'b'], ['add', 'B'], ['same', 'c'], ['same', 'd'], ['add', 'e']],
            array_map(fn ($l) => [$l['op'], $l['text']], $lines),
        );
        $this->assertSame([2, null], [$lines[1]['old'], $lines[1]['new']]);
        $this->assertSame([null, 2], [$lines[2]['old'], $lines[2]['new']]);
    }

    public function test_diff_resume_trechos_iguais_longos(): void
    {
        $old = implode("\n", range(1, 30));
        $new = str_replace("\n15\n", "\nquinze\n", $old);

        $collapsed = (new DocDiff())->collapse((new DocDiff())->lines($old, $new));

        $this->assertSame('skip', $collapsed[0]['op']);
        $this->assertSame('11', $collapsed[0]['text']);
        $this->assertContains('quinze', array_column($collapsed, 'text'));
        $this->assertSame('skip', end($collapsed)['op']);
    }

    public function test_diff_grande_demais_devolve_null(): void
    {
        $old = implode("\n", array_map(fn ($i) => 'a' . $i, range(1, 1000)));
        $new = implode("\n", array_map(fn ($i) => 'b' . $i, range(1, 1000)));

        $this->assertNull((new DocDiff())->lines($old, $new));
    }

    public function test_aviso_de_senha_e_token_sem_alarme_falso_de_exemplo(): void
    {
        $scanner = new SecretScanner();

        $found = $scanner->scan(implode("\n", [
            "CREATE LOGIN backup_veeam WITH PASSWORD = '********', CHECK_POLICY = ON;",
            '$saida = & $sqlcmd -S $servidor -U $usuario -P $senha',
            'senha: $senha',
            'Senha do Wi-Fi: Clube@2026',
            'Authorization: Bearer abcdefghijklmnopqrstuvwxyz123456',
            'mysql://lara:Segredo123@10.0.0.1/lara',
            '-----BEGIN RSA PRIVATE KEY-----',
        ]));

        $this->assertSame([[ 'senha', 4], ['token', 5], ['URL com senha', 6], ['chave privada', 7]],
            array_map(fn ($f) => [$f['kind'], $f['line']], $found));
        $this->assertArrayNotHasKey('excerpt', $found[0]);
    }
}
