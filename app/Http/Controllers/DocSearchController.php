<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchDocRequest;
use App\Models\Docs\Doc;
use App\Services\Docs\DocContent;
use App\Support\KeywordSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Busca por palavra-chave nas documentações do módulo Docs, em nome de um
 * funcionário — consumida pelo HAL (IA).
 *
 * A régua é a da tela (Doc::scopeReadableBy): geral para todos, de setor só
 * para quem está no setor, tudo para quem tem `documentacoes.gerenciar`.
 * Diferente dos avisos, aqui não há conteúdo pessoal: se a pessoa abre a
 * documentação na tela, a IA pode resumi-la para ela. Rascunho nunca entra;
 * arquivada só com `include_archived=1`.
 */
class DocSearchController extends Controller
{
    private const WEIGHTS = [
        'title' => 3,
        'summary' => 2,
        'search_text' => 1,
    ];

    private const TAG_WEIGHT = 2;

    /** Texto devolvido por documentação: o bastante para a IA responder. */
    private const CONTENT_LIMIT = 8000;

    /**
     * GET /api/docs/search?q=frase&user_id=portal_12
     */
    public function index(SearchDocRequest $request, DocContent $content): JsonResponse
    {
        $user = $request->asker();
        $terms = $request->keywords();
        $archived = $request->boolean('include_archived');

        $query = Doc::readableBy($user)
            ->with(['tags:id,name', 'sectors:id,name', 'currentVersion:id,html,number,created_at'])
            ->whereIn('status', $archived ? [Doc::STATUS_PUBLISHED, Doc::STATUS_ARCHIVED] : [Doc::STATUS_PUBLISHED])
            ->where(function (Builder $q) use ($terms) {
                foreach ($terms as $term) {
                    $like = '%' . $term . '%';
                    foreach (array_keys(self::WEIGHTS) as $column) {
                        $q->orWhere($column, 'like', $like);
                    }
                    $q->orWhereHas('tags', fn (Builder $t) => $t->where('name', 'like', $like));
                }
            });

        [$relevanceSql, $relevanceBindings] = KeywordSearch::relevance(
            $terms,
            self::WEIGHTS,
            'SELECT 1 FROM doc_tag dt INNER JOIN tags tg ON tg.id = dt.tag_id WHERE dt.doc_id = docs.id AND tg.name LIKE ?',
            self::TAG_WEIGHT,
        );

        $results = $query
            ->selectRaw("docs.*, ({$relevanceSql}) as relevance", $relevanceBindings)
            ->orderByDesc('relevance')
            ->orderByDesc('updated_at')
            ->limit($request->integer('limit') ?: 8)
            ->get();

        $data = $results->map(function (Doc $doc) use ($content) {
            $html = (string) $doc->currentVersion?->html;
            $text = (string) KeywordSearch::stripHtml($html);

            return [
                'id' => $doc->id,
                'title' => $doc->title,
                'summary' => $doc->summary,
                'content' => mb_strlen($text) > self::CONTENT_LIMIT ? mb_substr($text, 0, self::CONTENT_LIMIT) . ' […]' : $text,
                'truncated' => mb_strlen($text) > self::CONTENT_LIMIT,
                'sections' => array_column($content->toc($html), 'text'),
                'audience' => $doc->visibility === Doc::VISIBILITY_GENERAL ? 'geral' : 'setores',
                'sectors' => $doc->sectors->pluck('name')->values(),
                'tags' => $doc->tags->pluck('name')->values(),
                'archived' => $doc->status === Doc::STATUS_ARCHIVED,
                'version' => $doc->currentVersion?->number,
                'updated_at' => $doc->currentVersion?->created_at?->toIso8601String(),
                'url' => route('club-docs.show', $doc),
                'relevance' => (int) $doc->relevance,
            ];
        });

        return response()->json([
            'keyword' => $request->keyword(),
            'terms' => $terms,
            'user_id' => $user->id,
            'include_archived' => $archived,
            'total' => $data->count(),
            'data' => $data->values(),
        ]);
    }
}
