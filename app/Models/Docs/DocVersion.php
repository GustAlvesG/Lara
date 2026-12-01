<?php

namespace App\Models\Docs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma versão de uma documentação: cada salvamento cria uma, nada é
 * sobrescrito. `source` é o que a pessoa escreveu (no `format` escolhido) e
 * reabre no editor; `html` é o resultado limpo pelo DocContent, que a tela de
 * leitura mostra. "Tornar versão atual" copia uma antiga para uma nova
 * (`restored_from_id`).
 */
class DocVersion extends Model
{
    public const UPDATED_AT = null;

    public const FORMAT_VISUAL = 'visual';
    public const FORMAT_MARKDOWN = 'markdown';
    public const FORMAT_HTML = 'html';

    public const FORMATS = [
        self::FORMAT_VISUAL => 'Editor visual',
        self::FORMAT_MARKDOWN => 'Markdown',
        self::FORMAT_HTML => 'HTML',
    ];

    protected $fillable = [
        'doc_id', 'number', 'title', 'summary', 'format', 'source', 'html',
        'note', 'minor', 'restored_from_id', 'created_by', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'minor' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function doc()
    {
        return $this->belongsTo(Doc::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restoredFrom()
    {
        return $this->belongsTo(self::class, 'restored_from_id');
    }

    public function formatLabel(): string
    {
        return self::FORMATS[$this->format] ?? $this->format;
    }
}
