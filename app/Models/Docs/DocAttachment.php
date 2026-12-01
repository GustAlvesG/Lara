<?php

namespace App\Models\Docs;

use App\Models\User;
use App\Services\Docs\DocFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Arquivo anexo a uma documentação. Quem lê a documentação baixa; quem a
 * edita põe e tira. Tirar é soft delete (o arquivo continua no FTP e no
 * histórico, onde quem edita ainda o baixa). O arquivo mora no FTP (disco
 * `docs_ftp`, DocFiles), nunca no servidor do Lara. Ver DocAttachmentController.
 */
class DocAttachment extends Model
{
    use SoftDeletes;

    /** Disco do FTP (config/filesystems.php), o mesmo das imagens. */
    public const DISK = DocFiles::DISK;

    public const MAX_KB = 20480;

    public const MAX_PER_DOC = 30;

    /**
     * Extensões aceitas. Fora de propósito: cofre de senhas (.kdbx), chaves e
     * certificados (.pem, .key, .pfx, .p12, .ppk), .env, executáveis e HTML/SVG
     * (abririam como página do Lara).
     */
    public const EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf',
        'txt', 'csv', 'md', 'log', 'json', 'xml', 'yaml', 'yml', 'ini', 'conf', 'cfg',
        'sql', 'sh', 'ps1', 'bat', 'cmd', 'py', 'ino',
        'png', 'jpg', 'jpeg', 'gif', 'webp',
        'zip', '7z', 'rar', 'gz', 'tar',
        'drawio', 'vsdx',
    ];

    /** Texto puro: passa pelo SecretScanner ao subir. */
    public const TEXT_EXTENSIONS = [
        'txt', 'csv', 'md', 'log', 'json', 'xml', 'yaml', 'yml', 'ini', 'conf', 'cfg',
        'sql', 'sh', 'ps1', 'bat', 'cmd', 'py', 'ino', 'drawio',
    ];

    /** Abrem no navegador; o resto sempre baixa. */
    private const INLINE = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    protected $fillable = ['doc_id', 'name', 'path', 'mime', 'size', 'uploaded_by', 'removed_by'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function doc()
    {
        return $this->belongsTo(Doc::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'removed_by');
    }

    /** Pasta dos anexos no FTP, um nível por documentação. */
    public static function folderFor(int $docId): string
    {
        return DocFiles::attachmentsFolder($docId);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }

    /** Tipo para abrir no navegador (PDF e imagem), ou null = baixar. */
    public function inlineMime(): ?string
    {
        return self::INLINE[$this->extension()] ?? null;
    }

    public function humanSize(): string
    {
        $size = (int) $this->size;

        return match (true) {
            $size >= 1048576 => number_format($size / 1048576, 1, ',', '.') . ' MB',
            $size >= 1024 => number_format($size / 1024, 0, ',', '.') . ' KB',
            default => $size . ' B',
        };
    }
}
