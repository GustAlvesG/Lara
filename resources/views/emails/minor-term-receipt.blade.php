@php
    /**
     * Comprovante do Termo de Menores: o código e o QR para a entrada do
     * evento. Mesmo visual dos e-mails do módulo. Sem CPF no corpo.
     */
    $a = $authorization;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"></head>
<body style="margin:0;padding:24px;background:#efe9e8;font-family:Arial,Helvetica,sans-serif;color:#1f1819;">
  <div style="max-width:560px;margin:0 auto;background:#fff;border-radius:14px;padding:26px;">

    <div style="border-bottom:2px solid #A00001;padding-bottom:10px;margin-bottom:18px;">
      <b style="color:#A00001;font-size:16px;">Clube dos Funcionários da CSN</b>
    </div>

    <p style="font-size:15px;line-height:1.6;margin:0 0 14px;">Olá, {{ $a->responsible_name }}.</p>

    <p style="font-size:15px;line-height:1.6;margin:0 0 14px;">
      Recebemos o Termo de Menores de <b>{{ $a->minor_name }}</b> para o evento <b>{{ $a->term?->name }}</b>
      ({{ $a->term?->periodLabel() }}).
    </p>

    @if($a->isCompanion())
      <p style="font-size:15px;line-height:1.6;margin:0 0 14px;background:#fff6e0;border-radius:10px;padding:12px 14px;">
        <b>Falta a assinatura do acompanhante.</b> {{ $a->companion_name }} assina na entrada do evento, com um
        documento com foto. Sem essa assinatura o menor não entra com o acompanhante.
      </p>
    @endif

    <p style="font-size:15px;line-height:1.6;margin:0 0 10px;">Na entrada, mostre este QR Code ou informe o código:</p>

    <div style="margin:0 0 12px;text-align:center;">{!! $qrHtml !!}</div>

    <p style="margin:0 0 18px;text-align:center;">
      <span style="display:inline-block;font-size:26px;font-weight:bold;letter-spacing:6px;background:#f2ecea;border-radius:10px;padding:10px 20px;">{{ $a->receipt_code }}</span>
    </p>

    <p style="font-size:13px;line-height:1.6;color:#6d6062;margin:0 0 6px;">
      A equipe da entrada confere o termo, os documentos anexados e a foto tirada na assinatura.
    </p>

    <p style="font-size:12.5px;line-height:1.6;color:#6d6062;margin:18px 0 0;border-top:1px solid #e8dedd;padding-top:14px;">
      Você recebeu esta mensagem porque assinou o Termo de Menores do clube. Se não foi você, procure a secretaria.
    </p>
  </div>
</body>
</html>
