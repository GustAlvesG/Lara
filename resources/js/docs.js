/*
 | Docs (01/12/2026): o que a leitura e a prévia do editor fazem com o HTML
 | da documentação. Só nas telas do módulo (@vite no Blade), para não pesar o
 | app.js de toda tela.
 |
 |   - destaque de sintaxe nos blocos de código (highlight.js, só as
 |     linguagens que a TI usa — o pacote inteiro passa de 1 MB);
 |   - botão Copiar em cada bloco e a etiqueta da linguagem;
 |   - o índice lateral marca o título que está na tela.
 |
 | `window.DocsCode.enhance(el)` é chamado de novo pela prévia a cada
 | atualização (o Alpine do editor fica no Blade, como no Disparo).
 */
import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import dos from 'highlight.js/lib/languages/dos';
import ini from 'highlight.js/lib/languages/ini';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import markdown from 'highlight.js/lib/languages/markdown';
import nginx from 'highlight.js/lib/languages/nginx';
import php from 'highlight.js/lib/languages/php';
import plaintext from 'highlight.js/lib/languages/plaintext';
import powershell from 'highlight.js/lib/languages/powershell';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';

const languages = { bash, css, dos, ini, javascript, json, markdown, nginx, php, plaintext, powershell, python, sql, typescript, xml, yaml };
Object.entries(languages).forEach(([name, lang]) => hljs.registerLanguage(name, lang));
hljs.registerAliases(['sh', 'shell', 'zsh'], { languageName: 'bash' });
hljs.registerAliases(['ps', 'ps1', 'pwsh'], { languageName: 'powershell' });
hljs.registerAliases(['cmd', 'bat', 'batch'], { languageName: 'dos' });
hljs.registerAliases(['html', 'htm'], { languageName: 'xml' });
hljs.registerAliases(['js'], { languageName: 'javascript' });
hljs.registerAliases(['ts'], { languageName: 'typescript' });
hljs.registerAliases(['py'], { languageName: 'python' });
hljs.registerAliases(['yml'], { languageName: 'yaml' });
hljs.registerAliases(['tsql', 'mysql'], { languageName: 'sql' });
hljs.registerAliases(['text', 'txt'], { languageName: 'plaintext' });
hljs.registerAliases(['conf', 'env', 'toml'], { languageName: 'ini' });

const LABELS = { powershell: 'PowerShell', bash: 'Bash', sql: 'SQL', dos: 'CMD', xml: 'HTML', javascript: 'JS', typescript: 'TS', php: 'PHP', json: 'JSON', yaml: 'YAML', ini: 'Config', python: 'Python', css: 'CSS', nginx: 'Nginx', markdown: 'Markdown', plaintext: '' };

function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    // O Lara roda em http na rede interna: sem clipboard API, o jeito antigo.
    const area = document.createElement('textarea');
    area.value = text;
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    area.remove();
    return Promise.resolve();
}

function enhance(root) {
    if (!root) return;

    root.querySelectorAll('pre').forEach((pre) => {
        const code = pre.querySelector('code') || pre;
        const match = (code.className || '').match(/language-([a-z0-9+#_-]+)/i);
        const requested = match ? match[1].toLowerCase() : null;

        if (!code.dataset.highlighted) {
            if (requested && hljs.getLanguage(requested)) {
                code.innerHTML = hljs.highlight(code.textContent, { language: requested, ignoreIllegals: true }).value;
            }
            code.dataset.highlighted = 'yes';
            code.classList.add('hljs');
        }

        const language = requested ? (hljs.getLanguage(requested)?.name || requested) : null;
        const key = requested && hljs.getLanguage(requested) ? Object.keys(languages).find((k) => hljs.getLanguage(k) === hljs.getLanguage(requested)) : null;
        const label = key ? LABELS[key] : (requested || '');
        if (label) pre.dataset.lang = label; else if (language) pre.dataset.lang = language;

        if (!pre.querySelector('.doc-copy')) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'doc-copy';
            button.textContent = 'Copiar';
            button.addEventListener('click', () => {
                copyText(code.textContent).then(() => {
                    button.textContent = 'Copiado';
                    setTimeout(() => { button.textContent = 'Copiar'; }, 1600);
                });
            });
            pre.appendChild(button);
        }
    });
}

// O índice marca o último título que já passou do topo da tela.
function spyToc(toc, article) {
    const links = [...toc.querySelectorAll('a[href^="#"]')];
    const headings = links.map((a) => document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1)))).filter(Boolean);
    if (!headings.length) return;

    const update = () => {
        let current = headings[0];
        for (const h of headings) {
            if (h.getBoundingClientRect().top < 120) current = h; else break;
        }
        links.forEach((a) => a.setAttribute('aria-current', a.getAttribute('href') === '#' + current.id ? 'true' : 'false'));
    };

    window.addEventListener('scroll', update, { passive: true });
    update();
}

window.DocsCode = { enhance };

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-doc-content]').forEach((el) => enhance(el));
    const toc = document.querySelector('[data-doc-toc]');
    const article = document.querySelector('[data-doc-content]');
    if (toc && article) spyToc(toc, article);
});
