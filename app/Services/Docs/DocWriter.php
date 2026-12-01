<?php

namespace App\Services\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocVersion;
use App\Models\Sector;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Grava documentações. Todo salvamento cria uma versão nova em
 * `doc_versions` (nada é sobrescrito) e atualiza no `docs` a cópia do título,
 * do resumo e do texto da versão vigente, os setores, as tags e os links.
 */
class DocWriter
{
    public function __construct(
        private DocContent $content,
        private SecretScanner $secrets,
    ) {}

    /**
     * @param array{title: string, summary: ?string, format: string, source: string, status: string,
     *              visibility: string, sector_ids: list<int>, tags: list<string>, note: ?string, minor: bool} $data
     * @return array{doc: Doc, warnings: list<array{kind: string, line: int}>}
     */
    public function save(?Doc $doc, array $data, User $user): array
    {
        $compiled = $this->content->compile($data['format'], $data['source']);

        $doc = DB::transaction(function () use ($doc, $data, $user, $compiled) {
            $doc ??= new Doc([
                'slug' => Doc::uniqueSlug($data['title']),
                'created_by' => $user->id,
            ]);

            $sectorIds = $data['visibility'] === Doc::VISIBILITY_SECTORS
                ? $this->resolveSectors($doc, $data['sector_ids'], $user)
                : [];

            $doc->fill([
                'title' => $data['title'],
                'summary' => $data['summary'],
                'status' => $data['status'],
                'visibility' => $data['visibility'],
                'updated_by' => $user->id,
            ]);

            if ($data['status'] === Doc::STATUS_PUBLISHED && $doc->published_at === null) {
                $doc->published_at = now();
            }

            $doc->save();

            $version = $this->addVersion($doc, [
                'title' => $data['title'],
                'summary' => $data['summary'],
                'format' => $data['format'],
                'source' => $data['source'],
                'note' => $data['note'],
                'minor' => $data['minor'] && $doc->current_version_id !== null,
            ], $compiled, $user->id);

            $doc->sectors()->sync($sectorIds);
            $doc->tags()->sync($this->tagIds($data['tags']));
            $this->syncLinks($doc, $compiled['links']);
            $this->refreshSearchText($doc, $version, $compiled['text']);

            return $doc;
        });

        return [
            'doc' => $doc->fresh(['sectors', 'tags', 'currentVersion']),
            'warnings' => $this->secrets->scan($data['source']),
        ];
    }

    /** "Tornar versão atual": copia a versão antiga para uma nova. */
    public function restore(Doc $doc, DocVersion $old, User $user): DocVersion
    {
        $compiled = $this->content->compile($old->format, $old->source);

        return DB::transaction(function () use ($doc, $old, $user, $compiled) {
            $version = $this->addVersion($doc, [
                'title' => $old->title,
                'summary' => $old->summary,
                'format' => $old->format,
                'source' => $old->source,
                'note' => 'Restaurada da versão ' . $old->number,
                'minor' => false,
                'restored_from_id' => $old->id,
            ], $compiled, $user->id);

            $doc->update(['updated_by' => $user->id]);
            $this->syncLinks($doc, $compiled['links']);
            $this->refreshSearchText($doc, $version, $compiled['text']);

            return $version;
        });
    }

    /**
     * Setores que a documentação fica tendo. Quem gerencia escolhe qualquer
     * um. Quem só edita escolhe entre os próprios setores — e os setores que
     * já estavam na documentação e não são dele ficam como estavam (não pode
     * tirar a documentação de um setor do qual não faz parte).
     *
     * @param list<int> $chosen
     * @return list<int>
     */
    public function resolveSectors(Doc $doc, array $chosen, User $user): array
    {
        $valid = Sector::whereIn('id', $chosen ?: [0])->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (Doc::canManageAll($user)) {
            return array_values(array_unique($valid));
        }

        $own = Doc::sectorIdsOf($user);
        $kept = $doc->exists
            ? $doc->sectors()->pluck('sectors.id')->map(fn ($id) => (int) $id)->diff($own)->all()
            : [];

        return array_values(array_unique(array_merge($kept, array_intersect($valid, $own))));
    }

