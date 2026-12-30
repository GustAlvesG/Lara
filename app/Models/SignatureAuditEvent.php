<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Um evento da trilha de auditoria. A tabela é SOMENTE INSERÇÃO.
 *
 * Este model recusa update e delete. A recusa é de propósito uma EXCEÇÃO, e
 * não um `return false` silencioso: um save que não grava e não reclama é pior
 * que o estrago que ele evita — o chamador segue achando que gravou.
 *
 * A imutabilidade real, contra quem escreve por fora da aplicação, vem da
 * cadeia de hash (ver SignatureAuditor) e do GRANT do banco em produção.
 *
 * @property string $event
 * @property ?array $payload
 * @property string $hash
 */
class SignatureAuditEvent extends Model
{
    /** Nunca atualizada. */
    public const UPDATED_AT = null;

    /* Eventos. As chaves são inglês, como o resto do código; os rótulos em
     | pt-BR são o que aparece no manifesto e nas telas. */
    public const EVENT_CREATED = 'created';
    public const EVENT_SOURCE_UPLOADED = 'source_uploaded';
    public const EVENT_FROZEN = 'frozen';
    public const EVENT_QR_ISSUED = 'qr_issued';
    public const EVENT_QR_REISSUED = 'qr_reissued';
    public const EVENT_QR_CONSUMED = 'qr_consumed';
    /**
     * Fim do atendimento no tablet (assinou ou recusou). Até 08/10/2026 o
     * encerramento era gravado como `qr_consumed`, e a trilha mostrava "QR lido
     * pelo tablet" depois de "Assinado". Registros antigos ficam como estão:
     * a trilha é só inserção.
     */
    public const EVENT_SESSION_COMPLETED = 'session_completed';
    public const EVENT_QR_REUSE_BLOCKED = 'qr_reuse_blocked';
    public const EVENT_QR_IP_BLOCKED = 'qr_ip_blocked';
    public const EVENT_ACCESS_DENIED = 'access_denied';
    public const EVENT_SIGNING_DATE_SET = 'signing_date_set';
    public const EVENT_FORM_ANSWERED = 'form_answered';
    public const EVENT_VIEWED = 'viewed';
    public const EVENT_IDENTITY_CONFIRMED = 'identity_confirmed';
    public const EVENT_IDENTITY_FAILED = 'identity_failed';
    public const EVENT_IDENTITY_CODE_SENT = 'identity_code_sent';
    // "Não recebi o código" no tablet (13/11/2026).
    public const EVENT_IDENTITY_CODE_NOT_RECEIVED = 'identity_code_not_received';
    // Prazo retirado: só falta a diretoria assinar (13/11/2026) ou é contrato
    // (30/12/2026). O motivo vai no payload.
    public const EVENT_DEADLINE_REMOVED = 'deadline_removed';
    // Documento expirado reaberto (signature:reactivate-expired, 13/11/2026).
    public const EVENT_REACTIVATED = 'reactivated';
    public const EVENT_SIGNED = 'signed';
    public const EVENT_REFUSED = 'refused';
    public const EVENT_CANCELED = 'canceled';
    public const EVENT_EXPIRED = 'expired';
    public const EVENT_FINALIZED = 'finalized';
    public const EVENT_FINALIZATION_FAILED = 'finalization_failed';
    public const EVENT_COPY_SENT = 'copy_sent';
    public const EVENT_ARCHIVED = 'archived';
    public const EVENT_ARCHIVE_FAILED = 'archive_failed';
    // Contrato (11/12/2026): cópia parcial no NAS desde a aprovação, trocada a cada assinatura.
    public const EVENT_ARCHIVED_PROGRESS = 'archived_progress';
    public const EVENT_ARCHIVE_REMOVED = 'archive_removed';
    public const EVENT_ARCHIVE_MOVED = 'archive_moved';
    public const EVENT_GOVBR_CHECKED = 'govbr_checked';
    public const EVENT_GOVBR_PREPARED = 'govbr_prepared';
    public const EVENT_GOVBR_INVITE_SENT = 'govbr_invite_sent';
    /** Visto do modelo dispensado no documento preparado para o gov.br. */
    public const EVENT_INITIALS_WAIVED = 'initials_waived';
    /** Aviso por e-mail ao diretor de que há documento para ele assinar. */
    public const EVENT_DIRECTOR_NOTIFIED = 'director_notified';
    public const EVENT_ATTACHMENT_ADDED = 'attachment_added';
    public const EVENT_ATTACHMENT_REMOVED = 'attachment_removed';
    public const EVENT_REVIEWED = 'reviewed';
    /** Documento passou a outro setor (29/12/2026). */
    public const EVENT_SECTOR_CHANGED = 'sector_changed';
    /** Documento gerado pelo próprio sócio no tablet do Termo de Menores. */
    public const EVENT_SELF_SERVICE = 'self_service_started';
    // Termo de Menores fora do tablet e a entrada do evento (18/12/2026).
    public const EVENT_MINOR_TERM_ISSUED = 'minor_term_issued';
    public const EVENT_MINOR_ENTRY_CHECKED = 'minor_entry_checked';
    public const EVENT_MINOR_COMPANION_STARTED = 'minor_companion_started';
    /* Assinatura remota — o link enviado por e-mail (ver RemoteSignatureService). */
    public const EVENT_REMOTE_LINK_SENT = 'remote_link_sent';
    public const EVENT_REMOTE_LINK_REVOKED = 'remote_link_revoked';
    /** Tentativas de CPF esgotadas: o link deixa de abrir. */
    public const EVENT_REMOTE_LINK_LOCKED = 'remote_link_locked';
    /** O link foi aberto no site e a sessão de assinatura começou. */
    public const EVENT_REMOTE_OPENED = 'remote_opened';
    /* Conferência das respostas do tablet pelo atendente (SignatureAnswerCheckService). */
    public const EVENT_ANSWERS_APPROVED = 'answers_approved';
    public const EVENT_ANSWERS_RETURNED = 'answers_returned';
    public const EVENT_FORM_CORRECTED = 'form_corrected';

