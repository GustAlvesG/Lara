<?php

namespace App\Http\Controllers;

use App\Models\Docs\Doc;
use App\Services\DocumentationService;
use Illuminate\Support\Facades\Schema;

/**
 * A antiga tela "Documentação" (menu da conta), que lia os .md de docs/.
 *
 * Desde 01/12/2026 esses arquivos vivem no módulo Docs (docs:sync-repo): os
 * guias para todos, o resto só para a TI. Esta tela passou a ser só um
 * redirecionamento — `/docs/guias/ingressos#secao` cai na documentação do
 * Docs (o navegador mantém a âncora), e é lá que a régua do setor vale. Os
 * links que o HAL manda para os guias continuam funcionando.
 *
 * Antes da primeira sincronização (ou num banco sem as tabelas do Docs, como
 * em parte dos testes), mostra o arquivo como antes.
 */
class DocumentationController extends Controller
{
    public function __construct(private DocumentationService $documentation) {}

    public function index()
    {
        if ($this->synced()) {
            return redirect()->route('club-docs.index');
        }

        return redirect()->route('docs.show', 'README');
    }

    public function show(string $slug = 'README')
    {
        $path = $this->documentation->resolve($slug);

        abort_if($path === null, 404);

        $source = 'docs/' . str_replace('\\', '/', ltrim(substr($path, strlen((string) realpath($this->documentation->base()))), '/\\'));

        if ($this->synced()) {
            $doc = Doc::withTrashed()->where('source_path', $source)->first();

            if ($doc && ! $doc->trashed()) {
                return redirect()->route('club-docs.show', $doc);
            }

            // Excluída no Docs, ou arquivo que o Docs não traz (resumo-modulos,
            // prompts…): o leitor antigo abria para qualquer um pelo endereço.
            // Agora só para quem gerencia as documentações.
            abort_unless($doc === null && Doc::canManageAll(request()->user()), 404);
        }

        return view('documentation.show', [
            'tree' => $this->documentation->tree(),
            'html' => $this->documentation->render($path),
            'title' => $this->documentation->title($path),
            'currentSlug' => preg_replace('/\.md$/i', '', $slug),
        ]);
    }

    private function synced(): bool
    {
        return Schema::hasTable('docs')
            && Schema::hasColumn('docs', 'source_path')
            && Doc::whereNotNull('source_path')->exists();
    }
}
