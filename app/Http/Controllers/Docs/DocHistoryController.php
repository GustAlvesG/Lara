<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\Docs\Doc;
use App\Models\Docs\DocVersion;
use App\Services\Docs\DocContent;
use App\Services\Docs\DocDiff;
use App\Services\Docs\DocLinkResolver;
use App\Services\Docs\DocWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Histórico de uma documentação: as versões (quem salvou, quando, a nota), a
 * leitura de uma versão antiga, a comparação entre duas e o "Tornar versão
 * atual". Quem lê a documentação vê o histórico; restaurar é de quem edita.
 */
class DocHistoryController extends Controller
{
    public function index(Request $request, Doc $doc): View
    {
        abort_unless($doc->isReadableBy($request->user()), 404);

        return view('docs.history', [
            'doc' => $doc,
            'versions' => $doc->versions()->with('creator:id,name', 'restoredFrom:id,number')->paginate(30),
            'canEdit' => $doc->isEditableBy($request->user()),
            // Anexos postos e tirados (os tirados só quem edita ainda baixa).
            'attachments' => $doc->attachments()->withTrashed()->with('uploader:id,name', 'remover:id,name')->get(),
        ]);
    }

    public function show(Request $request, Doc $doc, int $number, DocContent $content, DocLinkResolver $links): View
    {
        abort_unless($doc->isReadableBy($request->user()), 404);

        $version = $this->version($doc, $number);

        return view('docs.version', [
            'doc' => $doc,
            'version' => $version,
            'html' => $links->forViewer($version->html, $request->user()),
            'toc' => $content->toc($version->html),
            'canEdit' => $doc->isEditableBy($request->user()),
        ]);
    }

    public function compare(Request $request, Doc $doc, DocDiff $diff): View
    {
        abort_unless($doc->isReadableBy($request->user()), 404);

        $to = $request->integer('para') ?: (int) $doc->versions_count;
        $from = $request->integer('de') ?: max(1, $to - 1);

        $old = $this->version($doc, min($from, $to));
        $new = $this->version($doc, max($from, $to));
        $lines = $diff->lines($old->source, $new->source);

        return view('docs.compare', [
            'doc' => $doc,
            'old' => $old,
            'new' => $new,
            'lines' => $lines === null ? null : $diff->collapse($lines),
            'changes' => $lines === null ? null : collect($lines)->where('op', '!=', 'same')->countBy('op'),
            'numbers' => $doc->versions()->pluck('number'),
        ]);
    }

    public function restore(Request $request, Doc $doc, int $number, DocWriter $writer): RedirectResponse
    {
        abort_unless($doc->isEditableBy($request->user()), 403);

        $old = $this->version($doc, $number);

        if ($old->id === $doc->current_version_id) {
            return back()->with('warning', 'Esta já é a versão atual.');
        }

        $version = $writer->restore($doc, $old, $request->user());

        return redirect()->route('club-docs.show', $doc)
            ->with('success', 'A versão ' . $old->number . ' virou a versão atual (salva como versão ' . $version->number . '). Nada foi apagado.');
    }

    private function version(Doc $doc, int $number): DocVersion
    {
        return $doc->versions()->with('creator:id,name')->where('number', $number)->firstOrFail();
    }
}
