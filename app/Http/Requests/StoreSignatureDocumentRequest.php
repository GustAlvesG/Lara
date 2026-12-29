<?php

namespace App\Http\Requests;

use App\Models\Sector;
use App\Models\SignatureSigner;
use App\Models\SignatureTemplate;
use App\Services\Signature\Directors\DirectorAreaService;
use App\Services\Signature\Directors\DirectorException;
use App\Services\Signature\LaraUserSignerException;
use App\Services\Signature\LaraUserSignerService;
use App\Services\Signature\SignatureFieldTypes;
use App\Services\Signature\SignatureSectors;
use App\Support\Cpf;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Criação e correção de um documento pelo atendente.
 *
 * O CPF é normalizado ANTES de validar: ele chega com máscara do formulário e
 * sem máscara da busca de associado, e uma regra de tamanho sobre o texto cru
 * recusaria justamente o caminho mais comum.
 */
class StoreSignatureDocumentRequest extends FormRequest
{
    /**
     * Os dados do modelo, conferidos e na forma canônica de cada tipo.
     *
     * @var array<string, mixed>
     */
    private array $fieldData = [];

    /**
     * Os campos que o atendente marcou para perguntar a quem assina.
     *
     * @var array<int, string>
     */
    private array $signerFieldKeys = [];

    /**
     * Diretor escolhido que não pôde ser resolvido: índice da linha => motivo.
     *
     * @var array<int|string, string>
     */
    private array $directorErrors = [];

    /**
     * Usuário do Lara escolhido que não pôde ser resolvido: índice => motivo.
     *
     * @var array<int|string, string>
     */
    private array $laraUserErrors = [];

    /** O setor do documento novo, já conferido (29/12/2026). */
    private ?Sector $sector = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * O que vai para `data`: só os campos que o ATENDENTE preenche, já
     * conferidos. Os marcados para perguntar a quem assina e os automáticos
     * não saem daqui nem que o formulário os mande — eles têm outra porta
     * (SignatureSigningDataService).
     *
     * @return array<string, mixed>
     */
    public function fieldData(): array
    {
        return $this->fieldData;
    }

    /**
     * As chaves marcadas em "Perguntar ao signatário", só entre os campos do
     * modelo que alguém preenche: chave inventada ou de campo automático não
     * entra.
     *
     * @return array<int, string>
     */
    public function signerFieldKeys(): array
    {
        return $this->signerFieldKeys;
    }

    /** O setor do documento novo; na correção é null — o setor não muda por aqui. */
    public function sector(): ?Sector
    {
        return $this->sector;
    }

    /**
     * Os setores que este documento pode ter. O envio de PDF pronto não tem
     * modelo e troca esta lista.
     *
     * @return Collection<int, Sector>
     */
    protected function sectorChoices(): Collection
    {
        $modelo = SignatureTemplate::find($this->input('signature_template_id'));

        return $modelo ? app(SignatureSectors::class)->documentChoices($this->user(), $modelo) : collect();
    }

    /** Modelo de outro setor não gera documento; com mais de um setor possível, é preciso escolher. */
    private function resolveSector(\Illuminate\Validation\Validator $validator): void
    {
        $opcoes = $this->sectorChoices();
        $this->sector = app(SignatureSectors::class)->pick($opcoes, $this->input('sector_id'));

        if (!$this->sector) {
            $validator->errors()->add('sector_id', $opcoes->isEmpty()
                ? 'Você não está em nenhum setor que possa gerar este documento. Peça para ser incluído no setor, ou para o modelo ser liberado para ele.'
                : 'Escolha o setor do documento.');
        }
    }

    /**
     * Os anexos pedidos por este documento, na forma gravada.
     *
     * @return array<int, array{key: string, label: string, required: bool}>
     */
    public function attachmentRequirements(): array
    {
        return \App\Services\Signature\SignatureAttachmentService::normalize(
            array_values((array) $this->input('attachments', [])),
            'doc',
        );
    }

