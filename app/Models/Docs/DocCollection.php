<?php

namespace App\Models\Docs;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Conjunto de documentações sobre um assunto ("Backups", "Infraestrutura"),
 * em ordem. O conjunto não tem setor próprio: cada pessoa vê só as
 * documentações dele que ela lê, e o conjunto sem nenhuma some da lista dela.
 */
class DocCollection extends Model
{
    use SoftDeletes;

    protected $fillable = ['slug', 'title', 'description', 'source_key', 'source_seen', 'package_key', 'created_by'];

    protected function casts(): array
    {
        return ['source_seen' => 'array'];
    }

    /**
     * Conjunto criado pelo `docs:sync-repo` para uma pasta de docs/. Edita-se
     * como qualquer outro; o deploy só acrescenta, no fim, os arquivos novos.
     */
    public function isFromRepository(): bool
    {
        return $this->source_key !== null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function docs()
    {
        return $this->belongsToMany(Doc::class, 'doc_collection_items')
            ->withPivot('position')
            ->orderBy('doc_collection_items.position');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title) ?: 'conjunto', 150, '');
        $slug = $base;
        $n = 2;

        while (self::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}
