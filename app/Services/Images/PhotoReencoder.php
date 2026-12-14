<?php

namespace App\Services\Images;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Reprocessa em GD a foto enviada por uma pessoa: confere que é mesmo uma
 * imagem, gira pela orientação da câmera (EXIF), reduz e devolve em JPEG.
 * Foto de celular chega com 5–10 MB e sai com algumas centenas de KB. O
 * reprocessamento também descarta o EXIF, que pode trazer GPS.
 *
 * Nasceu na galeria dos espaços sociais (`PlacePhotoService`) e é usado
 * também nas motos elétricas do SIV. Não grava nada: quem chama decide onde.
 * Recusa sai como ValidationException na chave `photos`.
 */
class PhotoReencoder
{
    /** Tamanho máximo do arquivo enviado (KB) — o mesmo que a validação usa. */
    public const MAX_UPLOAD_KB = 15 * 1024;

    /** Acima disso o GD não decodifica com folga de memória. */
    private const MAX_PIXELS = 50_000_000;

    private const ACCEPTED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * Abre a foto, já em pé. `$label` é como ela aparece nas mensagens ("A
     * foto 2 (frente.jpg)"). Quem chama libera com imagedestroy().
     *
     * @throws ValidationException (chave `photos`)
     */
    public function open(UploadedFile $file, string $label): \GdImage
    {
        if (! $file->isValid()) {
            $this->fail("{$label} não chegou inteira. Tente de novo (o limite é de " . (self::MAX_UPLOAD_KB / 1024) . ' MB por foto).');
        }
        if ($file->getSize() > self::MAX_UPLOAD_KB * 1024) {
            $this->fail("{$label} passa de " . (self::MAX_UPLOAD_KB / 1024) . ' MB.');
        }

        $path = $file->getRealPath();
        // O tipo vem dos bytes, não da extensão nem do Content-Type do envio.
        $info = @getimagesize($path);
        if ($info === false || ! in_array($info[2], self::ACCEPTED, true)) {
            $this->fail("{$label} não é uma imagem JPG, PNG ou WEBP.");
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            $this->fail("{$label} tem resolução grande demais (mais de 50 megapixels).");
        }

        $this->ensureMemory();

        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            $this->fail("{$label} está corrompida ou não pôde ser lida.");
        }

        return $info[2] === IMAGETYPE_JPEG ? $this->orient($image, $path) : $image;
    }

    /**
     * JPEG com no máximo `$maxSide` px no lado maior (nunca amplia).
     *
     * @return array{bytes: string, width: int, height: int}
     *
     * @throws ValidationException (chave `photos`)
     */
    public function jpeg(\GdImage $image, int $maxSide, int $quality): array
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        // JPEG não tem transparência: PNG com fundo transparente fica branco.
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imageinterlace($out, true);

        ob_start();
        $ok = imagejpeg($out, null, $quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($out);

        if (! $ok || $bytes === '') {
            $this->fail('Não foi possível processar a foto no servidor.');
        }

        return ['bytes' => $bytes, 'width' => $nw, 'height' => $nh];
    }

    /** Foto de celular deitada no arquivo e "em pé" só pelo EXIF: gira de verdade. */
    private function orient(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    /** Uma foto de 12 MP ocupa ~60 MB descompactada no GD; 128 MB não dá folga. */
    private function ensureMemory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }

        $bytes = (int) $limit;
        $unit = strtolower(substr((string) $limit, -1));
        $bytes *= match ($unit) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };

        if ($bytes < 512 * 1024 ** 2) {
            @ini_set('memory_limit', '512M');
        }
    }

    /** @return never */
    private function fail(string $message): void
    {
        throw ValidationException::withMessages(['photos' => $message]);
    }
}
