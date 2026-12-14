<?php

namespace App\Console\Commands;

use App\Models\SignatureDocument;
use App\Services\Signature\SignatureArchiver;
use Illuminate\Console\Command;
use Throwable;

/**
 * Arquiva no servidor de arquivos (FTP) os documentos assinados que ainda não
 * têm cópia lá.
 *
 * É a rede do job `ArchiveSignatureDocument`: pega o que ele não conseguiu
 * mandar (FTP fora do ar) e o que foi finalizado antes de o arquivamento
 * existir. Roda de hora em hora — a cópia não tem pressa, e o PDF está seguro
 * no disco do módulo enquanto isso.
 *
 * Também regrava a cópia PARCIAL de contrato que ficou para trás das
 * assinaturas (15/12/2026 — SignatureArchiver::staleProgress).
 *
 * `--organizar-contratos` leva para a pasta Lara/Contratos/CONTRATADA as cópias de
 * contrato gravadas antes de 14/12/2026 em "Documentos avulsos". Não é
 * agendado: roda-se uma vez, depois do deploy.
 *
 * `--testar` só confere a conexão e cria a pasta-raiz, sem enviar documento.
 */
class ArchiveSignatureDocuments extends Command
{
    protected $signature = 'signature:archive
        {--testar : Só testa a conexão e cria a pasta-raiz}
        {--organizar-contratos : Move para a pasta Lara/Contratos as cópias de contrato que estão na organização antiga}
        {--limite=200 : Máximo de documentos por execução}';

    protected $description = 'Envia ao servidor de arquivos (FTP) os documentos assinados ainda não arquivados';

    public function handle(SignatureArchiver $archiver): int
    {
        if ($this->option('testar')) {
            return $this->testar($archiver);
        }

        if (!$archiver->enabled()) {
            if ($this->option('organizar-contratos')) {
                $this->warn('O arquivamento está DESLIGADO (SIGNATURE_ARCHIVE_ENABLED=false): nada foi movido.');
            }

            return self::SUCCESS;
        }

        if ($this->option('organizar-contratos')) {
            return $this->organizarContratos($archiver);
        }

        $pendentes = SignatureDocument::with('template')
            ->where('status', SignatureDocument::STATUS_FINALIZED)
            ->whereNull('archived_at')
            ->orderBy('id')
            ->limit((int) $this->option('limite'))
            ->get();

        $enviados = 0;
        $falhas = 0;

        foreach ($pendentes as $documento) {
            try {
                $archiver->archive($documento);
                $enviados++;
            } catch (Throwable $e) {
                $falhas++;
                $this->error("Documento {$documento->id}: {$e->getMessage()}");

                // Servidor fora do ar falha igual para todos: insistir nos
                // outros duzentos só encheria o log.
                if ($enviados === 0 && $falhas >= 3) {
                    break;
                }
            }
        }

        // Servidor de arquivos fora do ar: as parciais falhariam igual.
        $atrasadas = $enviados === 0 && $falhas >= 3 ? collect() : $archiver->staleProgress((int) $this->option('limite'));
        $parciais = 0;

        foreach ($atrasadas as $documento) {
            try {
                $archiver->archiveProgress($documento);
                $parciais++;
            } catch (Throwable $e) {
                $falhas++;
                report($e);
                $this->error("Documento {$documento->id} (cópia parcial): {$e->getMessage()}");
            }
        }

        if ($parciais > 0) {
            $this->info("Contratos: {$parciais} cópia(s) parcial(is) atualizada(s).");
        }

        if ($enviados > 0 || $falhas > 0) {
            $this->info("Assinatura: {$enviados} documento(s) arquivado(s), {$falhas} falha(s).");
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function organizarContratos(SignatureArchiver $archiver): int
    {
        $movidos = 0;
        $falhas = 0;

        foreach (SignatureDocument::fromContracts()->whereNotNull('archive_path')->orderBy('id')->get() as $documento) {
            $antigo = $documento->archive_path;

            try {
                if ($novo = $archiver->relocateContract($documento)) {
                    $movidos++;
                    $this->line("{$antigo}\n  → {$novo}");
                }
            } catch (Throwable $e) {
                $falhas++;
                $this->error("Documento {$documento->id}: {$e->getMessage()}");

                if ($movidos === 0 && $falhas >= 3) {
                    break;
                }
            }
        }

        $this->info("Contratos: {$movidos} cópia(s) movida(s), {$falhas} falha(s).");

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function testar(SignatureArchiver $archiver): int
    {
        try {
            $raiz = $archiver->ensureRoot();
        } catch (Throwable $e) {
            $this->error('Não foi possível usar o servidor de arquivos: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Conexão ok. Pasta do arquivo: {$raiz}");

        if (!$archiver->enabled()) {
            $this->warn('O arquivamento está DESLIGADO (SIGNATURE_ARCHIVE_ENABLED=false): nada é enviado.');
        }

        return self::SUCCESS;
    }
}
