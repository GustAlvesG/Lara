<?php

namespace App\Services\Signature;

use App\Models\SignatureAuditEvent;
use App\Models\SignatureDocument;
use App\Support\ArchivePath;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Arquiva a cópia do documento assinado no servidor de arquivos (FTP).
 *
 * As pastas são feitas para quem PROCURA um documento sem abrir o sistema —
 * primeiro o tipo, depois a pessoa (ver App\Support\ArchivePath, que é a
 * mesma organização dos contratos de freelancer):
 *
 *     Lara/DocumentosAssinados/
 *       Contrato de Locacao de Espaco para Evento/      ← tipo: o modelo
 *         Maria de Souza/                               ← pessoa: o primeiro signatário
 *           2026-10-03 - Maria de Souza e Joao Pereira - 6W5YTTTJGRCU.pdf
 *       Documentos avulsos/                             ← os enviados prontos, em PDF
 *         Empresa X/
 *           2026-10-03 - Contrato de patrocinio - Empresa X - 8KQ2M4.pdf
 *     Lara/Contratos/                                   ← os do módulo Contratos
 *       EMPRESA X LTDA/                                 ← a contratada, como está no contrato
 *         2026-12-14 - CT-e - 12-26 - Limpeza - 8KQ2M4.pdf
 *
 *  - **Tipo primeiro**: é a pergunta que vem antes ("cadê os contratos de
 *    locação?"). Documento enviado pronto não tem modelo — uma pasta por
 *    título viraria uma pasta por arquivo —, então todos ficam em
 *    "Documentos avulsos", e o título vai no nome do arquivo.
 *  - **Pessoa**: o primeiro signatário, que é de quem o documento trata. Os
 *    demais aparecem no nome do arquivo.
 *  - **Contratos** (14/12/2026, decisão do usuário): o documento do módulo
 *    Contratos tem pasta própria, e a pasta de dentro é a CONTRATADA escrita
 *    no contrato, não quem assina (o primeiro signatário é o presidente).
 *    Em maiúsculas, para a mesma empresa digitada de dois jeitos não virar
 *    duas pastas.
 *  - **No nome do arquivo**, a data da assinatura, quem assinou e o código de
 *    validação. O código é o que torna o nome único e o que liga o arquivo à
 *    página de validação e ao registro no sistema.
 *
 * O arquivo de verdade continua no disco privado do módulo. Aqui vai a CÓPIA
 * — e, por ser cópia, ela é conferida depois de enviada: um PDF truncado numa
 * pasta chamada "DocumentosAssinados" é pior que nenhum.
 *
 * **Cópia parcial dos contratos (11/12/2026, decisão do usuário):** o
 * documento de um contrato vai para o servidor de arquivos já na aprovação
 * da Gerência (o PDF congelado) e o MESMO arquivo é trocado a cada
 * assinatura (`archiveProgress`, o PDF que quem assina lê, com as assinaturas
 * até agora), até o final substituí-lo (`archive`, que reaproveita o
 * caminho). `archive_path` preenchido com `archived_at` nulo = cópia parcial.
 * Documento encerrado sem assinar (cancelado, recusado, expirado) tem a cópia
 * parcial retirada: nesta pasta só fica o que foi ou está sendo assinado.
 */
class SignatureArchiver
{
    public function __construct(private SignatureStateMachine $states)
    {
    }

    public function enabled(): bool
    {
        return (bool) config('signature.archive.enabled', false);
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config('signature.archive.disk'));
    }

    /** A pasta-raiz do arquivo, a partir da pasta inicial da conta FTP. */
    public function root(): string
    {
        return trim((string) config('signature.archive.root', 'Lara/DocumentosAssinados'), '/');
    }

    /** A pasta dos documentos do módulo Contratos, fora da raiz dos demais. */
    public function contractsRoot(): string
    {
        return trim((string) config('signature.archive.contracts_root', 'Lara/Contratos'), '/');
    }

    /**
     * Garante que a pasta-raiz existe e devolve o caminho dela. É o teste de
     * conexão: se isto funciona, host, usuário, senha e permissão de escrita
     * estão certos.
     */
    public function ensureRoot(): string
    {
        $disk = $this->disk();

        if (!$disk->directoryExists($this->root()) && !$disk->makeDirectory($this->root())) {
            throw new RuntimeException('Não foi possível criar a pasta ' . $this->root() . ' no servidor de arquivos.');
        }

        return $this->root();
    }

    /**
     * Onde este documento fica no arquivo.
     *
     * Depende só do documento — a mesma chamada, meses depois, dá o mesmo
     * caminho. É o que deixa o reenvio sobrescrever a própria cópia em vez de
     * criar uma segunda.
     */
    public function pathFor(SignatureDocument $document): string
    {
        $data = $document->finalized_at ?? now();

        if ($document->isContract()) {
            return $this->contractPathFor($document, $data->format('Y-m-d'));
        }

        $nomes = $document->signers()->orderBy('position')->pluck('name');
        $avulso = (bool) $document->template?->single_use;

        return implode('/', [
            $this->root(),
            $avulso
                ? 'Documentos avulsos'
                : (ArchivePath::clean($document->template?->name ?? $document->title, 80) ?: 'Sem modelo'),
            ArchivePath::person($nomes->first()),
            ArchivePath::file([
                $data->format('Y-m-d'),
                // Na pasta dos avulsos o tipo não diz o que o documento é: o título diz.
                $avulso ? ArchivePath::clean($document->title, 60) : null,
                ArchivePath::signers($nomes),
                $document->validation_code ?: ('doc' . $document->id),
            ]),
        ]);
    }

    /**
     * A pasta do documento que veio do módulo Contratos: Lara/Contratos/CONTRATADA.
     * O número e o título do contrato dizem no nome do arquivo o que ele é.
     */
    private function contractPathFor(SignatureDocument $document, string $data): string
    {
        $contrato = $document->originContract ?? $document->contract;

        // Contrato excluído: o título do documento é "número — título —
        // contratada" (ContractDocumentGenerator).
        $partes = explode(' — ', (string) $document->title);
        $contratada = $contrato?->counterpartyName() ?? (count($partes) > 2 ? end($partes) : null);
        $numero = $contrato?->number ?? $partes[0];
        $titulo = $contrato?->title ?? ($partes[1] ?? null);

        return implode('/', [
            $this->contractsRoot(),
            ArchivePath::clean(mb_strtoupper((string) $contratada), 80) ?: 'SEM CONTRATADA',
            ArchivePath::file([
                $data,
                // "CT-e - 12/26": a barra separaria pastas.
                ArchivePath::clean(str_replace('/', '-', (string) $numero), 40),
                ArchivePath::clean($titulo, 60),
                $document->validation_code ?: ('doc' . $document->id),
            ]),
        ]);
    }

    /**
     * Leva para a pasta Lara/Contratos a cópia (parcial ou final) gravada na
     * organização antiga, com o relatório e os anexos que estão ao lado dela.
     * A data do nome continua a que era. Devolve o caminho novo, ou null se
     * não havia o que mover.
     *
     * Pode ser repetida: parou no meio, a próxima continua de onde ficou.
     *
     * @throws RuntimeException quando a cópia não está no servidor de arquivos ou ele recusa
     */
    public function relocateContract(SignatureDocument $document): ?string
    {
        return \Illuminate\Support\Facades\Cache::lock('signature-archive:' . $document->id, 120)->block(60, function () use ($document) {
            $document = $document->fresh();
            $antigo = $document?->archive_path;

            if (!$antigo || !$document->isContract()
                || str_starts_with($antigo, $this->contractsRoot() . '/')) {
                return null;
            }

            $data = preg_match('/^\d{4}-\d{2}-\d{2}/', basename($antigo), $m) === 1
                ? $m[0]
                : ($document->finalized_at ?? now())->format('Y-m-d');
            $novo = $this->contractPathFor($document, $data);
            $disk = $this->disk();

            $baseAntiga = preg_replace('/\.pdf$/', '', $antigo);
            $baseNova = preg_replace('/\.pdf$/', '', $novo);

            // O PDF por último: enquanto ele não sai, a próxima tentativa acha o resto.
            $vizinhos = $disk->directoryExists(dirname($antigo)) ? $disk->files(dirname($antigo)) : [];

            foreach ($vizinhos as $arquivo) {
                if (str_starts_with($arquivo, $baseAntiga . ' - ')) {
                    $this->moveFile($disk, $document, $arquivo, $baseNova . substr($arquivo, strlen($baseAntiga)));
                }
            }

            if ($disk->exists($antigo)) {
                $this->moveFile($disk, $document, $antigo, $novo);
            } elseif (!$disk->exists($novo)) {
                throw new RuntimeException("Documento {$document->id}: a cópia não está em {$antigo}.");
            }

            $document->forceFill(['archive_path' => $novo])->save();

            $this->states->note($document, SignatureAuditEvent::EVENT_ARCHIVE_MOVED, [
                'actor_type' => SignatureAuditEvent::ACTOR_SYSTEM,
                'payload' => ['de' => $antigo, 'caminho' => $novo],
            ]);

            return $novo;
        });
    }

    private function moveFile(Filesystem $disk, SignatureDocument $document, string $de, string $para): void
    {
        if ($disk->exists($para)) {
            throw new RuntimeException("Documento {$document->id}: já existe um arquivo em {$para}.");
        }

        if (!$disk->move($de, $para)) {
            throw new RuntimeException("Documento {$document->id}: o servidor de arquivos não moveu {$de}.");
        }
    }

    /**
     * Envia a cópia, confere e registra.
     *
     * @throws RuntimeException quando o documento não tem PDF final ou a cópia não confere
     */
    public function archive(SignatureDocument $document): SignatureDocument
    {
        // A mesma trava da cópia parcial: a final nunca é sobrescrita por ela.
        return \Illuminate\Support\Facades\Cache::lock('signature-archive:' . $document->id, 120)
            ->block(60, fn() => $this->archiveNow($document));
    }

    private function archiveNow(SignatureDocument $document): SignatureDocument
    {
        if ($document->status !== SignatureDocument::STATUS_FINALIZED || !$document->final_path) {
            throw new RuntimeException("Documento {$document->id} ainda não tem PDF assinado para arquivar.");
        }

        $origem = Storage::disk(config('signature.disk'));

        if (!$origem->exists($document->final_path)) {
            throw new RuntimeException("Documento {$document->id}: o PDF assinado não está no disco do módulo.");
        }

        $bytes = $origem->get($document->final_path);

        // O que sai daqui tem de ser o arquivo do hash gravado — nunca uma
        // versão que mudou no disco depois da finalização.
        if (hash('sha256', $bytes) !== $document->final_sha256) {
            throw new RuntimeException("Documento {$document->id}: o PDF assinado não confere com o hash gravado.");
        }

        // A cópia parcial do contrato (11/12/2026) é substituída no mesmo lugar.
        $destino = $document->archive_path ?: $this->pathFor($document);
        $disk = $this->disk();

        if (!$disk->put($destino, $bytes)) {
            throw new RuntimeException("Documento {$document->id}: o servidor de arquivos recusou a gravação.");
        }

        if ($disk->size($destino) !== strlen($bytes)) {
            throw new RuntimeException("Documento {$document->id}: a cópia no servidor de arquivos ficou incompleta.");
        }

        // Assinado pelo gov.br: o relatório de validação vai junto, ao lado.
        $relatorio = $this->archiveReport($document, $origem, $disk, $destino);

        // Os anexos (identidade, comprovante) também, ao lado.
        $anexos = $this->archiveAttachments($document, $origem, $disk, $destino);

        $document->forceFill(['archive_path' => $destino, 'archived_at' => now()])->save();

        $this->states->note($document, SignatureAuditEvent::EVENT_ARCHIVED, [
            'actor_type' => SignatureAuditEvent::ACTOR_SYSTEM,
            'payload' => ['caminho' => $destino, 'bytes' => strlen($bytes)]
                + ($relatorio ? ['relatorio' => $relatorio] : [])
                + ($anexos ? ['anexos' => count($anexos)] : []),
        ]);

        return $document;
    }

    /**
     * A cópia parcial de um documento em assinatura (contratos, 11/12/2026):
     * grava o PDF com as assinaturas até agora no caminho do documento,
     * substituindo a anterior. Encerrado sem assinar, retira a cópia.
     * Finalizado, não faz nada: a cópia final é do `archive`.
     *
     * Trava por documento: duas assinaturas seguidas não gravam fora de ordem,
     * e a parcial nunca cai por cima da final.
     *
     * @throws RuntimeException quando o servidor de arquivos recusa ou a cópia não confere
     */
    public function archiveProgress(SignatureDocument $document): void
    {
        \Illuminate\Support\Facades\Cache::lock('signature-archive:' . $document->id, 120)->block(60, function () use ($document) {
            $document = $document->fresh(['template', 'signers']);

            if (!$document || $document->archived_at !== null
                || in_array($document->status, [SignatureDocument::STATUS_FINALIZED, SignatureDocument::STATUS_SIGNED], true)) {
                return;
            }

            $encerrado = in_array($document->status, [
                SignatureDocument::STATUS_CANCELED,
                SignatureDocument::STATUS_REFUSED,
                SignatureDocument::STATUS_EXPIRED,
            ], true);

            if ($encerrado) {
                if ($document->archive_path) {
                    $this->disk()->delete($document->archive_path);
                    $caminho = $document->archive_path;
                    $document->forceFill(['archive_path' => null])->save();

                    $this->states->note($document, SignatureAuditEvent::EVENT_ARCHIVE_REMOVED, [
                        'actor_type' => SignatureAuditEvent::ACTOR_SYSTEM,
                        'payload' => ['caminho' => $caminho],
                    ]);
                }

                return;
            }

            if ($document->status !== SignatureDocument::STATUS_AWAITING_SIGNATURE) {
                return;
            }

            // `currentPdf`, e não `readingPdf`: se a montagem com as assinaturas
            // falhar, o job falha e tenta de novo, em vez de gravar o original.
            $bytes = app(SignatureDocumentRenderer::class)->currentPdf($document);

            if ($bytes === null || $bytes === '') {
                throw new RuntimeException("Documento {$document->id}: sem PDF para a cópia parcial.");
            }

            $destino = $document->archive_path ?: $this->pathFor($document);
            $disk = $this->disk();

            if (!$disk->put($destino, $bytes) || $disk->size($destino) !== strlen($bytes)) {
                throw new RuntimeException("Documento {$document->id}: a cópia parcial não foi gravada inteira no servidor de arquivos.");
            }

            $document->forceFill(['archive_path' => $destino])->save();

            $assinaram = $document->signers->where('status', \App\Models\SignatureSigner::STATUS_SIGNED)->count();

            $this->states->note($document, SignatureAuditEvent::EVENT_ARCHIVED_PROGRESS, [
                'actor_type' => SignatureAuditEvent::ACTOR_SYSTEM,
                'payload' => [
                    'caminho' => $destino,
                    'bytes' => strlen($bytes),
                    'assinaturas' => $assinaram . ' de ' . $document->signers->count(),
                ],
            ]);
        });
    }

    /**
     * Os documentos de contrato em assinatura cuja cópia parcial não foi
     * gravada ou ficou para trás das assinaturas (15/12/2026). O job falhou de
     * vez, ou a cópia gravada é o original apesar de já haver assinatura. O
     * `signature:archive`, de hora em hora, grava estes de novo.
     *
     * @return \Illuminate\Support\Collection<int, SignatureDocument>
     */
    public function staleProgress(int $limit = 200): \Illuminate\Support\Collection
    {
        return SignatureDocument::with('signers')
            ->fromContracts()
            ->where('status', SignatureDocument::STATUS_AWAITING_SIGNATURE)
            ->whereNotNull('original_path')
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get()
            ->filter(fn(SignatureDocument $d) => $this->progressIsStale($d))
            ->take($limit)
            ->values();
    }

    private function progressIsStale(SignatureDocument $document): bool
    {
        if (!$document->archive_path) {
            return true;
        }

        $assinaram = $document->signers->where('status', \App\Models\SignatureSigner::STATUS_SIGNED)->count();

        // Sem assinatura, ou assinado pelo gov.br, a cópia é o original mesmo.
        if ($assinaram === 0 || $document->isGovbr()) {
            return false;
        }

        $dados = $document->auditEvents()
            ->where('event', SignatureAuditEvent::EVENT_ARCHIVED_PROGRESS)
            ->reorder()
            ->latest('id')
            ->first()?->payload ?? [];

        if ((int) ($dados['assinaturas'] ?? 0) < $assinaram) {
            return true;
        }

        $origem = Storage::disk(config('signature.disk'));

        return $origem->exists($document->original_path)
            && (int) ($dados['bytes'] ?? 0) === $origem->size($document->original_path);
    }

    /**
     * O relatório de validação do gov.br, ao lado do PDF assinado, com a mesma
     * conferência de hash e tamanho. Devolve o caminho, ou null quando o
     * documento não tem relatório (assinado no tablet).
     *
     * @throws RuntimeException
     */
    private function archiveReport(SignatureDocument $document, Filesystem $origem, Filesystem $disk, string $destino): ?string
    {
        if (!$document->report_path) {
            return null;
        }

        $bytes = $origem->get($document->report_path);

        if ($bytes === null || hash('sha256', $bytes) !== $document->report_sha256) {
            throw new RuntimeException("Documento {$document->id}: o relatório do gov.br não confere com o hash gravado.");
        }

        $caminho = preg_replace('/\.pdf$/', '', $destino) . ' - relatorio gov.br.pdf';

        if (!$disk->put($caminho, $bytes) || $disk->size($caminho) !== strlen($bytes)) {
            throw new RuntimeException("Documento {$document->id}: o relatório do gov.br não foi gravado inteiro no servidor de arquivos.");
        }

        return $caminho;
    }

    /**
     * Os anexos do documento, ao lado do PDF assinado:
     * "… - anexo 1 - Documento de identidade.jpg". Cada um conferido contra o
     * hash gravado no envio, como o próprio PDF. Devolve os caminhos.
     *
     * @return array<int, string>
     *
     * @throws RuntimeException
     */
    private function archiveAttachments(SignatureDocument $document, Filesystem $origem, Filesystem $disk, string $destino): array
    {
        $base = preg_replace('/\.pdf$/', '', $destino);
        $caminhos = [];

        // Anexo de contrato que está DENTRO do PDF (16/12/2026) já foi junto.
        foreach ($document->attachments()->where('appendix', false)->get()->values() as $n => $anexo) {
            $bytes = $origem->get($anexo->path);

            if ($bytes === null || hash('sha256', $bytes) !== $anexo->sha256) {
                throw new RuntimeException("Documento {$document->id}: o anexo {$anexo->id} não confere com o hash gravado.");
            }

            $caminho = $base . ' - anexo ' . ($n + 1) . ' - '
                . (ArchivePath::clean($anexo->label, 60) ?: 'anexo') . '.' . $anexo->extension();

            if (!$disk->put($caminho, $bytes) || $disk->size($caminho) !== strlen($bytes)) {
                throw new RuntimeException("Documento {$document->id}: o anexo {$anexo->id} não foi gravado inteiro no servidor de arquivos.");
            }

            $caminhos[] = $caminho;
        }

        return $caminhos;
    }
}
