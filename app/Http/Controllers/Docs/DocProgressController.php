<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\Docs\Doc;
use App\Models\Docs\DocRead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Progresso de leitura: o percentual rolado (o maior que a pessoa já
 * alcançou), o "Marcar como concluída" e a lista de quem leu (só para quem
 * gerencia). Ninguém é obrigado a ler: é acompanhamento pessoal.
 */
class DocProgressController extends Controller
{
    /** Chamado pela tela enquanto a pessoa rola; nunca diminui. */
    public function progress(Request $request, Doc $doc): Response
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);

        $percent = max(0, min(100, $request->integer('percent')));

        $read = DocRead::firstOrCreate(['doc_id' => $doc->id, 'user_id' => $user->id], ['opened_at' => now(), 'percent' => 0]);
        if ($percent > $read->percent) {
            $read->update(['percent' => $percent]);
        }

        return response()->noContent();
    }

    public function complete(Request $request, Doc $doc): RedirectResponse
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);

        $read = DocRead::firstOrNew(['doc_id' => $doc->id, 'user_id' => $user->id]);
        $read->fill([
            'percent' => 100,
            'opened_at' => $read->opened_at ?? now(),
            'completed_at' => now(),
            'completed_version_id' => $doc->current_version_id,
        ])->save();

        return back()->with('success', 'Leitura concluída.');
    }

    public function reopen(Request $request, Doc $doc): RedirectResponse
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);

        DocRead::where('doc_id', $doc->id)->where('user_id', $user->id)->update(['completed_at' => null, 'completed_version_id' => null]);

        return back()->with('success', 'A documentação voltou para "Lendo".');
    }

    public function readers(Request $request, Doc $doc): View
    {
        $reads = $doc->reads()->orderByDesc('completed_at')->orderByDesc('percent')->get();
        $users = User::whereIn('id', $reads->pluck('user_id')->all() ?: [0])->get(['id', 'name'])->keyBy('id');

        return view('docs.readers', [
            'doc' => $doc,
            'reads' => $reads,
            'users' => $users,
        ]);
    }
}
