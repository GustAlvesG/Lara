<?php

namespace App\Services\Signature;

use App\Exceptions\UnreadablePdfException;
use App\Models\SignatureAttachment;
use App\Models\SignatureDocument;
use App\Support\PngTrimmer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Os anexos do contrato DENTRO do documento de assinatura (16/12/2026,
 * decisão do usuário): a proposta, o projeto, entram no PDF depois do texto,
 * como parte do que se lê e se assina, e cada um pode levar o visto de página.
 *
 * O dompdf monta o texto (com o visto já desenhado nas folhas dele) e não
 * edita PDF pronto; por isso a costura é aqui, com o FPDI, como no
 * SignaturePdfStamper:
 *
 *     texto (dompdf) → páginas de cada anexo → manifesto (só no final)
 *
 * Nas páginas de um anexo com visto, a página original é encolhida para
 * caber acima da faixa do visto: o visto nunca cobre o que está escrito. A
 * faixa repete a das folhas do contrato: "Visto — Gerência" à esquerda e uma
 * caixa por signatário, vazia até a pessoa assinar. Imagem (JPG/PNG) vira uma
 * folha A4, com o nome do anexo no alto.
 *
 * Tudo em milímetros. A prova do conteúdo continua sendo o `original_sha256`
 * do PDF congelado, que já contém os anexos.
 */
class SignatureAppendixComposer
{
    private const SIDE = 15.0;
    private const BAND = 26.0;
    private const BOX_WIDTH = 29.6;
    private const BOX_HEIGHT = 10.6;
    private const BOX_GAP = 2.1;

    /** @var array<int, string> */
    private array $temporarios = [];

    public function __construct(private SignatureValidationLink $links)
    {
    }

    /**
     * Os anexos que entram no PDF deste documento, na ordem.
     *
     * @return Collection<int, SignatureAttachment>
     */
    public function appendices(SignatureDocument $document): Collection
    {
        return $document->attachments()->where('appendix', true)->get()->values();
    }

    /**
     * O documento inteiro: o texto, os anexos e, no final, o manifesto.
     *
     * @param  SignatureDocumentRenderer::MODE_*  $mode
     */
    public function compose(SignatureDocument $document, string $body, string $mode, ?string $manifest = null): string
    {
        $disk = Storage::disk(config('signature.disk'));
        $final = $mode === SignatureDocumentRenderer::MODE_FINAL;

        try {
            $pdf = new Fpdi('P', 'mm');
            $pdf->SetAutoPageBreak(false);
            $pdf->SetMargins(0, 0, 0);
            $pdf->SetCreator('Lara');
            $pdf->SetTitle($this->t($document->title));

            $this->importAll($pdf, $body);

            $faixa = null;

            foreach ($this->appendices($document) as $anexo) {
                $bytes = $disk->get($anexo->path);

                if ($bytes === null || hash('sha256', $bytes) !== $anexo->sha256) {
                    throw new \RuntimeException("Anexo {$anexo->id}: o arquivo não confere com o hash gravado.");
                }

                $visto = $anexo->appendix_initials ? ($faixa ??= $this->band($document, $mode)) : null;

                str_starts_with((string) $anexo->mime, 'image/')
                    ? $this->imagePage($pdf, $document, $anexo, $bytes, $visto, $final)
                    : $this->pdfPages($pdf, $document, $bytes, $visto, $final);
            }

            if ($manifest !== null) {
                $this->importAll($pdf, $manifest);
            }

            return $pdf->Output('S');
        } finally {
            foreach ($this->temporarios as $arquivo) {
                @unlink($arquivo);
            }

            $this->temporarios = [];
        }
    }

    /**
     * Confere, no envio, que o arquivo pode entrar no documento. Devolve o
     * número de páginas.
     *
     * @throws UnreadablePdfException
     */
    public function inspect(string $bytes, string $mime): int
    {
        if (str_starts_with($mime, 'image/')) {
            if (@imagecreatefromstring($bytes) === false) {
                throw new UnreadablePdfException('A imagem está danificada. Gere o arquivo de novo e envie outra vez.');
            }

            return 1;
        }

        return app(SignaturePdfStamper::class)->inspect($bytes);
    }

