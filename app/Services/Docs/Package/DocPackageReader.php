<?php

namespace App\Services\Docs\Package;

use App\Services\Docs\DocFiles;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Lê os arquivos enviados em Docs › Importar pacote: `.md` e imagens soltos,
 * ou um `.zip` com eles. O zip é lido em memória, arquivo a arquivo — nada é
 * extraído para o disco — e com teto de quantidade e de tamanho descompactado
 * (o tamanho declarado no zip não é confiável: lê-se até o teto).
 */
class DocPackageReader
{
    public const MAX_ENTRIES = 300;
    public const MAX_DOC_BYTES = 2_000_000;
    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 60 * 1024 * 1024;

    private int $total = 0;

    /**
     * @param list<UploadedFile> $uploads
     * @return array{docs: array<string, string>, images: array<string, string>, ignored: list<string>}
     *               caminho no pacote => conteúdo
     */
    public function read(array $uploads): array
    {
        $this->total = 0;
        $out = ['docs' => [], 'images' => [], 'ignored' => []];

        foreach ($uploads as $upload) {
            $name = $upload->getClientOriginalName();

            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip') {
                $this->readZip($upload->getRealPath(), $out);
                continue;
            }

            $this->add($name, fn (int $max) => (string) file_get_contents($upload->getRealPath(), false, null, 0, $max), $out);
        }

        if ($out['docs'] === []) {
            throw new DocPackageException('Nenhum arquivo .md encontrado no que você enviou.');
        }

        return $out;
    }

    private function readZip(string $path, array &$out): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new DocPackageException('Não consegui abrir o .zip. Compacte de novo e tente outra vez.');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new DocPackageException('O .zip tem ' . $zip->numFiles . ' arquivos; o máximo é ' . self::MAX_ENTRIES . '. Envie só a pasta das documentações.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_ends_with($name, '/')) {
                    continue;
                }

                $this->add($name, function (int $max) use ($zip, $i, $name) {
                    $stream = $zip->getStreamIndex($i);
                    if ($stream === false) {
                        throw new DocPackageException('Não consegui ler "' . $name . '" no .zip (tem senha?).');
                    }
                    $content = stream_get_contents($stream, $max);
                    fclose($stream);

                    return (string) $content;
                }, $out);
            }
        } finally {
            $zip->close();
        }
    }

    /** @param callable(int): string $contents lê até N bytes */
    private function add(string $name, callable $contents, array &$out): void
    {
        $path = self::normalize($name);
        $base = basename($path);

        // Lixo que o macOS e os editores põem no zip.
        if ($path === '' || str_starts_with($base, '.') || preg_match('#(^|/)(__MACOSX|\.git)/#', $path)) {
            return;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $isDoc = in_array($extension, ['md', 'markdown'], true);

        if (! $isDoc && ! isset(DocFiles::IMAGE_TYPES[$extension])) {
            $out['ignored'][] = $path;

            return;
        }

        $max = $isDoc ? self::MAX_DOC_BYTES : self::MAX_IMAGE_BYTES;
        $content = $contents($max + 1);

        if (strlen($content) > $max) {
            throw new DocPackageException('"' . $path . '" é grande demais: o máximo é ' . ($isDoc ? '2 MB por documentação.' : '5 MB por imagem.'));
        }

        $this->total += strlen($content);
        if ($this->total > self::MAX_TOTAL_BYTES) {
            throw new DocPackageException('O pacote passa de 60 MB. Divida em dois envios.');
        }

        $bucket = $isDoc ? 'docs' : 'images';
        if (isset($out[$bucket][$path])) {
            throw new DocPackageException('O arquivo "' . $path . '" veio duas vezes.');
        }

        $out[$bucket][$path] = $isDoc ? self::utf8($content) : $content;
    }

    /** Resolve `.` e `..` (sem sair da raiz) e troca `\` por `/`. */
    public static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /** Tira o BOM, unifica as quebras de linha e converte o que veio em Windows-1252. */
    private static function utf8(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", preg_replace('/^\x{FEFF}/u', '', $text));
    }
}
