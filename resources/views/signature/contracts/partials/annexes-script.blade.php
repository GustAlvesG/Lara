{{--
    Desenha as páginas dos anexos em PDF ([data-ct-pdf]) com o pdf.js, a mesma
    versão do tablet de assinatura. Usado no leitor do contrato e no tablet da
    Gerência (que chama window.ctRenderAnnexes depois de montar o contrato).
    Se o pdf.js não carregar, fica o link "Abrir o PDF do anexo".
--}}
@once
<style>
    .ct-annexes { display: flex; flex-direction: column; gap: 18px; margin-top: 18px; }
    .ct-annex { padding: 22px 26px !important; }
    .ct-annex-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 12px; font-size: 13px; }
    .ct-annex-tag { font-size: 11px; color: #6e6161; border: 1px solid #d1c7c4; border-radius: 999px; padding: 1px 8px; }
    .ct-annex-tag.is-on { color: #2f6b3a; border-color: #9cc5a4; }
    .ct-annex-img { display: block; max-width: 100%; margin: 0 auto; }
    .ct-annex-pdf canvas { display: block; width: 100%; height: auto; margin: 0 auto 12px; box-shadow: 0 0 0 1px #e7e0de; }
</style>
<script>
    window.ctRenderAnnexes = function (root) {
        var alvos = Array.prototype.slice.call((root || document).querySelectorAll('[data-ct-pdf]:not([data-ct-done])'));
        if (!alvos.length) return;
        var desenhar = function () {
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            alvos.forEach(function (caixa) {
                caixa.setAttribute('data-ct-done', '1');
                pdfjsLib.getDocument({ url: caixa.getAttribute('data-ct-pdf'), withCredentials: true }).promise.then(function (pdf) {
                    var link = caixa.innerHTML;
                    caixa.innerHTML = '';
                    var pagina = function (n) {
                        if (n > pdf.numPages) { caixa.insertAdjacentHTML('beforeend', link); return; }
                        pdf.getPage(n).then(function (p) {
                            var vp = p.getViewport({ scale: 1.6 });
                            var c = document.createElement('canvas');
                            c.width = vp.width; c.height = vp.height;
                            caixa.appendChild(c);
                            p.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () { pagina(n + 1); });
                        });
                    };
                    pagina(1);
                }).catch(function () { caixa.removeAttribute('data-ct-done'); });
            });
        };
        if (window.pdfjsLib) { desenhar(); return; }
        var s = document.createElement('script');
        s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
        s.onload = desenhar;
        document.head.appendChild(s);
    };
    document.addEventListener('DOMContentLoaded', function () { window.ctRenderAnnexes(document); });
</script>
@endonce