    private function importAll(Fpdi $pdf, string $bytes): void
    {
        $paginas = $pdf->setSourceFile(StreamReader::createByString($bytes));

        for ($n = 1; $n <= $paginas; $n++) {
            $pagina = $pdf->importPage($n);
            $tamanho = $pdf->getTemplateSize($pagina);

            $pdf->AddPage($tamanho['orientation'], [$tamanho['width'], $tamanho['height']]);
            $pdf->useTemplate($pagina);
        }
    }

    /**
     * As páginas de um anexo em PDF. Com visto, a página encolhe para ficar
     * acima da faixa.
     */
    private function pdfPages(Fpdi $pdf, SignatureDocument $document, string $bytes, ?array $visto, bool $final): void
    {
        $paginas = $pdf->setSourceFile(StreamReader::createByString($bytes));

        for ($n = 1; $n <= $paginas; $n++) {
            $pagina = $pdf->importPage($n);
            $tamanho = $pdf->getTemplateSize($pagina);
            $largura = $tamanho['width'];
            $altura = $tamanho['height'];

            $pdf->AddPage($tamanho['orientation'], [$largura, $altura]);

            if ($visto === null) {
                $pdf->useTemplate($pagina);
            } else {
                $escala = min(1, ($altura - self::BAND) / $altura);
                $pdf->useTemplate($pagina, ($largura - $largura * $escala) / 2, 0, $largura * $escala, $altura * $escala);
                $this->drawBand($pdf, $visto, $largura, $altura);
            }

            $this->validationLine($pdf, $document, $final, $altura);
        }
    }

    /** Imagem: uma folha A4 (deitada se a imagem for larga), com o nome do anexo no alto. */
    private function imagePage(Fpdi $pdf, SignatureDocument $document, SignatureAttachment $anexo, string $bytes, ?array $visto, bool $final): void
    {
        [$arquivo, $w, $h] = $this->jpeg($bytes);
        $deitada = $w > $h;
        [$largura, $altura] = $deitada ? [297.0, 210.0] : [210.0, 297.0];

        $pdf->AddPage($deitada ? 'L' : 'P', [$largura, $altura]);

        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(36, 26, 29);
        $pdf->Text(self::SIDE, 14, $this->t(Str::limit($anexo->label, 110, '…')));

        $topo = 19.0;
        $fundo = $altura - ($visto !== null ? self::BAND : 12.0);
        $escala = min(($largura - 2 * self::SIDE) / $w, ($fundo - $topo) / $h);

        $pdf->Image($arquivo, ($largura - $w * $escala) / 2, $topo, $w * $escala, $h * $escala, 'JPG');

        if ($visto !== null) {
            $this->drawBand($pdf, $visto, $largura, $altura);
        }

        $this->validationLine($pdf, $document, $final, $altura);
    }

    /**
     * O que a faixa do visto mostra: a Gerência (com a imagem do visto dela)
     * e as caixas de quem assina, com a rubrica de quem já assinou.
     *
     * @return array{gerencia: ?array, caixas: array<int, array{label: string, image: ?array}>}
     */
    private function band(SignatureDocument $document, string $mode): array
    {
        $gerencia = null;

        if ($document->approval_initials_path) {
            $gerencia = [
                'label' => (string) $document->approval_initials_label,
                'image' => $this->png($document->approval_initials_path),
            ];
        }

        $caixas = [];

        if ($document->requiresInitials()) {
            $comRubrica = SignatureDocumentRenderer::showsSignatures($mode);

            foreach ($document->signers()->with('evidence')->get() as $signer) {
                $caixas[] = [
                    'label' => mb_strtoupper($signer->name),
                    'image' => $comRubrica && $signer->signed_at ? $this->png($signer->evidence?->initials_path) : null,
                ];
            }
        }

        return ['gerencia' => $gerencia, 'caixas' => $caixas];
    }

