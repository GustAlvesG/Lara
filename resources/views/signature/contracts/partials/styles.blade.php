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
</style>
