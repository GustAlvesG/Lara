<?php

namespace App\Console\Commands;

use App\Services\Docs\DocFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Leva para o FTP as imagens do Docs que foram enviadas antes de 03/12/2026,
 * quando ainda ficavam no servidor do Lara (storage/app/docs/images). O
 * endereço no texto não muda (`/documentacoes/imagens/<nome>`): só o lugar do
 * arquivo. Confere o tamanho no FTP antes de apagar a cópia local.
 *
 * Roda no deploy, depois do `docs:sync-repo`. Sem nada para levar, não faz
 * nada; com o FTP fora, avisa e não derruba o deploy (a tela segue achando a
 * imagem no disco local, e o próximo deploy tenta de novo).
 */
class MoveDocImagesToFtp extends Command
{
    protected $signature = 'docs:images-to-ftp';

    protected $description = 'Move para o FTP as imagens do Docs que ainda estão no servidor do Lara';

    public function handle(): int
    {
        $local = Storage::disk('local');
        $files = array_values(array_filter(
            $local->files(DocFiles::LEGACY_IMAGE_DIR),
            fn (string $path) => (bool) preg_match(DocFiles::IMAGE_NAME, basename($path)),
        ));

        if ($files === []) {
            $this->info('Docs: nenhuma imagem no servidor do Lara para levar ao FTP.');

            return self::SUCCESS;
        }

        $moved = 0;
        try {
            $ftp = DocFiles::disk();

            foreach ($files as $path) {
                $target = DocFiles::imagePath(basename($path));
                $size = $local->size($path);

                if (! $ftp->exists($target) || $ftp->size($target) !== $size) {
                    $stream = $local->readStream($path);
                    try {
                        $ftp->writeStream($target, $stream);
                    } finally {
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }
                }

                if ($ftp->size($target) !== $size) {
                    $this->warn('Docs: ' . basename($path) . ' chegou ao FTP com outro tamanho; a cópia local ficou.');
                    continue;
                }

                $local->delete($path);
                $moved++;
            }
        } catch (Throwable $e) {
            $this->warn(sprintf(
                'Docs: o FTP não respondeu (%s). %d de %d imagens levadas; o resto continua no servidor do Lara e é tentado no próximo deploy.',
                $e->getMessage(), $moved, count($files),
            ));

            return self::SUCCESS;
        }

        $this->info(sprintf('Docs: %d imagem(ns) levadas para o FTP.', $moved));

        return self::SUCCESS;
    }
}
