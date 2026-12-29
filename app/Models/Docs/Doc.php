<?php

namespace App\Models\Docs;

use App\Authorization\Permissions as P;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Uma documentação do módulo Docs. O conteúdo mora em `doc_versions` (uma
 * linha por salvamento); aqui ficam a régua de acesso e a cópia do título,
 * do resumo e do texto puro da versão vigente, para a lista e a busca.
 *
 * Régua (docs/funcionalidades/docs.md):
 *   - ler: geral = todo mundo logado; de setores = quem está num deles.
 *     Rascunho só para quem pode editá-lo. `documentacoes.gerenciar` lê tudo.
 *   - editar: `documentacoes.editar` + estar no público da documentação
 *     (geral ou um dos seus setores); `documentacoes.gerenciar` edita tudo.
 *   - documentação do repositório (`source_path`, os .md de docs/ trazidos
 *     pelo `docs:sync-repo`): ninguém edita, arquiva ou exclui pela tela —
 *     muda-se o arquivo, e o deploy atualiza.
 */
class Doc extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_PUBLISHED => 'Publicada',
        self::STATUS_ARCHIVED => 'Arquivada',
    ];

    public const VISIBILITY_GENERAL = 'general';
    public const VISIBILITY_SECTORS = 'sectors';

    public const RESERVED_SLUGS = ['nova', 'conjuntos', 'previa', 'imagens', 'buscar-links', 'importar'];

    protected $fillable = [
        'slug', 'title', 'summary', 'search_text', 'status', 'visibility',
        'current_version_id', 'major_version_id', 'versions_count', 'legacy_id', 'source_path', 'package_key',
        'created_by', 'updated_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    // --- relações ---

    public function versions()
    {
        return $this->hasMany(DocVersion::class)->orderByDesc('number');
    }

    public function currentVersion()
    {
        return $this->belongsTo(DocVersion::class, 'current_version_id');
    }

    /** Anexos atuais (os tirados ficam com `withTrashed`, para o histórico). */
    public function attachments()
    {
        return $this->hasMany(DocAttachment::class)->orderBy('created_at')->orderBy('id');
    }

    public function sectors()
    {
        return $this->belongsToMany(Sector::class, 'doc_sector');
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'doc_tag')->orderBy('name');
    }

    public function collections()
    {
        return $this->belongsToMany(DocCollection::class, 'doc_collection_items')->withPivot('position');
    }

    public function reads()
    {
        return $this->hasMany(DocRead::class);
    }

    /** As documentações que esta cita. */
    public function linksTo()
    {
        return $this->belongsToMany(self::class, 'doc_links', 'from_doc_id', 'to_doc_id');
    }

    /** As documentações que citam esta. */
    public function citedBy()
    {
        return $this->belongsToMany(self::class, 'doc_links', 'to_doc_id', 'from_doc_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // --- régua de acesso ---

    public static function canManageAll(?User $user): bool
    {
        return $user !== null && $user->can(P::DOCUMENTACOES_GERENCIAR);
    }

    public static function canWrite(?User $user): bool
    {
        return $user !== null && ($user->can(P::DOCUMENTACOES_EDITAR) || self::canManageAll($user));
    }

    /** @return list<int> */
    public static function sectorIdsOf(User $user): array
    {
        return $user->sectors->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** A documentação é dirigida a esta pessoa (geral ou um setor dela)? */
    public function isAddressedTo(User $user): bool
    {
        if ($this->visibility === self::VISIBILITY_GENERAL) {
            return true;
        }

        $mine = self::sectorIdsOf($user);

        return $this->sectors->pluck('id')->map(fn ($id) => (int) $id)->intersect($mine)->isNotEmpty();
    }

    public function isReadableBy(?User $user): bool
    {
        if ($user === null || $this->trashed()) {
            return false;
        }

        if (self::canManageAll($user)) {
            return true;
        }

        if ($this->status === self::STATUS_DRAFT) {
            return $this->isEditableBy($user);
        }

        return $this->isAddressedTo($user);
    }

    public function isEditableBy(?User $user): bool
    {
        if ($user === null || $this->trashed() || $this->isFromRepository()) {
            return false;
        }

        if (self::canManageAll($user)) {
            return true;
        }

        return $user->can(P::DOCUMENTACOES_EDITAR) && $this->isAddressedTo($user);
    }

    /**
     * O que a pessoa lê. Mesma régua de isReadableBy(), em SQL. Também é a
     * régua da busca do HAL (IA): a IA só repete o que a pessoa leria na tela.
     */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        if (self::canManageAll($user)) {
            return $query;
        }

        $sectorIds = self::sectorIdsOf($user);
        $canWrite = $user->can(P::DOCUMENTACOES_EDITAR);

        return $query
            ->where(fn (Builder $q) => self::addressedTo($q, $sectorIds))
            ->when(! $canWrite, fn (Builder $q) => $q->where('status', '!=', self::STATUS_DRAFT));
    }

    /** @param list<int> $sectorIds */
    private static function addressedTo(Builder $q, array $sectorIds): Builder
    {
        return $q->where('visibility', self::VISIBILITY_GENERAL)
            ->orWhere(fn (Builder $s) => $s->where('visibility', self::VISIBILITY_SECTORS)
                ->whereHas('sectors', fn (Builder $x) => $x->whereIn('sectors.id', $sectorIds ?: [0])));
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    // --- apoio ---

    /** Vem de um .md do repositório (mantida pelo `docs:sync-repo`). */
    public function isFromRepository(): bool
    {
        return $this->source_path !== null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusPill(): string
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => 'ok',
            self::STATUS_ARCHIVED => 'off',
            default => 'warn',
        };
    }

    public function audienceLabel(): string
    {
        if ($this->visibility === self::VISIBILITY_GENERAL) {
            return 'Geral';
        }

        return $this->sectors->pluck('name')->sort()->implode(', ') ?: 'Sem setor';
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title) ?: 'documentacao', 150, '');
        // Palavras das rotas fixas do módulo (/documentacoes/nova etc.).
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-doc';
        }
        $slug = $base;
        $n = 2;

        while (self::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}
