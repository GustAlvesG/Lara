<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histórico do contrato: quem criou, enviou, devolveu, aprovou, reabriu.
 * Só inserção. Não é a trilha encadeada do documento de assinatura
 * (SignatureAuditEvent) — essa começa quando o documento é gerado.
 */
class SignatureContractEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'created' => 'Contrato criado',
        'submitted' => 'Enviado à Gerência para validação',
        'reviewer_edited' => 'Ajustado pela Gerência na validação',
        'returned' => 'Devolvido com observações',
        'approved' => 'Aprovado',
        'document_generated' => 'Documento de assinatura gerado (rascunho)',
        // Envio automático (11/12/2026): congela na aprovação e manda os links.
        'document_frozen' => 'Documento congelado na aprovação',
        'signing_sent' => 'Enviado para assinatura',
        'reopened' => 'Reaberto para alteração',
        'canceled' => 'Cancelado',
        'addendum_created' => 'Aditivo criado',
        'comment_resolved' => 'Observação marcada como resolvida',
        'attachment_added' => 'Anexo incluído',
        'attachment_removed' => 'Anexo removido',
        'attachment_initials' => 'Visto de página do anexo alterado',
        'ai_reviewed' => 'Revisão automática pelo Claude',
        'signature_refused' => 'Assinatura recusada',
        'linked_addendum' => 'Marcado como aditivo',
        'unlinked_addendum' => 'Deixou de ser aditivo',
        'signed' => 'Assinado por todos',
        'validity_changed' => 'Vigência alterada',
        'archived' => 'Arquivado',
        'unarchived' => 'Desarquivado',
    ];

    protected $fillable = [
        'signature_contract_id',
        'event',
        'actor_id',
        'actor_name',
        'payload',
    ];

    protected $casts = [
        'signature_contract_id' => 'integer',
        'actor_id' => 'integer',
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(SignatureContract::class, 'signature_contract_id');
    }

    public function label(): string
    {
        $rotulo = self::LABELS[$this->event] ?? $this->event;

        // Recusa na assinatura (05/11/2026): quem recusou e se o contrato voltou para revisão.
        if ($this->event === 'signature_refused') {
            $p = $this->payload ?? [];
            $rotulo .= ' por ' . ($p['por'] ?? 'um signatário')
                . (!empty($p['devolvido']) ? ' — voltou para revisão' : ' — o documento foi encerrado')
                . (!empty($p['motivo']) ? '. Motivo: ' . $p['motivo'] : '');
        }

        // Cancelar e arquivar (05/11/2026): o motivo é obrigatório e aparece no histórico.
        if (in_array($this->event, ['canceled', 'archived'], true)) {
            $p = $this->payload ?? [];
            $rotulo .= (!empty($p['documento_cancelado']) ? ' — o documento de assinatura foi cancelado junto' : '')
                . (!empty($p['motivo']) ? '. Motivo: ' . $p['motivo'] : '');
        }

        if (in_array($this->event, ['signed', 'validity_changed'], true)) {
            $rotulo .= !empty($this->payload['termino']) ? ' — vigência até ' . $this->payload['termino'] : ' — sem vigência informada';
        }

        // Envio automático (11/12/2026): para quem foi o link e o que ficou de fora.
        if ($this->event === 'signing_sent') {
            $p = $this->payload ?? [];
            $rotulo .= !empty($p['para']) ? ' — link para ' . implode(', ', $p['para']) : ' — nenhum link enviado';
            $rotulo .= !empty($p['aguardam']) ? '. Depois do presidente: ' . implode(', ', $p['aguardam']) : '';
            $rotulo .= !empty($p['pendencias']) ? '. Não enviado: ' . implode('; ', $p['pendencias']) : '';
        }

        if ($this->event === 'linked_addendum' && !empty($this->payload['aditivo_de'])) {
            $rotulo .= ' do contrato ' . $this->payload['aditivo_de'];
        }

        return $rotulo;
    }
}
