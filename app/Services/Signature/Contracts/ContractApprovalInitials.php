<?php

namespace App\Services\Signature\Contracts;

use App\Exceptions\ContractException;
use App\Models\SignatureContract;
use App\Support\PngTrimmer;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * O visto (rubrica) da Gerência na aprovação do contrato (pedido do usuário,
 * 04/11/2026). Obrigatório para aprovar, no computador e no tablet.
 *
 * Desde 11/12/2026 o visto NÃO é mais desenhado: cada gerente envia uma vez
 * o PNG do próprio visto ("Meu visto", em Contratos) e o Lara usa esse
 * arquivo em toda aprovação dele (decisão do usuário). Quem ainda não enviou
 * não aprova. O envio é só no computador, com o login do Lara: o tablet entra
 * só pela matrícula, e trocar o visto de alguém por lá seria fácil demais.
 *
 * O arquivo de cada gerente fica num caminho fixo do disco do módulo
 * (`signature/contracts/vistos/usuario-{id}.png`) — sem tabela. Na aprovação
 * ele é COPIADO para a pasta do contrato e vai na versão aprovada
 * (`signature_contract_versions.approval_initials_path`): trocar o visto
 * depois não muda o que já foi aprovado. O documento de assinatura gerado
 * carimba essa cópia no pé de TODAS as páginas, na faixa do visto
 * (SignatureDocumentRenderer::stampInitials).
 */
class ContractApprovalInitials
{
    public const DIR = 'signature/contracts/vistos';

    /** O menor visto aceito, em pixels (largura e altura), antes do recorte. */
    private const MIN_SIDE = 20;

    /** O maior: o recorte percorre pixel a pixel. */
    private const MAX_SIDE = 2000;

    public function pathFor(int $userId): string
    {
        return self::DIR . '/usuario-' . $userId . '.png';
    }

    public function has(int $userId): bool
    {
        return $this->disk()->exists($this->pathFor($userId));
    }

    /** O PNG do visto do gerente, ou null. */
    public function bytes(int $userId): ?string
    {
        return $this->has($userId) ? (string) $this->disk()->get($this->pathFor($userId)) : null;
    }

    /** O visto como data URL (o tablet mostra antes de aprovar), ou null. */
    public function dataUrl(int $userId): ?string
    {
        $bytes = $this->bytes($userId);

        return $bytes !== null ? 'data:image/png;base64,' . base64_encode($bytes) : null;
    }

    /** Quando o visto foi enviado (para a tela), ou null. */
    public function updatedAt(int $userId): ?\Illuminate\Support\Carbon
    {
        return $this->has($userId)
            ? \Illuminate\Support\Carbon::createFromTimestamp($this->disk()->lastModified($this->pathFor($userId)))
            : null;
    }

    /**
     * Grava (ou troca) o visto do gerente a partir do PNG enviado. Recorta a
     * margem em branco, como o visto desenhado era recortado ao traço.
     *
     * @throws ContractException
     */
    public function upload(int $userId, UploadedFile $file): void
    {
        $binario = (string) @file_get_contents($file->getRealPath());
        $limite = (int) config('signature.evidence.max_signature_kb', 2048) * 1024;

        if ($binario === '' || !str_starts_with($binario, "\x89PNG\r\n\x1a\n")) {
            throw new ContractException('O visto precisa ser um arquivo PNG.');
        }

        if (strlen($binario) > $limite) {
            throw new ContractException('O PNG do visto passa de ' . intdiv($limite, 1024) . ' KB. Reduza a imagem e envie de novo.');
        }

        $medidas = @getimagesizefromstring($binario);

        if (!$medidas || $medidas[0] < self::MIN_SIDE || $medidas[1] < self::MIN_SIDE
            || $medidas[0] > self::MAX_SIDE || $medidas[1] > self::MAX_SIDE) {
            throw new ContractException('Não foi possível usar este PNG: a imagem precisa ter entre '
                . self::MIN_SIDE . ' e ' . self::MAX_SIDE . ' pixels de lado.');
        }

        $this->disk()->put($this->pathFor($userId), PngTrimmer::trim($binario));
    }

    public function remove(int $userId): void
    {
        $this->disk()->delete($this->pathFor($userId));
    }

    /**
     * A cópia do visto de quem aprova, na pasta do contrato. Devolve o
     * caminho, que vai na versão aprovada e no documento.
     *
     * @throws ContractException quando o gerente ainda não enviou o visto
     */
    public function forApproval(SignatureContract $contract, int $userId): string
    {
        $bytes = $this->bytes($userId);

        if ($bytes === null) {
            throw new ContractException('Você ainda não enviou o seu visto. Envie o PNG em Contratos › Meu visto (no computador) antes de aprovar: ele vai em todas as páginas do contrato.');
        }

        $caminho = 'signature/contracts/' . $contract->id . '/visto-aprovacao-' . Str::uuid() . '.png';

        $this->disk()->put($caminho, $bytes);

        return $caminho;
    }

    /** Apaga a cópia de uma aprovação que não aconteceu. */
    public function discard(?string $path): void
    {
        if ($path) {
            $this->disk()->delete($path);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('signature.disk'));
    }
}
