<?php

namespace App\Models\Docs;

use Illuminate\Database\Eloquent\Model;

/**
 * O progresso de uma pessoa numa documentação: quanto já rolou (o maior
 * percentual), quando abriu e quando concluiu — e em qual versão, para dizer
 * "Atualizada desde a sua leitura" quando sai uma versão que não é correção
 * pequena. Só a própria pessoa marca; ninguém é obrigado a ler.
 */
class DocRead extends Model
{
    public const STATE_NEW = 'new';
    public const STATE_READING = 'reading';
    public const STATE_DONE = 'done';
    public const STATE_UPDATED = 'updated';

    public const STATES = [
        self::STATE_NEW => 'Não lida',
        self::STATE_READING => 'Lendo',
        self::STATE_DONE => 'Concluída',
        self::STATE_UPDATED => 'Atualizada desde a sua leitura',
    ];

    protected $fillable = ['doc_id', 'user_id', 'percent', 'opened_at', 'completed_at', 'completed_version_id'];

    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'opened_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function doc()
    {
        return $this->belongsTo(Doc::class);
    }

    /** O estado desta leitura diante da documentação (sem leitura = não lida). */
    public static function stateFor(Doc $doc, ?self $read): string
    {
        if ($read === null) {
            return self::STATE_NEW;
        }

        if ($read->completed_at === null) {
            return self::STATE_READING;
        }

        if ($doc->major_version_id && (int) $read->completed_version_id < (int) $doc->major_version_id) {
            return self::STATE_UPDATED;
        }

        return self::STATE_DONE;
    }

    public static function pill(string $state): string
    {
        return match ($state) {
            self::STATE_DONE => 'ok',
            self::STATE_READING => 'info',
            self::STATE_UPDATED => 'warn',
            default => 'off',
        };
    }
}
