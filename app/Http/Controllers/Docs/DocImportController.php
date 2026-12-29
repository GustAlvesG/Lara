<?php

namespace App\Http\Controllers\Docs;

use App\Http\Controllers\Controller;
use App\Models\Docs\Doc;
use App\Services\Docs\DocFiles;
use App\Services\Docs\Package\DocPackageException;
use App\Services\Docs\Package\DocPackageImporter;
use App\Services\Docs\Package\DocPackageReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use League\Flysystem\FilesystemException;

/**
 * Docs › Importar pacote: os `.md` de um assunto (soltos ou num `.zip`) viram
 * documentações de uma vez, com os links entre elas e o conjunto. Dois passos
 * com os mesmos arquivos: `check` só confere e devolve o que vai acontecer;
 * `store` grava. Entre um e outro os arquivos ficam no navegador, não no
 * servidor. Ver docs/funcionalidades/docs.md, "Importar pacote".
 */
class DocImportController extends Controller
{
    public function __construct(
        private DocPackageReader $reader,
        private DocPackageImporter $importer,
    ) {}

    public function create(Request $request): View
    {
        return view('docs.import', [
            'sectors' => $this->importer->allowedSectors($request->user()),
            'maxFiles' => max(1, (int) ini_get('max_file_uploads')),
            'maxBytes' => $this->maxBytes(),
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $request->validate(['name' => ['nullable', 'string', 'max:200']]);

        return $this->attempt(fn () => response()->json(
            $this->importer->analyze($this->entries($request), $request->user(), $request->input('name')),
        ));
    }

    public function store(Request $request): JsonResponse
    {
        // O plano vai como JSON num campo: em multipart, centenas de campos
        // soltos esbarrariam no max_input_vars.
        $request->merge(['plan' => json_decode((string) $request->input('plan'), true)]);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:200'],
            'plan' => ['required', 'array'],
            'plan.fingerprint' => ['required', 'string', 'size:40'],
            'plan.items' => ['required', 'array', 'max:' . DocPackageReader::MAX_ENTRIES],
            'plan.items.*.action' => ['required', Rule::in(['import', 'skip'])],
            'plan.items.*.title' => ['nullable', 'string', 'max:200'],
            'plan.items.*.summary' => ['nullable', 'string', 'max:500'],
            'plan.items.*.visibility' => ['nullable', Rule::in([Doc::VISIBILITY_GENERAL, Doc::VISIBILITY_SECTORS])],
            'plan.items.*.sector_ids' => ['nullable', 'array'],
            'plan.items.*.sector_ids.*' => ['integer'],
            'plan.items.*.tags' => ['nullable', 'array', 'max:15'],
            'plan.items.*.tags.*' => ['string', 'max:50'],
            'plan.items.*.status' => ['required', Rule::in([Doc::STATUS_DRAFT, Doc::STATUS_PUBLISHED])],
            'plan.collection.make' => ['required', 'boolean'],
            'plan.collection.title' => ['nullable', 'string', 'max:200'],
            'plan.collection.description' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'plan.items.*.title' => 'título',
            'plan.items.*.summary' => 'resumo',
            'plan.items.*.tags' => 'tags',
            'plan.items.*.tags.*' => 'tag',
            'plan.collection.title' => 'nome do conjunto',
            'plan.collection.description' => 'descrição do conjunto',
        ]);

        return $this->attempt(function () use ($request, $data) {
            $result = $this->importer->import($this->entries($request), $request->user(), $data['name'] ?? null, [
                'fingerprint' => $data['plan']['fingerprint'],
                'items' => $data['plan']['items'],
                'collection' => $data['plan']['collection'] + ['title' => null, 'description' => null],
            ]);

            $parts = array_filter([
                match ($result['created']) { 0 => null, 1 => '1 documentação criada', default => $result['created'] . ' documentações criadas' },
                match ($result['updated']) { 0 => null, 1 => '1 atualizada', default => $result['updated'] . ' atualizadas' },
            ]);
            $request->session()->flash('success', 'Pacote importado: ' . implode(' e ', $parts) . '.');

            return response()->json(['redirect' => match (true) {
                $result['collection'] !== null => route('club-docs.collections.show', $result['collection']),
                count($result['docs']) === 1 => route('club-docs.show', $result['docs'][0]),
                default => route('club-docs.index'),
            }]);
        });
    }

    private function entries(Request $request): array
    {
        $files = array_values(array_filter((array) $request->file('files', []), fn ($f) => $f instanceof UploadedFile));

        foreach ($files as $file) {
            if (! $file->isValid()) {
                throw new DocPackageException('"' . $file->getClientOriginalName() . '" não chegou inteiro. Tente de novo ou envie um .zip menor.');
            }
        }

        // O PHP descarta em silêncio o que passa do max_file_uploads.
        if (count($files) !== $request->integer('file_count')) {
            throw new DocPackageException('Chegaram ' . count($files) . ' de ' . $request->integer('file_count') . ' arquivos. Junte tudo num .zip e envie o .zip.');
        }

        return $this->reader->read($files);
    }

    private function attempt(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (DocPackageException $e) {
            throw ValidationException::withMessages(['files' => $e->getMessage()]);
        } catch (FilesystemException $e) {
            Log::warning('Docs: imagem do pacote não foi para o FTP', ['erro' => $e->getMessage()]);

            return response()->json(['message' => DocFiles::FTP_DOWN . ' Nada foi importado.'], 503);
        }
    }

    /** O menor entre upload_max_filesize e post_max_size (0 = sem limite). */
    private function maxBytes(): int
    {
        $limits = array_filter(array_map(
            fn (string $key) => ini_parse_quantity((string) ini_get($key)),
            ['upload_max_filesize', 'post_max_size'],
        ));

        return $limits === [] ? 0 : min($limits);
    }
}
