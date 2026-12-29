<?php

namespace App\Services\Docs;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Onde moram os arquivos do Docs: no FTP (disco `docs_ftp`,
 * config/filesystems.php), nunca no servidor do Lara — decisão do usuário
 * em 03/12/2026. Duas pastas no FTP:
 *
 * - anexos (`DOCS_FTP_ATTACHMENTS_FOLDER`, padrão `Lara/Docs/anexos`), uma
 *   subpasta por documentação — DocAttachmentController;
 * - imagens do texto (`DOCS_FTP_IMAGES_FOLDER`, padrão `Lara/Docs/imagens`),
 *   botão Imagem do editor e importação do site antigo — o endereço no texto
 *   continua `/documentacoes/imagens/<uuid>.<ext>` (DocController::showImage).
 *
 * As imagens enviadas antes disso ficaram em storage/app/docs/images
 * (LEGACY_IMAGE_DIR): a leitura ainda as acha lá, e o `docs:images-to-ftp`
 * (no deploy) as leva para o FTP.
 */
class DocFiles
{
    public const DISK = 'docs_ftp';

    public const LEGACY_IMAGE_DIR = 'docs/images';

    public const IMAGE_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    /** Nome de imagem válido no endereço (UUID + extensão). */
    public const IMAGE_NAME = '/^[0-9a-f-]{36}\.(png|jpe?g|gif|webp)$/';

    public const FTP_DOWN = 'O servidor de arquivos (FTP) não respondeu. Tente de novo em alguns minutos; se continuar, avise a TI.';

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    public static function attachmentsFolder(int $docId): string
    {
        return self::folder('attachments_folder', 'Lara/Docs/anexos') . '/' . $docId;
    }

    public static function imagePath(string $file): string
    {
        return self::folder('images_folder', 'Lara/Docs/imagens') . '/' . $file;
    }

    /**
     * Grava uma imagem no FTP e devolve o nome (`<uuid>.<ext>`). Falha do FTP
     * vira exceção (o disco tem `throw`).
     *
     * @param string|resource $contents
     */
    public static function storeImage($contents, string $extension): string
    {
        $name = Str::uuid() . '.' . strtolower($extension);

        is_resource($contents)
            ? self::disk()->writeStream(self::imagePath($name), $contents)
            : self::disk()->put(self::imagePath($name), $contents);

        return $name;
    }

    /**
     * Grava com o nome dado (Importar pacote: o nome sai do conteúdo). A
     * imagem que já está lá não sobe de novo.
     */
    public static function storeImageAs(string $name, string $contents): void
    {
        if (! self::disk()->exists(self::imagePath($name))) {
            self::disk()->put(self::imagePath($name), $contents);
        }
    }

    public static function imageUrl(string $file): string
    {
        return route('club-docs.images.show', $file, false);
    }

    private static function folder(string $key, string $default): string
    {
        return trim((string) config('filesystems.disks.' . self::DISK . '.' . $key, $default), '/');
    }
}