    public const EVENT_LABELS = [
        self::EVENT_CREATED => 'Documento criado',
        self::EVENT_SOURCE_UPLOADED => 'Documento pronto enviado em PDF',
        self::EVENT_FROZEN => 'Documento congelado',
        self::EVENT_QR_ISSUED => 'QR gerado',
        self::EVENT_QR_REISSUED => 'QR regerado',
        self::EVENT_QR_CONSUMED => 'QR lido pelo tablet',
        self::EVENT_SESSION_COMPLETED => 'Atendimento no tablet encerrado',
        self::EVENT_QR_REUSE_BLOCKED => 'Releitura de QR bloqueada',
        self::EVENT_QR_IP_BLOCKED => 'Leitura bloqueada por IP',
        self::EVENT_ACCESS_DENIED => 'Acesso negado à sessão',
        self::EVENT_SIGNING_DATE_SET => 'Data da assinatura aplicada ao documento',
        self::EVENT_FORM_ANSWERED => 'Formulário respondido pelo signatário',
        self::EVENT_VIEWED => 'Documento visualizado',
        self::EVENT_IDENTITY_CONFIRMED => 'Identidade confirmada',
        self::EVENT_IDENTITY_FAILED => 'Identidade não confirmada',
        self::EVENT_IDENTITY_CODE_SENT => 'Código de identidade enviado por e-mail',
        self::EVENT_IDENTITY_CODE_NOT_RECEIVED => 'Signatário informou que não recebeu o código por e-mail',
        self::EVENT_DEADLINE_REMOVED => 'Prazo retirado: o documento não expira mais',
        self::EVENT_REACTIVATED => 'Reaberto para assinatura depois de expirar',
        self::EVENT_SIGNED => 'Assinado',
        self::EVENT_REFUSED => 'Recusado',
        self::EVENT_CANCELED => 'Cancelado',
        self::EVENT_EXPIRED => 'Expirado',
        self::EVENT_FINALIZED => 'Via final emitida',
        self::EVENT_FINALIZATION_FAILED => 'Falha na finalização',
        self::EVENT_COPY_SENT => 'Via enviada',
        self::EVENT_ARCHIVED => 'Cópia arquivada no servidor de arquivos',
        self::EVENT_ARCHIVE_FAILED => 'Falha ao arquivar no servidor de arquivos',
        self::EVENT_ARCHIVED_PROGRESS => 'Cópia parcial (com as assinaturas até agora) no servidor de arquivos',
        self::EVENT_ARCHIVE_REMOVED => 'Cópia parcial retirada do servidor de arquivos (documento encerrado sem assinar)',
        self::EVENT_ARCHIVE_MOVED => 'Cópia mudou de pasta no servidor de arquivos',
        self::EVENT_GOVBR_CHECKED => 'PDF assinado pelo gov.br conferido',
        self::EVENT_GOVBR_PREPARED => 'Preparado para assinatura pelo gov.br',
        self::EVENT_GOVBR_INVITE_SENT => 'Convite para assinar pelo gov.br enviado por e-mail',
        self::EVENT_INITIALS_WAIVED => 'Visto dispensado (assinatura pelo gov.br)',
        self::EVENT_DIRECTOR_NOTIFIED => 'Diretor avisado por e-mail',
        self::EVENT_ATTACHMENT_ADDED => 'Anexo enviado',
        self::EVENT_ATTACHMENT_REMOVED => 'Anexo removido do rascunho',
        self::EVENT_REVIEWED => 'Revisão interna registrada',
        self::EVENT_SECTOR_CHANGED => 'Setor do documento trocado',
        self::EVENT_SELF_SERVICE => 'Gerado no autoatendimento (Termo de Menores)',
        self::EVENT_MINOR_TERM_ISSUED => 'Termo de Menores gerado (balcão ou site)',
        self::EVENT_MINOR_ENTRY_CHECKED => 'Conferido na entrada do evento (Termo de Menores)',
        self::EVENT_MINOR_COMPANION_STARTED => 'Assinatura do acompanhante aberta na entrada do evento',
        self::EVENT_REMOTE_LINK_SENT => 'Link de assinatura remota enviado por e-mail',
        self::EVENT_REMOTE_LINK_REVOKED => 'Link de assinatura remota revogado',
        self::EVENT_REMOTE_LINK_LOCKED => 'Link de assinatura remota bloqueado (tentativas de CPF esgotadas)',
        self::EVENT_REMOTE_OPENED => 'Link de assinatura remota aberto',
        self::EVENT_ANSWERS_APPROVED => 'Respostas conferidas e aprovadas pelo atendente',
        self::EVENT_ANSWERS_RETURNED => 'Respostas devolvidas pelo atendente para correção',
        self::EVENT_FORM_CORRECTED => 'Respostas corrigidas pelo atendente',
    ];

