<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anexo do contrato (a proposta, um projeto). Fica com o contrato durante a
 * redação e a validação e, na aprovação, é copiado para o documento de
 * assinatura — segue junto para quem assina.
 *
 * Desde 16/12/2026 o anexo é PARTE do documento: as páginas dele entram no
 * PDF de assinatura depois do texto (SignatureAppendixComposer), e a
 * Gerência o lê na validação. `with_initials` = as páginas dele levam o
 * visto, como as do contrato.
 */
class SignatureContractAttachment extends Model
{
    protected $fillable = [
        'signature_contract_id',
        'label',
        'original_name',
        'path',
        'mime',
        'bytes',
        'sha256',
        // Recebe o visto de página no documento (16/12/2026).
        'with_initials',
        'uploaded_by',
        'uploaded_by_name',
    ];

    protected $casts = [
        'signature_contract_id' => 'integer',
        'bytes' => 'integer',
        'with_initials' => 'boolean',
        'uploaded_by' => 'integer',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(SignatureContract::class, 'signature_contract_id');
    }
}
