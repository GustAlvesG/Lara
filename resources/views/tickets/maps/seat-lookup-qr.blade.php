{{-- QR permanente "De quem é esta mesa?" (TicketMapController::seatLookupQr):
     página solta para imprimir em A4 — um cartaz e, na segunda folha, seis
     cartões para recortar e pôr nas mesas. O QR é o mesmo para todos os
     eventos: abre a tela do site, que pergunta o evento de hoje, o tipo e o
     número do lugar. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR das mesas — de quem é esta mesa?</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, "Segoe UI", Arial, sans-serif; color: #111; background: #fff; }
        .page { break-after: page; page-break-after: always; }
        .page:last-child { break-after: auto; page-break-after: auto; }
        .poster { text-align: center; padding-top: 10mm; }
        .poster h1 { font-size: 40px; margin: 0 0 4mm; }
        .poster p { font-size: 20px; margin: 0 0 6mm; }
        .poster img { width: 130mm; height: 130mm; image-rendering: pixelated; }
        .url { font-family: Consolas, monospace; font-size: 14px; color: #444; word-break: break-all; }
        .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; }
        .card { border: 1px dashed #888; padding: 5mm; text-align: center; height: 85mm; }
        .card strong { display: block; font-size: 17px; margin-bottom: 2mm; }
        .card img { width: 52mm; height: 52mm; image-rendering: pixelated; }
        .card span { font-size: 11px; }
        .toolbar { max-width: 180mm; margin: 12px auto; font-size: 14px; text-align: center; }
        .toolbar button { font-size: 15px; padding: 6px 16px; cursor: pointer; }
        .warn { max-width: 180mm; margin: 40px auto; padding: 16px; border: 2px solid #b45309; color: #92400e; border-radius: 8px; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    @if (! $qr)
        <div class="warn">
            <strong>O endereço do site não está configurado.</strong>
            <p>Preencha <code>TICKETS_SITE_URL</code> no <code>.env</code> (e, se a tela do site não for <code>/mesas</code>, <code>TICKETS_SEAT_LOOKUP_PATH</code>) e rode <code>php artisan config:cache</code>.</p>
        </div>
    @else
        <div class="toolbar">
            <button type="button" onclick="window.print()">Imprimir</button>
            <p>Um QR só, para todos os eventos: imprima uma vez e deixe nas mesas. A primeira folha é o cartaz; a segunda, seis cartões para recortar.</p>
        </div>

        <section class="page poster">
            <h1>De quem é esta mesa?</h1>
            <p>Aponte a câmera do celular, escolha o evento, o tipo e digite o número da mesa.</p>
            <img src="{{ $qr }}" alt="QR Code da consulta das mesas">
            <p class="url">{{ $url }}</p>
        </section>

        <section class="page cards">
            @for ($i = 0; $i < 6; $i++)
                <div class="card">
                    <strong>De quem é esta mesa?</strong>
                    <img src="{{ $qr }}" alt="">
                    <span>Aponte a câmera, escolha o evento e digite o número da mesa.</span>
                </div>
            @endfor
        </section>
    @endif
</body>
</html>