    /**
     * Confere cada campo pelo TIPO dele. Em branco passa — a obrigatoriedade é
     * do congelamento, para o rascunho poder ficar incompleto —, mas um CPF
     * preenchido errado é recusado já aqui.
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            foreach ($this->directorErrors as $i => $mensagem) {
                $validator->errors()->add('signers.' . $i . '.director', $mensagem);
            }

            foreach ($this->laraUserErrors as $i => $mensagem) {
                $validator->errors()->add('signers.' . $i . '.lara_user', $mensagem);
            }

            // Na correção o modelo é o do documento: ele não muda depois de criado.
            // Com modelo vinculado, os campos são os do composto (X + exigidos).
            $documento = $this->route('signatureDocument');

            if (!is_object($documento)) {
                $this->resolveSector($validator);
            }

            $modelo = is_object($documento)
                ? $documento->effectiveTemplate()
                : SignatureTemplate::find($this->input('signature_template_id'))?->composed();

            if (!$modelo) {
                return;
            }

            foreach (is_object($documento) ? [] : $modelo->compositionProblems as $problema) {
                $validator->errors()->add('signature_template_id', $problema);
            }

            $bruto = (array) $this->input('data', []);
            $marcados = array_map('strval', array_filter((array) $this->input('ask_signer', []), 'is_scalar'));

            foreach ($modelo->manualFields() as $campo) {
                // Vai ao tablet: quem responde é quem assina, e o que o
                // atendente tenha digitado nele não é gravado.
                if (in_array($campo['key'], $marcados, true)) {
                    // Restrito pelo modelo: a tela nem oferece a caixa, e o
                    // servidor não aceita que ela chegue marcada.
                    if ($campo['attendant_only']) {
                        $validator->errors()->add(
                            'data.' . $campo['key'],
                            'O campo "' . $campo['label'] . '" é restrito ao atendente pelo modelo: não pode ser '
                                . 'perguntado a quem assina.',
                        );

                        continue;
                    }

                    $this->signerFieldKeys[] = $campo['key'];

                    continue;
                }

                [$valor, $erro] = SignatureFieldTypes::parse($campo, $bruto[$campo['key']] ?? null);

                if ($erro !== null) {
                    $validator->errors()->add('data.' . $campo['key'], $erro);
                } elseif ($valor !== null) {
                    $this->fieldData[$campo['key']] = $valor;
                }
            }
        });
    }

    /**
     * Normaliza o CPF e resolve o DIRETOR escolhido.
     *
     * Diretor (Assinatura Diretoria) chega como `director` = "área:usuário".
     * Nome, CPF, e-mail e o vínculo com a área saem do cadastro do Lara, aqui
     * no servidor — o que o formulário mande nesses campos é descartado, e
     * `user_id`/`director_*` que chegarem soltos (sem escolha válida) também:
     * só o servidor diz quem é diretor.
     *
     * Usuário do Lara (09/11/2026) chega como `lara_user` = id do usuário, e
     * vale o mesmo: dados do cadastro, resolvidos aqui. Com diretor escolhido
     * na mesma linha, vale o diretor.
     */
    protected function prepareForValidation(): void
    {
        $diretoria = app(DirectorAreaService::class);
        $usuarios = app(LaraUserSignerService::class);

        $signers = collect($this->input('signers', []))
            ->map(function ($signer, $i) use ($diretoria, $usuarios) {
                $signer = is_array($signer) ? $signer : [];

                unset($signer['user_id'], $signer['director_area_id'], $signer['director_area_name'], $signer['director_role']);

                $signer['cpf'] = Cpf::digits($signer['cpf'] ?? '');

                $escolha = trim((string) ($signer['director'] ?? ''));
                $usuario = trim((string) ($signer['lara_user'] ?? ''));

                if ($escolha === '' && $usuario !== '') {
                    if (!ctype_digit($usuario)) {
                        $this->laraUserErrors[$i] = 'Escolha o usuário do Lara de novo.';

                        return $signer;
                    }

                    try {
                        return array_merge($signer, $usuarios->signerData((int) $usuario));
                    } catch (LaraUserSignerException $e) {
                        $this->laraUserErrors[$i] = $e->getMessage();

                        return $signer;
                    }
                }

                if ($escolha === '') {
                    return $signer;
                }

                unset($signer['lara_user']);

                [$area, $usuario] = array_pad(explode(':', $escolha, 2), 2, null);

                if (!ctype_digit((string) $area) || !ctype_digit((string) $usuario)) {
                    $this->directorErrors[$i] = 'Escolha o diretor de novo.';

                    return $signer;
                }

                try {
                    return array_merge($signer, $diretoria->signerData((int) $area, (int) $usuario));
                } catch (DirectorException $e) {
                    $this->directorErrors[$i] = $e->getMessage();

                    return $signer;
                }
            })
            ->all();

        $this->merge(['signers' => $signers]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'signature_template_id' => ['required', 'integer', 'exists:signature_templates,id'],
            'title' => ['nullable', 'string', 'max:200'],
            'ask_signer' => ['nullable', 'array'],

            // Valores das variáveis do modelo. A obrigatoriedade de cada uma é
            // do MODELO, e é conferida no congelamento — aqui o rascunho pode
            // ficar incompleto de propósito, para o atendente salvar e voltar.
            'data' => ['nullable', 'array'],

            // Anexos pedidos só por ESTE documento, além dos do modelo.
            'attachments' => ['nullable', 'array', 'max:20'],
            'attachments.*.label' => ['nullable', 'string', 'max:120'],
            'attachments.*.required' => ['nullable', 'boolean'],

            'signers' => ['required', 'array', 'min:1', 'max:5'],
            'signers.*.name' => ['required', 'string', 'max:150'],
            'signers.*.cpf' => ['required', 'digits:11'],
            'signers.*.member_id' => ['nullable', 'integer'],
            'signers.*.email' => ['nullable', 'email', 'max:150'],
            'signers.*.phone' => ['nullable', 'string', 'max:30'],
            'signers.*.role' => ['nullable', Rule::in(array_keys(SignatureSigner::ROLE_LABELS))],
            // A parte do modelo pela qual a pessoa assina ("contratante"). Se o
            // modelo não a declara, o serviço a descarta.
            'signers.*.party' => ['nullable', 'string', 'max:60'],
            // Diretor do clube: a escolha ("área:usuário") e o que o servidor
            // resolveu a partir dela em prepareForValidation.
            'signers.*.director' => ['nullable', 'string', 'max:40'],
            // Usuário do Lara (09/11/2026): o id escolhido; os dados saem do cadastro.
            'signers.*.lara_user' => ['nullable', 'string', 'max:20'],
            'signers.*.user_id' => ['nullable', 'integer'],
            'signers.*.director_area_id' => ['nullable', 'integer'],
            'signers.*.director_area_name' => ['nullable', 'string', 'max:120'],
            'signers.*.director_role' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signers.required' => 'Informe quem vai assinar o documento.',
            'signers.*.cpf.digits' => 'O CPF do signatário deve ter 11 dígitos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'signature_template_id' => 'modelo',
            'title' => 'título',
            'signers.*.name' => 'nome do signatário',
            'signers.*.cpf' => 'CPF do signatário',
            'signers.*.director' => 'diretor',
            'signers.*.lara_user' => 'usuário do Lara',
        ];
    }
}