    public const ACTOR_USER = 'user';
    public const ACTOR_KIOSK = 'kiosk';
    public const ACTOR_SYSTEM = 'system';

    protected $fillable = [
        'signature_document_id',
        'signature_signer_id',
        'signature_request_id',
        'event',
        'payload',
        'actor_type',
        'actor_id',
        'ip',
        'user_agent',
        'occurred_at',
        'previous_hash',
        'hash',
    ];

    protected $casts = [
        'signature_document_id' => 'integer',
        'signature_signer_id' => 'integer',
        'signature_request_id' => 'integer',
        'payload' => 'array',
        'actor_id' => 'integer',
        'occurred_at' => 'datetime',
    ];

    /**
     * Fecha as duas portas do Eloquent: alterar uma linha existente e apagá-la.
     *
     * `saving` cobre update e também o `forceFill(...)->save()` de um registro
     * já existente; `deleting` cobre delete e forceDelete.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException(
                'signature_audit_events é somente inserção: um evento de auditoria não pode ser alterado.'
            );
        });

        static::saving(function (SignatureAuditEvent $event) {
            if ($event->exists && $event->isDirty()) {
                throw new RuntimeException(
                    'signature_audit_events é somente inserção: um evento de auditoria não pode ser alterado.'
                );
            }
        });

        static::deleting(function () {
            throw new RuntimeException(
                'signature_audit_events é somente inserção: um evento de auditoria não pode ser apagado.'
            );
        });
    }

    /**
     * @return BelongsTo<SignatureDocument, SignatureAuditEvent>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SignatureDocument::class, 'signature_document_id');
    }

    public function label(): string
    {
        return self::EVENT_LABELS[$this->event] ?? $this->event;
    }

    /**
     * Os campos que entram no hash, na ORDEM FIXA em que entram.
     *
     * A ordem é parte do formato: mudá-la invalida a conferência de tudo o que
     * já foi gravado. O `hash` da própria linha fica de fora, obviamente, e o
     * `created_at` também — ele é conveniência de consulta, enquanto
     * `occurred_at` é o fato.
     *
     * @return array<string, mixed>
     */
    public function hashableAttributes(): array
    {
        return [
            'signature_document_id' => (int) $this->signature_document_id,
            'signature_signer_id' => $this->signature_signer_id === null ? null : (int) $this->signature_signer_id,
            'signature_request_id' => $this->signature_request_id === null ? null : (int) $this->signature_request_id,
            'event' => (string) $this->event,
            'payload' => $this->payload,
            'actor_type' => (string) $this->actor_type,
            'actor_id' => $this->actor_id === null ? null : (int) $this->actor_id,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'occurred_at' => $this->occurred_at?->format('Y-m-d H:i:s'),
            'previous_hash' => $this->previous_hash,
        ];
    }

    /**
     * O hash desta linha, a partir do hash da anterior.
     *
     * JSON com barras e acentos sem escapar para que o mesmo conteúdo produza
     * o mesmo texto independentemente da versão do PHP.
     */
    public function computeHash(): string
    {
        return hash('sha256', json_encode(
            $this->hashableAttributes(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));
    }
}
