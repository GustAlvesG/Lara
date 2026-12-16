{{--
    Aparência da prévia do contrato (ContractRenderer::html em modo prévia)
    e do editor. Papel branco também no tema escuro: é a página como será
    impressa.
--}}
<style>
    /* Calibri, espaçamento 1,5 (11/12/2026): como o PDF e o Word do contrato. */
    .ct-paper { background: #fff; color: #1f1819; border-radius: 14px; padding: 28px 30px; font-family: Calibri, Carlito, sans-serif; font-size: 14.5px; line-height: 1.5; }
    .ct-paper p { margin: 0 0 9px; text-align: justify; }
    .ct-paper h3 { font-size: 13.5px; font-weight: 700; margin: 18px 0 8px; }
    .ct-paper ul { list-style: disc; margin: 0 0 9px 22px; }
    .ct-paper ol { list-style: decimal; margin: 0 0 9px 22px; }
    .ct-paper .ct-missing { background: #fde68a; color: #7c2d12; border-radius: 4px; padding: 0 3px; }
    .ct-paper .ct-clause { scroll-margin-top: 90px; border-radius: 10px; }
    .ct-paper .ct-clause.ct-flash { outline: 3px solid #f2c94c; outline-offset: 6px; }
    /* A cláusula em que se está digitando, no editor (05/11/2026): a prévia rola até ela e a marca. */
    .ct-paper .ct-clause.ct-active { background: #fff8e1; box-shadow: 0 0 0 6px #fff8e1; transition: background .3s; }
    .ct-paper .ct-clause.ct-flash { transition: outline-color .6s; }
    .ct-paper .ct-sigs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px 28px; margin: 14px 0 6px; }
    .ct-paper .ct-sig { font-size: 12.5px; break-inside: avoid; page-break-inside: avoid; }
    .ct-paper .ct-sig span { color: #6d6062; }
    .ct-paper .ct-sig-line { border-top: 1px solid #1f1819; margin: 28px 0 4px; }
    /*
     | Leitor da tela do contrato (11/12/2026, partials/reader): a folha do
     | editor em tela cheia — A4, margens 64/72, Calibri 1,5, cláusula em
     | maiúsculas — sobre a mesa cinza, com barra de leitura.
     */
    .ct-reader { border-radius: 18px; background: rgb(var(--subtle)); box-shadow: var(--shadow-card, 0 1px 3px rgb(30 18 21 / .1)); }
    .ct-reader:fullscreen, .ct-reader.is-full { overflow: auto; border-radius: 0; background: rgb(var(--canvas)); }
    .ct-reader.is-full { position: fixed; inset: 0; z-index: 90; }
    .ct-rbar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border-bottom: 1px solid rgb(var(--line)); border-radius: 18px 18px 0 0; background: rgb(var(--surface)); }
    .ct-reader:fullscreen .ct-rbar, .ct-reader.is-full .ct-rbar { border-radius: 0; }
    /* Só na tela larga a barra fica presa (no alto da coluna); abaixo dela a página rola sob o cabeçalho do Lara. */
    @media (max-width: 1279px) { .ct-reader:not(.is-full):not(:fullscreen) .ct-rbar { position: static; } }
    .ct-rbar-group { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .ct-rbar-hint { padding: 3px 10px; border-radius: 999px; background: rgb(var(--warn-soft)); color: rgb(var(--warn)); font-size: 12px; font-weight: 700; }
    .ct-rb { display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px; border: 1px solid rgb(var(--line)); border-radius: 999px; background: rgb(var(--surface)); color: rgb(var(--ink)); font-size: 13px; font-weight: 700; }
    .ct-rb:hover, .ct-rb[aria-expanded="true"] { background: rgb(var(--grena-tint)); border-color: transparent; color: rgb(var(--grena-ink)); }
    .ct-rb.is-icon { width: 32px; justify-content: center; padding: 0; font-size: 16px; }
    .ct-rb.is-zoom { min-width: 58px; justify-content: center; padding: 0 8px; font-family: 'JetBrains Mono', monospace; font-size: 12px; }
    .ct-zoom { display: inline-flex; gap: 2px; }
    .ct-toc-wrap { position: relative; }
    .ct-toc { position: absolute; left: 0; top: calc(100% + 6px); z-index: 10; width: min(340px, 80vw); max-height: min(62vh, 520px); overflow-y: auto; padding: 6px; border: 1px solid rgb(var(--line)); border-radius: 14px; background: rgb(var(--surface)); box-shadow: 0 18px 40px -18px rgb(30 18 21 / .45); }
    .ct-toc-item { display: flex; align-items: flex-start; gap: 8px; padding: 6px 8px; border-radius: 8px; font-size: 13px; color: rgb(var(--ink)); text-decoration: none; }
    .ct-toc-item:hover { background: rgb(var(--subtle)); }
    .ct-toc-item.is-fixed { color: rgb(var(--ink-2)); font-size: 12.5px; }
    .ct-toc-item .n { flex: 0 0 auto; min-width: 22px; font: 600 11.5px/19px 'JetBrains Mono', monospace; color: rgb(var(--ink-2)); }
    .ct-toc-item .t { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ct-toc-item .t.is-empty { color: rgb(var(--ink-2)); font-style: italic; }
    .ct-toc-item .tag { flex: 0 0 auto; padding: 0 7px; border-radius: 999px; background: rgb(var(--ok-soft)); color: rgb(var(--ok)); font-size: 11px; font-weight: 700; line-height: 19px; }
    .ct-toc-item .tag.is-note { background: rgb(var(--warn-soft)); color: rgb(var(--warn)); }
    .ct-toc-item .dot { flex: 0 0 auto; width: 7px; height: 7px; margin-top: 6px; border-radius: 99px; background: rgb(var(--danger)); }
    .ct-toc-item .dot.is-warn { background: rgb(var(--warn)); }
    .ct-toc-sep { margin: 8px 8px 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: rgb(var(--ink-2)); }
    .ct-toc-empty { padding: 4px 8px; font-size: 12.5px; color: rgb(var(--ink-2)); }
    .ct-desk { overflow-x: auto; padding: 24px 14px 40px; }
    .ct-notes-top { width: 794px; max-width: 100%; margin: 0 auto 14px; }
    .ct-sheet { position: relative; box-sizing: border-box; width: 794px; max-width: 100%; min-height: 1123px; margin: 0 auto; padding: 64px clamp(26px, 9%, 72px) 72px; background: #fff; color: #1f1819; box-shadow: 0 1px 3px rgb(30 18 21 / .12), 0 14px 40px -20px rgb(30 18 21 / .35); font-family: Calibri, Carlito, sans-serif; font-size: 14.5px; line-height: 1.5; }
    @media (max-width: 720px) { .ct-sheet { padding-top: 40px; padding-bottom: 48px; min-height: 0; } .ct-letterhead { margin-top: -24px !important; } }
    .ct-sheet p { margin: 0 0 9px; text-align: justify; }
    .ct-sheet ul { list-style: disc; margin: 0 0 9px 22px; padding: 0; }
    .ct-sheet ol { list-style: decimal; margin: 0 0 9px 22px; padding: 0; }
    .ct-sheet table { width: 100%; border-collapse: collapse; margin: 4px 0 9px; }
    {{-- Quebra de página do texto (16/12/2026): folha nova no PDF; na tela, linha tracejada. --}}
    .ct-sheet .ct-pagebreak, .ct-paper .ct-pagebreak { position: relative; margin: 22px 0; border-top: 2px dashed #c9bfc1; }
    .ct-sheet .ct-pagebreak::after, .ct-paper .ct-pagebreak::after { content: 'Quebra de página'; position: absolute; left: 50%; top: -10px; transform: translateX(-50%); padding: 0 8px; background: #fff; font: 600 11px/18px Figtree, sans-serif; letter-spacing: .04em; text-transform: uppercase; color: #8b7f81; }
    .ct-sheet td, .ct-sheet th { border: 1px solid #b9b0b2; padding: 3px 7px; vertical-align: top; text-align: left; }
    .ct-sheet th { background: #f2ecea; font-weight: 700; }
    .ct-sheet h3 { margin: 0; font-size: 14.5px; font-weight: 700; }
    .ct-sheet .ct-missing { background: #fde68a; color: #7c2d12; border-radius: 4px; padding: 0 3px; }
    .ct-sheet .ct-sigs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px 28px; margin: 14px 0 6px; }
    .ct-sheet .ct-sig { font-size: 12.5px; break-inside: avoid; }
    .ct-sheet .ct-sig span { color: #6d6062; }
    .ct-sheet .ct-sig-line { border-top: 1px solid #1f1819; margin: 28px 0 4px; }
    .ct-letterhead { display: flex; justify-content: space-between; align-items: center; margin: -40px 0 28px; padding: 10px 0; border-bottom: 3px solid rgb(var(--grena)); font: 700 11px Figtree, sans-serif; letter-spacing: .05em; color: rgb(var(--grena)); text-transform: uppercase; }
    .ct-anchor { display: block; scroll-margin-top: 70px; }
    .ct-sheet .ct-clause { margin: 18px -14px 6px; padding: 6px 14px 4px; border-radius: 10px; scroll-margin-top: 70px; transition: background .3s, box-shadow .3s; }
    .ct-sheet .ct-clause.has-error { box-shadow: inset 3px 0 0 rgb(var(--danger)); }
    .ct-sheet .ct-clause.has-warning { box-shadow: inset 3px 0 0 rgb(var(--warn)); }
    .ct-sheet .ct-flash { background: #fff8e1; box-shadow: 0 0 0 6px #fff8e1; }
    .ct-chead { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; margin: 0 0 8px; }
    .ct-ctag { padding: 0 8px; border-radius: 999px; font: 700 11px/19px Figtree, sans-serif; text-decoration: none; white-space: nowrap; }
    .ct-ctag.is-new { background: #d1fae5; color: #065f46; }
    .ct-ctag.is-changed { background: #e0e7ff; color: #3730a3; }
    .ct-sheet .ct-item.is-changed { background: #eef2ff; box-shadow: -6px 0 0 #eef2ff, 6px 0 0 #eef2ff; border-radius: 3px; }
    .ct-cprob { margin: 0 0 8px !important; padding: 4px 10px; border-radius: 8px; font: 12.5px/1.45 Figtree, sans-serif; text-align: left !important; }
    .ct-cprob.is-error { background: #fee2e2; color: #991b1b; }
    .ct-cprob.is-warn { background: #fef3c7; color: #92400e; }
    .ct-cnote { display: flex; gap: 10px; align-items: flex-start; justify-content: space-between; margin: 0 0 10px; padding: 8px 12px; border-radius: 10px; background: #fef3c7; font: 13px/1.5 Figtree, sans-serif; color: #1f1819; text-align: left; }
    .ct-cnote b { display: block; font-size: 11.5px; color: #92400e; }
    .ct-cnote button { flex: 0 0 auto; padding: 2px 10px; border: 1px solid #e7c76b; border-radius: 999px; background: #fff; color: #92400e; font-size: 12px; font-weight: 700; }
    .ct-cnote button:hover { background: #fffbeb; }
    .ct-cnote-new { margin: 0 0 8px; font: 13px/1.5 Figtree, sans-serif; }
    .ct-cnote-new summary { display: inline-block; cursor: pointer; padding: 1px 10px; border-radius: 999px; color: #8a1538; font-size: 12px; font-weight: 700; list-style: none; opacity: .55; transition: opacity .15s; }
    .ct-cnote-new summary::-webkit-details-marker { display: none; }
    .ct-clause:hover .ct-cnote-new summary, .ct-cnote-new[open] summary, .ct-cnote-new summary:focus-visible { opacity: 1; background: #f9e8ee; }
    .ct-cnote-new textarea { display: block; width: 100%; margin-top: 6px; padding: 8px 10px; border: 1px solid #e7c76b; border-radius: 10px; background: #fffbeb; color: #1f1819; font: inherit; }
    .ct-cnote-new textarea:focus { outline: none; border-color: #8a1538; box-shadow: 0 0 0 3px #f9e8ee; }
    @media print {
        .ct-rbar, .ct-cnote-new, .ct-cnote, .ct-cprob, .ct-ctag, .ct-notes-top { display: none !important; }
        .ct-reader, .ct-desk { background: none; padding: 0; box-shadow: none; }
        .ct-sheet { box-shadow: none; }
    }

    .ct-diff ins { background: #d1fae5; color: #065f46; text-decoration: none; border-radius: 3px; padding: 0 2px; }
    .ct-diff del { background: #fee2e2; color: #991b1b; border-radius: 3px; padding: 0 2px; }
    /* Caixa de digitação: começa com umas 6 linhas, cresce com o texto até 70% da tela e pode ser puxada pelo canto. */
    .ct-rich { min-height: 9.5rem; max-height: 70vh; overflow-y: auto; resize: vertical; padding: 12px 14px; outline: none; font-size: 15px; line-height: 1.6; border-radius: 0 0 12px 12px; }
    /* "Ocultar prévia" no editor: o formulário ocupa a largura toda. */
    @media (min-width: 1280px) {
        .ct-layout.ct-solo > form { grid-column: 1 / -1; }
        .ct-layout.ct-solo > aside { display: none; }
    }
    .ct-rich:empty::before { content: attr(data-placeholder); color: var(--ink-3, #9a8e90); }
    .ct-rich ul { list-style: disc; margin-left: 22px; }
    .ct-rich ol { list-style: decimal; margin-left: 22px; }
    .ct-rich p { margin: 0 0 6px; }
    .ct-rich hr { position: relative; height: 0; margin: 18px 0; border: 0; border-top: 2px dashed #c9bfc1; overflow: visible; }
    .ct-rich hr::after { content: 'Quebra de página'; position: absolute; left: 50%; top: -10px; transform: translateX(-50%); padding: 0 8px; background: rgb(var(--surface, 255 255 255)); font: 600 11px/18px Figtree, sans-serif; text-transform: uppercase; color: #8b7f81; }
</style>