    /**
     * Grava uma documentação do repositório (RepositoryDocsSync), sem pessoa:
     * versão nova só quando o texto, o título ou o resumo mudaram; setores e
     * tags sempre acompanham o arquivo.
     *
     * @param array{title: string, summary: ?string, source: string, visibility: string, tags: list<string>, note: string} $data
     * @param list<int> $sectorIds
     * @return bool se criou versão
     */
    public function saveFromRepository(Doc $doc, array $data, array $sectorIds): bool
    {
        $compiled = $this->content->compile(DocVersion::FORMAT_MARKDOWN, $data['source'], false);

        return DB::transaction(function () use ($doc, $data, $sectorIds, $compiled) {
            $current = $doc->current_version_id ? DocVersion::find($doc->current_version_id) : null;
            $changed = $current === null
                || $current->source !== $data['source']
                || $current->title !== $data['title']
                || $current->summary !== $data['summary']
                || $current->html !== $compiled['html'];

            $doc->forceFill([
                'status' => Doc::STATUS_PUBLISHED,
                'visibility' => $data['visibility'],
                'published_at' => $doc->published_at ?? now(),
            ])->save();

            if ($changed) {
                $this->addVersion($doc, [
                    'title' => $data['title'],
                    'summary' => $data['summary'],
                    'format' => DocVersion::FORMAT_MARKDOWN,
                    'source' => $data['source'],
                    'note' => $current === null ? 'Trazida do repositório' : $data['note'],
                    'minor' => false,
                ], $compiled, null);
            }

            $doc->sectors()->sync($sectorIds);
            $doc->tags()->sync($this->tagIds($data['tags']));
            $this->syncLinks($doc, $compiled['links']);
            $this->refreshSearchText($doc, $current && ! $changed ? $current : $doc->currentVersion()->first(), $compiled['text']);

            return $changed;
        });
    }

    /**
     * Grava a documentação trazida do site antigo (LegacyDocsImport): a
     * primeira versão com o autor e a data de lá, sem passar pela régua de
     * setores de quem roda o comando (a importação decide os setores).
     *
     * @param array{title: string, summary: ?string, source: string, tags: list<string>, note: string} $data
     * @param list<int> $sectorIds
     * @return list<array{kind: string, line: int}> avisos de senha no texto
     */
    public function saveImported(Doc $doc, array $data, array $sectorIds, ?int $userId, CarbonInterface $at): array
    {
        $compiled = $this->content->compile(DocVersion::FORMAT_MARKDOWN, $data['source']);

        DB::transaction(function () use ($doc, $data, $sectorIds, $userId, $at, $compiled) {
            $version = $this->addVersion($doc, [
                'title' => $data['title'],
                'summary' => $data['summary'],
                'format' => DocVersion::FORMAT_MARKDOWN,
                'source' => $data['source'],
                'note' => $data['note'],
                'minor' => false,
            ], $compiled, $userId, $at);

            $doc->sectors()->sync($sectorIds);
            $doc->tags()->sync($this->tagIds($data['tags']));
            $this->syncLinks($doc, $compiled['links']);
            $this->refreshSearchText($doc, $version, $compiled['text']);
        });

        return $this->secrets->scan($data['source']);
    }

    private function addVersion(Doc $doc, array $attributes, array $compiled, ?int $userId, ?CarbonInterface $at = null): DocVersion
    {
        $number = (int) $doc->versions()->max('number') + 1;

        $version = DocVersion::create($attributes + [
            'doc_id' => $doc->id,
            'number' => $number,
            'html' => $compiled['html'],
            'created_by' => $userId,
            'created_at' => $at ?? now(),
        ]);

        $doc->forceFill([
            'title' => $version->title,
            'summary' => $version->summary,
            'current_version_id' => $version->id,
            'versions_count' => $number,
            'major_version_id' => $version->minor ? ($doc->major_version_id ?? $version->id) : $version->id,
        ])->save();

        return $version;
    }

    /** @param list<string> $names */
    private function tagIds(array $names): array
    {
        $ids = [];

        foreach ($names as $name) {
            $name = mb_substr(Tag::normalize($name), 0, 50);
            if ($name !== '') {
                $ids[] = Tag::firstOrCreate(['name' => $name])->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @param list<int> $ids */
    private function syncLinks(Doc $doc, array $ids): void
    {
        $ids = array_values(array_diff($ids, [$doc->id]));
        $existing = Doc::withTrashed()->whereIn('id', $ids ?: [0])->pluck('id')->all();

        $doc->linksTo()->sync($existing);
    }

    private function refreshSearchText(Doc $doc, DocVersion $version, string $text): void
    {
        $tags = $doc->tags()->pluck('name')->implode(' ');

        $doc->forceFill(['search_text' => trim($version->title . ' ' . $version->summary . ' ' . $tags . ' ' . $text)])->save();
    }
}
