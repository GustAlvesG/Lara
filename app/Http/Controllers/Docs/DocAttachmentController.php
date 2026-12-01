<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\Docs\Doc;
use App\Models\Docs\DocAttachment;
use App\Services\Docs\DocFiles;
use App\Services\Docs\SecretScanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Anexos de uma documentação. Baixar segue a régua de leitura
 * (Doc::isReadableBy, 404 para quem não lê); pôr e tirar, a de edição
 * (Doc::isEditableBy — a do repositório não tem anexos). Tirar não apaga o
 * arquivo: ele fica no histórico, e só quem edita ainda o baixa.
 *
 * Os arquivos ficam no FTP (disco `docs_ftp`, DocFiles), nunca no servidor do
 * Lara, com nome UUID numa pasta por documentação; o Lara repassa o arquivo
 * a quem tem acesso (o FTP não é exposto). PDF e imagem abrem no navegador;
 * o resto sempre baixa (`nosniff`), para nada rodar como página do Lara.
 */
class DocAttachmentController extends Controller
{
    private const FTP_DOWN = DocFiles::FTP_DOWN;

    public function store(Request $request, Doc $doc, SecretScanner $secrets): RedirectResponse
    {
        $user = $request->user();
        abort_unless($doc->isReadableBy($user), 404);
        abort_unless($doc->isEditableBy($user), 403);

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:' . DocAttachment::MAX_KB, 'extensions:' . implode(',', DocAttachment::EXTENSIONS)],
        ], [
            'files.required' => 'Escolha ao menos um arquivo.',
            'files.max' => 'Envie no máximo 10 arquivos por vez.',
            'files.*.max' => 'Cada arquivo pode ter no máximo 20 MB.',
            'files.*.extensions' => 'Esse tipo de arquivo não é aceito. Senhas, chaves e certificados ficam no cofre de senhas, não na documentação.',
        ], ['files' => 'arquivos', 'files.*' => 'arquivo']);

        $files = $request->file('files');
        $current = $doc->attachments()->count();
        if ($current + count($files) > DocAttachment::MAX_PER_DOC) {
            return back()->withErrors(['files' => 'Uma documentação tem no máximo ' . DocAttachment::MAX_PER_DOC . ' anexos (já tem ' . $current . ').']);
        }

        $disk = Storage::disk(DocAttachment::DISK);
        $warnings = [];
        $saved = 0;

        foreach ($files as $file) {
            $name = Str::limit(trim(str_replace(['/', '\\', "\0"], '-', $file->getClientOriginalName())) ?: 'arquivo', 250, '');
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $path = DocAttachment::folderFor($doc->id) . '/' . Str::uuid() . ($extension !== '' ? '.' . $extension : '');

            $stream = fopen($file->getRealPath(), 'rb');
            try {
                $disk->writeStream($path, $stream);
            } catch (Throwable $e) {
                Log::warning('Docs: anexo não foi para o FTP', ['doc_id' => $doc->id, 'erro' => $e->getMessage()]);

                return redirect()->to(route('club-docs.show', $doc) . '#anexos')
                    ->withErrors(['files' => self::FTP_DOWN . ($saved ? ' ' . $saved . ' arquivo(s) já tinham sido anexados.' : ' Nenhum arquivo foi anexado.')]);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            DocAttachment::create([
                'doc_id' => $doc->id,
                'name' => $name,
                'path' => $path,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $user->id,
            ]);
            $saved++;

            // Arquivo de texto com cara de senha: só avisa (tipo e linha), como no texto.
            if (in_array($extension, DocAttachment::TEXT_EXTENSIONS, true) && $file->getSize() <= 2 * 1024 * 1024) {
                foreach ($secrets->scan((string) file_get_contents($file->getRealPath())) as $w) {
                    $warnings[] = ['kind' => $w['kind'] . ' em ' . $name, 'line' => $w['line']];
                }
            }
        }

        return redirect()->to(route('club-docs.show', $doc) . '#anexos')
            ->with('success', $saved === 1 ? 'Anexo adicionado.' : $saved . ' anexos adicionados.')
            ->with('doc_warnings', $warnings ?: null);
    }

    public function download(Request $request, Doc $doc, int $attachment): StreamedResponse
    {
        abort_unless($doc->isReadableBy($request->user()), 404);

        $file = DocAttachment::withTrashed()->where('doc_id', $doc->id)->findOrFail($attachment);
        // Anexo tirado: só quem edita ainda baixa (pelo histórico).
        abort_if($file->trashed() && ! $doc->isEditableBy($request->user()), 404);

        $disk = Storage::disk(DocAttachment::DISK);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=0, no-store'];

        try {
            abort_unless($disk->exists($file->path), 404);

            if ($mime = $file->inlineMime()) {
                return $disk->response($file->path, $file->name, $headers + ['Content-Type' => $mime], 'inline');
            }

            return $disk->download($file->path, $file->name, $headers + ['Content-Type' => 'application/octet-stream']);
        } catch (HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Docs: anexo não veio do FTP', ['attachment_id' => $file->id, 'erro' => $e->getMessage()]);
            abort(503, self::FTP_DOWN);
        }
    }

    public function destroy(Request $request, Doc $doc, int $attachment): RedirectResponse
    {
        abort_unless($doc->isReadableBy($request->user()), 404);
        abort_unless($doc->isEditableBy($request->user()), 403);

        // Só no banco: o arquivo continua no FTP, para o histórico.
        $file = $doc->attachments()->findOrFail($attachment);
        $file->forceFill(['removed_by' => $request->user()->id])->save();
        $file->delete();

        return redirect()->to(route('club-docs.show', $doc) . '#anexos')
            ->with('success', 'Anexo "' . $file->name . '" tirado. Ele continua no histórico.');
    }
}