    private function drawBand(Fpdi $pdf, array $visto, float $largura, float $altura): void
    {
        $caixas = $visto['caixas'];

        if ($visto['gerencia'] !== null) {
            array_unshift($caixas, ['label' => '', 'image' => $visto['gerencia']['image'], 'gerencia' => $visto['gerencia']['label']]);
        }

        $total = count($caixas);

        if ($total === 0) {
            return;
        }

        // Muita gente: as caixas estreitam para caber na largura da folha.
        $w = min(self::BOX_WIDTH, ($largura - 2 * self::SIDE - ($total - 1) * self::BOX_GAP) / $total);
        $inicio = $largura - self::SIDE - $total * $w - ($total - 1) * self::BOX_GAP;
        $topo = $altura - 9 - 10 - self::BOX_HEIGHT;

        $pdf->SetDrawColor(209, 199, 196);
        $pdf->SetLineWidth(0.15);
        $pdf->SetTextColor(110, 97, 97);

        foreach ($caixas as $i => $caixa) {
            $x = $inicio + $i * ($w + self::BOX_GAP);

            $pdf->Rect($x, $topo, $w, self::BOX_HEIGHT);
            $pdf->SetFont('Helvetica', '', 4.5);

            if (array_key_exists('gerencia', $caixa)) {
                $pdf->Text($x, $topo + self::BOX_HEIGHT + 2.2, $this->t('Visto — Gerência'));

                if ($caixa['gerencia'] !== '') {
                    $pdf->Text($x, $topo + self::BOX_HEIGHT + 4.5, $this->t(Str::limit($caixa['gerencia'], 28, '…')));
                }
            } else {
                $pdf->Text($x, $topo + self::BOX_HEIGHT + 2.2, $this->t('Visto — ' . Str::limit($caixa['label'], 18, '…')));
            }

            if ($caixa['image'] !== null) {
                [$arquivo, $iw, $ih] = $caixa['image'];
                $escala = min(($w - 2) / $iw, (self::BOX_HEIGHT - 1.6) / $ih);

                $pdf->Image($arquivo, $x + ($w - $iw * $escala) / 2, $topo + (self::BOX_HEIGHT - $ih * $escala) / 2, $iw * $escala, $ih * $escala, 'PNG');
            }
        }
    }

    /** A linha de validação no pé da página, como nas folhas do documento enviado em PDF. */
    private function validationLine(Fpdi $pdf, SignatureDocument $document, bool $final, float $altura): void
    {
        if (!$document->validation_code) {
            return;
        }

        $texto = $final && $this->links->finalUsesIti($document)
            ? 'Documento eletrônico lacrado — confira enviando este PDF em ' . SignatureValidationLink::ITI_URL
                . ' — código ' . $document->validation_code
            : 'Documento eletrônico — autenticidade: ' . $this->links->internal($document);

        $pdf->SetFont('Helvetica', '', 5.5);
        $pdf->SetTextColor(110, 100, 100);
        $pdf->Text(8, $altura - 3.5, $this->t($texto));
    }

    /**
     * A imagem do anexo em JPEG, sobre fundo branco: o FPDF não lê PNG
     * entrelaçado e a transparência sairia preta.
     *
     * @return array{0: string, 1: int, 2: int}
     */
    private function jpeg(string $bytes): array
    {
        $origem = @imagecreatefromstring($bytes);

        if ($origem === false) {
            throw new \RuntimeException('A imagem do anexo está danificada.');
        }

        $w = imagesx($origem);
        $h = imagesy($origem);
        $tela = imagecreatetruecolor($w, $h);
        imagefill($tela, 0, 0, imagecolorallocate($tela, 255, 255, 255));
        imagecopy($tela, $origem, 0, 0, 0, 0, $w, $h);

        $arquivo = tempnam(sys_get_temp_dir(), 'anx') . '.jpg';
        imagejpeg($tela, $arquivo, 90);
        imagedestroy($origem);
        imagedestroy($tela);

        $this->temporarios[] = $arquivo;
        $this->temporarios[] = substr($arquivo, 0, -4);

        return [$arquivo, $w, $h];
    }

    /** @return array{0: string, 1: int, 2: int}|null */
    private function png(?string $caminho): ?array
    {
        $disk = Storage::disk(config('signature.disk'));

        if (!$caminho || !$disk->exists($caminho)) {
            return null;
        }

        $bytes = PngTrimmer::trim((string) $disk->get($caminho));
        $info = @getimagesizefromstring($bytes);

        if (!$info || $info[2] !== IMAGETYPE_PNG) {
            return null;
        }

        $arquivo = tempnam(sys_get_temp_dir(), 'vst') . '.png';
        file_put_contents($arquivo, $bytes);

        $this->temporarios[] = $arquivo;
        $this->temporarios[] = substr($arquivo, 0, -4);

        return [$arquivo, $info[0], $info[1]];
    }

    /** As fontes padrão do PDF são Windows-1252, e não UTF-8. */
    private function t(?string $texto): string
    {
        $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', (string) $texto);

        return $convertido === false ? (string) $texto : $convertido;
    }
}
