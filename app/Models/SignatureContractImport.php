<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um Word enviado para virar contrato (10/12/2026) — ver
 * App\Services\Signature\Contracts\Import\ContractImporter.
 *
 * `paragraphs`: o que foi lido do arquivo, um item por parágrafo
 * (DocxParagraphReader). `roles`: o papel final de cada parágrafo.
 * `segments`: os trechos que a pessoa marcou no modo manual. `report`:
 * dúvidas, avisos e o mapa parágrafo → cláusula/item do contrato criado.
 */
class SignatureContractImport extends Model
{
    public const MODE_AUTO = 'auto';
    public const MODE_MANUAL = 'manual';

    protected $fillable = [
        'sector_id',
        'sector_name',
        'user_id',
        'user_name',
        'signature_contract_id',
        'original_name',
        'path',
        'size',
        'mode',
        'paragraphs',
        'roles',
        'segments',
        'report',
    ];

    protected $casts = [
        'sector_id' => 'integer',
        'user_id' => 'integer',
        'signature_contract_id' => 'integer',
        'size' => 'integer',
        'paragraphs' => 'array',
        'roles' => 'array',
        'segments' => 'array',
        'report' => 'array',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(SignatureContract::class, 'signature_contract_id');
    }

    /** Já virou contrato: a marcação não se refaz (o contrato segue no editor). */
    public function isUsed(): bool
    {
        return $this->signature_contract_id !== null;
    }
}
