{{--
    Guia do usuário do módulo de assinatura — a página que aparece em
    Assinaturas → Guia e a fonte do PDF que ela oferece para baixar.

    É um documento HTML completo, com o CSS dele, e não um pedaço do layout do
    painel: entra na tela dentro de um iframe (signature/guide/index) e vira
    PDF pelo dompdf. Por causa do dompdf o CSS é o de sempre — tabelas e
    blocos, sem flex/grid.

    Fica INTEIRO dentro de um bloco verbatim: o texto ensina a escrever
    marcadores com colchetes e chaves, e o Blade tentaria interpretá-los. A
    única coisa dinâmica é o endereço da tela do tablet — o GuideController
    troca %%ENDERECO_DO_TABLET%% pelo caminho da rota depois de renderizar.
--}}
@verbatim
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Assinatura de documentos no Lara — Guia do dia a dia</title>

<style>
    @page { margin: 22mm 18mm 20mm 18mm; }

    body { font-family: "Segoe UI", "DejaVu Sans", Arial, sans-serif; font-size: 10.5pt; line-height: 1.5;
           color: #241a1d; margin: 0; background: #ffffff; }
    .page { max-width: 820px; margin: 0 auto; padding: 0 22px 60px; }
    /* No PDF a margem é a do papel (@page); a da tela sobraria em dobro. */
    @media print { .page { max-width: none; padding: 0; } }

    h1 { font-size: 25pt; line-height: 1.15; margin: 0 0 8px; color: #8a1538; }
    h2 { font-size: 17pt; line-height: 1.2; margin: 0 0 12px; padding-bottom: 7px; color: #8a1538;
         border-bottom: 2px solid #8a1538; page-break-after: avoid; }
    h3 { font-size: 12.5pt; margin: 22px 0 8px; color: #241a1d; page-break-after: avoid; }
    p { margin: 0 0 10px; }
    ul, ol { margin: 0 0 10px 22px; padding: 0; }
    li { margin-bottom: 5px; }
    a { color: #8a1538; }
    code, .mk { font-family: "Consolas", "DejaVu Sans Mono", monospace; font-size: 10pt; background: #fde9a8;
                padding: 1px 4px; border-radius: 3px; white-space: nowrap; }
    .section { page-break-before: always; padding-top: 6px; }
    .lead { font-size: 12.5pt; color: #5a4a4e; margin-bottom: 18px; }
    .small { font-size: 9.5pt; color: #6d6062; }

    /* Capa */
    .cover { padding: 26px 0 10px; }
    .cover .tag { font-size: 10pt; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: #6d6062; }
    .cover .bar { width: 70px; height: 6px; background: #8a1538; margin: 18px 0 22px; }

    /* Sumário */
    table.toc { width: 100%; border-collapse: collapse; margin-top: 20px; }
    table.toc td { padding: 7px 4px; border-bottom: 1px solid #e3ddde; vertical-align: top; }
    table.toc td.n { width: 34px; font-weight: bold; color: #8a1538; font-size: 13pt; }
    table.toc td.who { width: 170px; text-align: right; color: #6d6062; font-size: 9.5pt; }
    table.toc a { text-decoration: none; color: #241a1d; font-weight: bold; }

    /* Passos numerados */
    table.steps { width: 100%; border-collapse: collapse; margin: 6px 0 14px; }
    table.steps td { vertical-align: top; padding: 0 0 13px; }
    table.steps td.n { width: 42px; }
    .num { display: block; width: 28px; padding: 4px 0 5px; line-height: 1.3; border-radius: 14px;
           background: #8a1538; color: #ffffff; text-align: center; font-weight: bold; font-size: 11pt; }
    table.steps .t { font-weight: bold; }

    /* Avisos */
    .box { border-radius: 8px; padding: 11px 14px; margin: 12px 0 14px; page-break-inside: avoid; }
    .box p:last-child, .box ul:last-child { margin-bottom: 0; }
    .tip { background: #eef6f0; border-left: 5px solid #147a45; }
    .warn { background: #fbefd8; border-left: 5px solid #935700; }
    .stop { background: #fce4e4; border-left: 5px solid #c22b2b; }
    .box b.h { display: block; margin-bottom: 3px; }

    /* "Botão" e "menu" como aparecem na tela */
    .btn { background: #8a1538; color: #ffffff; font-weight: bold; font-size: 9.5pt;
           padding: 1px 9px 2px; border-radius: 9px; white-space: nowrap; }
    .btn2 { background: #eeeaea; color: #241a1d; font-weight: bold; font-size: 9.5pt;
            padding: 1px 9px 2px; border-radius: 9px; white-space: nowrap; }
    .menu { font-weight: bold; color: #8a1538; white-space: nowrap; }

    /* Folha do Word */
    .word { border: 1px solid #d0c7c9; background: #fffefb; padding: 16px 20px; margin: 10px 0 14px;
            font-family: "Times New Roman", "DejaVu Serif", serif; font-size: 10.5pt; line-height: 1.5;
            page-break-inside: avoid; }
    .word .cap { font-family: "Segoe UI", "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; font-weight: bold;
                 letter-spacing: 1px; text-transform: uppercase; color: #6d6062; margin-bottom: 8px; }
    .word p { margin: 0 0 7px; text-align: justify; }
    .word .ttl { text-align: center; font-weight: bold; }
    .word table { width: 100%; border-collapse: collapse; }
    .word td { width: 50%; padding: 8px 6px 0; vertical-align: top; }

    /* Tabelas de referência */
    table.ref { width: 100%; border-collapse: collapse; margin: 8px 0 14px; font-size: 9.5pt; }
    table.ref th { background: #f2ecea; text-align: left; padding: 5px 8px; border: 1px solid #d8cbc9; }
    table.ref td { padding: 5px 8px; border: 1px solid #d8cbc9; vertical-align: top; }

    /* Título e a tabela dele ficam na mesma página. */
    .keep { page-break-inside: avoid; }

    /* Caminho do documento */
    table.flow { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 12px 0 6px; }
    table.flow td { background: #f6e3e9; border-radius: 8px; padding: 9px 6px; text-align: center; font-size: 9.5pt;
                    vertical-align: top; width: 20%; }
    table.flow b { display: block; color: #8a1538; font-size: 10.5pt; margin-bottom: 2px; }

    /* Telas do tablet */
    table.tablet { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 8px 0 12px; }
    table.tablet td { border: 2px solid #d0c7c9; border-radius: 10px; padding: 9px 8px; vertical-align: top;
                      width: 25%; font-size: 9.5pt; }
    table.tablet b { display: block; color: #8a1538; margin-bottom: 3px; font-size: 10pt; }
    table.tablet .opt { color: #935700; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; }

    .foot { margin-top: 14px; padding-top: 8px; border-top: 1px solid #e3ddde; }
</style>
</head>
<body>
<div class="page">

<!-- ====================================================== CAPA -->
<div class="cover">
    <div class="tag">Lara · Clube dos Funcionários da CSN</div>
    <div class="bar"></div>
    <h1>Assinatura de documentos</h1>
    <p class="lead">Guia do dia a dia: como preparar um documento no Word, cadastrar o modelo, emitir o documento
        no balcão, acompanhar a assinatura no tablet — ou a distância, por <b>link</b> ou pelo <b>gov.br</b>, para quem
        não vem ao clube — e
        encontrar o documento assinado depois.</p>

    <table class="flow">
        <tr>
            <td><b>1. Word</b>Escrever o texto e marcar os campos</td>
            <td><b>2. Modelo</b>Enviar o Word e ajustar os campos</td>
            <td><b>3. Documento</b>Preencher os dados e congelar</td>
            <td><b>4. Tablet, link ou gov.br</b>A pessoa lê, confirma e assina</td>
            <td><b>5. Arquivo</b>PDF assinado, com comprovante</td>
        </tr>
    </table>
    <p class="small">Os passos 1 e 2 são feitos uma vez por tipo de documento. Os passos 3 a 5 se repetem a cada
        atendimento.</p>

    <table class="toc">
        <tr><td class="n">1</td><td><a href="#visao">Como funciona, em uma página</a></td><td class="who">todos</td></tr>
        <tr><td class="n">2</td><td><a href="#word">Preparar o documento no Word</a></td><td class="who">quem escreve os modelos</td></tr>
        <tr><td class="n">3</td><td><a href="#modelo">Cadastrar o modelo</a></td><td class="who">quem escreve os modelos</td></tr>
        <tr><td class="n">4</td><td><a href="#campos">Os tipos de campo e as perguntas no tablet</a></td><td class="who">quem escreve os modelos</td></tr>
        <tr><td class="n">5</td><td><a href="#revisar">Revisar um modelo e ajustar o papel timbrado</a></td><td class="who">quem escreve os modelos</td></tr>
        <tr><td class="n">6</td><td><a href="#documento">Emitir um documento no balcão</a></td><td class="who">atendimento</td></tr>
        <tr><td class="n">7</td><td><a href="#tablet">O que a pessoa vê no tablet</a></td><td class="who">atendimento</td></tr>
        <tr><td class="n">8</td><td><a href="#depois">Depois de assinado: onde está o documento e a revisão</a></td><td class="who">todos</td></tr>
        <tr><td class="n">9</td><td><a href="#govbr">Assinatura pelo gov.br (quem não vem ao balcão)</a></td><td class="who">atendimento</td></tr>
        <tr><td class="n">10</td><td><a href="#remota">Assinatura a distância por link (sem gov.br)</a></td><td class="who">atendimento</td></tr>
        <tr><td class="n">11</td><td><a href="#menores">Termo de Menores (tablet, balcão, site e entrada dos eventos)</a></td><td class="who">organização dos eventos, entrada</td></tr>
        <tr><td class="n">12</td><td><a href="#diretoria">Assinatura da Diretoria (diretores no tablet)</a></td><td class="who">atendimento, diretoria</td></tr>
        <tr><td class="n">13</td><td><a href="#contratos">Contratos: redigir, validar na Gerência e mandar assinar</a></td><td class="who">quem redige contratos, Gerência</td></tr>
        <tr><td class="n">14</td><td><a href="#problemas">Problemas comuns</a></td><td class="who">todos</td></tr>
        <tr><td class="n">15</td><td><a href="#cola">Cola rápida dos marcadores</a></td><td class="who">quem escreve os modelos</td></tr>
    </table>
</div>

<!-- ====================================================== 1 -->
<div class="section" id="visao">
    <h2>1. Como funciona, em uma página</h2>

    <p>O sistema trabalha com duas coisas diferentes, e vale não confundir:</p>
    <table class="ref">
        <tr><th style="width:24%">O que é</th><th>Para que serve</th><th style="width:26%">Quem mexe</th></tr>
        <tr>
            <td><b>Modelo</b></td>
            <td>O texto-padrão de um tipo de documento (termo, ficha, contrato). É cadastrado uma vez.</td>
            <td>Gerência, jurídico</td>
        </tr>
        <tr>
            <td><b>Documento</b></td>
            <td>Um modelo preenchido para uma pessoa. É o que vai para o tablet e é assinado.</td>
            <td>Atendimento</td>
        </tr>
    </table>

    <h3>Onde fica cada coisa no menu</h3>
    <ul>
        <li><span class="menu">Assinaturas → Modelos</span> — cadastrar e revisar modelos; ajustar o cabeçalho e o rodapé.</li>
        <li><span class="menu">Assinaturas → Documentos</span> — emitir um documento, acompanhar a assinatura e baixar o PDF.
            Na página de cada documento, o quadro <span class="menu">Assinatura remota</span> envia o link por e-mail
            (seção 10), e a aba <span class="menu">Assinatura gov.br</span> é o caminho pelo gov.br (seção 9).</li>
        <li>O <b>tablet do balcão</b> fica aberto na tela de assinatura (endereço do sistema terminado em
            <code>%%ENDERECO_DO_TABLET%%</code>) e não precisa de login.</li>
        <li><span class="menu">Assinaturas → Termo de Menores</span> — o termo de cada evento, o pareamento do
            tablet de autoatendimento e o histórico de menores autorizados (seção 11).</li>
        <li><span class="menu">Assinaturas → Diretoria</span> — as áreas da diretoria e quem assina por cada uma,
            titular e substitutos (seção 12).</li>
        <li><span class="menu">Contratos → Contratos</span> (módulo próprio no menu desde 04/11/2026; a assinatura fica em <span class="menu">Contratos → Assinaturas</span>) — redigir um contrato em cláusulas, mandar para a
            validação da Gerência e, aprovado, gerar o documento de assinatura (seção 13).</li>
        <li>Um item do menu que não aparece para você depende de permissão: peça o acesso à TI.</li>
        <li><b>Cada setor vê o que é seu:</b> os documentos que emitiu, a revisão deles e os modelos que usa.
            Gerência, Diretoria e TI veem os de todos os setores e podem trocar o setor de um documento.</li>
    </ul>

    <h3>Três formas de assinar</h3>
    <table class="ref">
        <tr><th style="width:24%">Forma</th><th>Quando usar</th></tr>
        <tr>
            <td><b>Tablet do balcão</b></td>
            <td>A pessoa está no clube. Ela lê no tablet, confirma a identidade e assina com o dedo. É o caminho de
                todo dia (seções 6 e 7).</td>
        </tr>
        <tr>
            <td><b>Link por e-mail</b></td>
            <td>A pessoa não pode vir. Ela recebe um link, abre no celular ou no computador, confirma o CPF, assina na
                tela e tira uma foto (seção 10).</td>
        </tr>
        <tr>
            <td><b>gov.br</b></td>
            <td>A pessoa não pode vir e prefere a conta gov.br. Ela recebe o PDF por e-mail, assina no gov.br e devolve
                o arquivo; o sistema confere a assinatura (seção 9).</td>
        </tr>
    </table>
    <p class="small">Tablet e link podem ser usados no mesmo documento, um para cada pessoa. O gov.br não se mistura:
        quando um documento vai para o gov.br, todos assinam por lá. A seção 9 explica por quê.</p>

    <h3>As situações de um documento</h3>
    <table class="ref">
        <tr><th style="width:26%">Situação</th><th>O que significa</th></tr>
        <tr><td><b>Rascunho</b></td><td>Ainda pode ser editado. Não aparece no tablet.</td></tr>
        <tr><td><b>Aguardando assinatura</b></td><td>Foi congelado: o texto e os dados não mudam mais. Pode ser liberado para o tablet.</td></tr>
        <tr><td><b>Pendente envio de anexo</b></td><td>Todos assinaram, mas falta um <b>anexo obrigatório</b>. O PDF final só
            sai depois dele; o quadro Anexos diz qual.</td></tr>
        <tr><td><b>Assinado</b></td><td>Todos assinaram. O sistema está montando o PDF final (leva alguns segundos).</td></tr>
        <tr><td><b>Assinado*</b></td><td>Todos assinaram e o PDF assinado está pronto para baixar e enviar, mas falta a
            revisão interna. Continua assim também se a revisão deu <b>Com pendência</b>.</td></tr>
        <tr><td><b>Finalizado</b></td><td>A revisão interna deu <b>Tudo em ordem</b>. O Termo de Menores e os contratos não
            passam pela revisão e chegam aqui direto.</td></tr>
        <tr><td><b>Recusado, Cancelado ou Expirado</b></td><td>Encerrado sem assinatura: a pessoa recusou no tablet, o
            atendente cancelou, ou ninguém assinou dentro do prazo (por padrão, 7 dias do congelamento no balcão e
            7 dias da preparação pelo gov.br; contrato não tem prazo, nem o documento em que só falta a diretoria).</td></tr>
    </table>

    <div class="box warn">
        <b>A regra mais importante:</b> depois de <b>congelado</b>, o documento não pode ser corrigido — só cancelado
        e emitido de novo. Confira o texto com a pessoa <b>antes</b> de congelar.
    </div>
</div>

<!-- ====================================================== 2 -->
<div class="section" id="word">
    <h2>2. Preparar o documento no Word</h2>
    <p class="lead">Você escreve o documento no Word, como sempre, e marca com colchetes duplos os lugares onde
        entra uma informação que muda a cada atendimento.</p>

    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td><span class="t">Abra o documento no Word.</span><br>
                Se ele só existe em PDF ou no formato antigo <code>.doc</code>, abra-o no Word e use
                <b>Arquivo → Salvar como → Documento do Word (.docx)</b>. O sistema só aceita <code>.docx</code>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Onde entra um dado, escreva o nome do campo entre colchetes duplos.</span><br>
                Por exemplo <span class="mk">[[Data do evento]]</span> ou <span class="mk">[[Valor total]]</span>.
                O que você escrever ali é o nome que o atendente vai ver na hora de preencher — escolha um nome claro.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Onde a pessoa assina, escreva <span class="mk">[[assinatura]]</span> numa linha só dela.</span><br>
                Não escreva o nome nem o CPF de quem assina: eles entram sozinhos ali, embaixo da linha.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td><span class="t">Salve como .docx.</span> Está pronto para enviar ao sistema (capítulo 3).</td>
        </tr>
    </table>

    <div class="word">
        <div class="cap">Exemplo — termo de uma pessoa só</div>
        <p class="ttl">TERMO DE RESPONSABILIDADE</p>
        <p>Declaro estar ciente das condições de uso do espaço <span class="mk">[[Espaço utilizado]]</span> do Clube
            dos Funcionários da CSN, pelo período de <span class="mk">[[Validade do termo]]</span>.</p>
        <p>Telefone para contato: <span class="mk">[[Telefone]]</span></p>
        <p>Volta Redonda, <span class="mk">[[Data da assinatura]]</span>.</p>
        <p><span class="mk">[[assinatura]]</span></p>
    </div>

    <h3>Documento com mais de uma parte (contrato)</h3>
    <p>Quando duas partes assinam, cada uma no seu lugar, diga quem assina em cada ponto:
        <span class="mk">[[assinatura: Contratante]]</span> e <span class="mk">[[assinatura: Contratado]]</span>.
        O nome depois dos dois-pontos sai impresso embaixo do nome de quem assinar.</p>
    <p>Para as duas assinaturas ficarem <b>lado a lado</b>, escreva os dois marcadores em linhas seguidas, ou
        coloque-os nas duas células de uma tabela do Word:</p>

    <div class="word">
        <div class="cap">Exemplo — fim de um contrato</div>
        <p>E, por estarem justas e contratadas, as partes assinam o presente instrumento.</p>
        <table>
            <tr>
                <td><span class="mk">[[assinatura: Contratante]]</span></td>
                <td><span class="mk">[[assinatura: Contratado]]</span></td>
            </tr>
        </table>
    </div>

    <div class="keep">
    <h3>O que o sistema aproveita do seu Word</h3>
    <table class="ref">
        <tr><th style="width:50%">Entra no documento</th><th>Não entra</th></tr>
        <tr>
            <td>Parágrafos e títulos (estilos Título 1, 2, 3)<br>
                Negrito, itálico e sublinhado<br>
                Marcadores (bolinhas) e tabelas<br>
                Numeração automática das cláusulas</td>
            <td>Fonte, cor, tamanho e alinhamento do texto<br>
                Cabeçalho e rodapé do Word<br>
                Imagens e caixas de texto<br>
                Células mescladas de tabela</td>
        </tr>
    </table>
    </div>
    <p>A aparência é a mesma em todos os documentos: a fonte padrão do sistema, com o cabeçalho e o rodapé da
        empresa (capítulo 5). O logotipo não precisa estar no Word.</p>

    <div class="box tip">
        <b class="h">Dicas que evitam retrabalho</b>
        <ul>
            <li>Use sempre <b>dois</b> colchetes de cada lado. <code>[Data]</code> ou <code>{{Data}}</code> não são reconhecidos.</li>
            <li>O mesmo campo pode aparecer várias vezes no texto: escreva o nome igual e ele é preenchido uma vez só.</li>
            <li>Não escreva o título do documento no topo do Word: o título é impresso automaticamente.</li>
            <li>Imagens do Word não entram no modelo. Para um documento com imagens, envie-o pronto em PDF
                (capítulo 6).</li>
            <li>Se o campo é um valor em dinheiro, não escreva <code>R$</code> antes do marcador — o sistema já escreve
                (veja "Valor em reais" no capítulo 4).</li>
            <li>Se o documento passou por revisão com "controlar alterações", aceite as alterações antes de enviar.</li>
        </ul>
    </div>
</div>

<!-- ====================================================== 3 -->
<div class="section" id="modelo">
    <h2>3. Cadastrar o modelo</h2>
    <p class="lead">Com o .docx pronto, o cadastro leva poucos minutos. O sistema lê o arquivo e monta a lista de
        campos sozinho.</p>

    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Abra <span class="menu">Assinaturas → Modelos</span> e clique em <span class="btn">Novo modelo</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Dê um nome e uma descrição.</span><br>
                O <b>nome</b> é o título que sai no documento e o nome da pasta onde os assinados são guardados.
                A <b>descrição</b> ajuda o atendente a escolher o modelo certo ("Para quem usa piscina ou academia").</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Clique em <span class="btn">Escolher arquivo .docx</span> e selecione o seu Word.</span><br>
                Em alguns segundos aparece a mensagem com quantos campos foram encontrados, e logo abaixo a prévia
                <b>Como o documento vai ficar</b>. Na prévia, cada campo aparece destacado: em amarelo o que o
                atendente preenche, em azul o que a pessoa responde no tablet, em cinza o que o sistema preenche.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td><span class="t">Confira a lista "Campos do documento".</span><br>
                Para cada campo, veja o <b>Tipo</b> (o sistema sugere um pelo nome — troque se estiver errado),
                marque <b>Obrigatório</b> se não puder ficar em branco e, se quiser, escreva a <b>Pergunta no
                tablet</b>. Quem responde cada campo não se decide aqui: é no documento. O capítulo 4 explica.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">5</span></td>
            <td><span class="t">Se o documento tem partes, confira "Quem assina".</span><br>
                As partes do Word (Contratante, Contratado) já chegam listadas. Ajuste o nome se precisar.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">6</span></td>
            <td><span class="t">Escolha as regras de assinatura</span> (tabela abaixo).</td>
        </tr>
        <tr>
            <td class="n"><span class="num">7</span></td>
            <td>Clique em <span class="btn">Criar modelo</span>. Ele já fica disponível para o atendimento.</td>
        </tr>
    </table>

    <div class="keep">
    <h3>As regras de assinatura</h3>
    <table class="ref">
        <tr><th style="width:30%">Opção</th><th>O que faz</th></tr>
        <tr>
            <td><b>Conferência de identidade</b></td>
            <td>O que a pessoa digita no tablet antes de assinar: os <b>quatro primeiros dígitos do CPF</b> (o
                normal), o <b>CPF completo</b> (para contratos) ou o <b>código enviado por e-mail</b> — o sistema
                manda um código de 6 números ao e-mail do signatário, e a pessoa o digita no tablet. Nessa última,
                todo signatário precisa ter e-mail para o documento ser congelado.</td>
        </tr>
        <tr>
            <td><b>Capturar foto na confirmação</b></td>
            <td>O tablet tira uma foto de quem assina, como comprovante. A pessoa é avisada antes.</td>
        </tr>
        <tr>
            <td><b>Visto em todas as páginas</b></td>
            <td>Depois de assinar, a pessoa faz a rubrica no tablet, e ela é aplicada ao pé de cada página do
                documento. Use nos contratos.</td>
        </tr>
        <tr>
            <td><b>Prazo de guarda (meses)</b></td>
            <td>Por quanto tempo o documento deve ser guardado. É só um registro: nada é apagado sozinho.</td>
        </tr>
    </table>
    </div>

    <div class="box warn">
        <b class="h">"Sem conferência" é a opção mais fraca</b>
        Com ela, o tablet não pede nada para confirmar quem assina: a única prova é o atendente ter liberado o
        documento para aquela pessoa. Prefira os quatro dígitos, o CPF completo ou o código por e-mail.
    </div>

    <div class="box tip">
        <b class="h">Se a prévia não ficou como você esperava</b>
        Corrija no Word e clique de novo em <span class="btn">Escolher arquivo .docx</span>. Os ajustes que você já
        fez nos campos (tipo, pergunta, opções) são mantidos para os campos que continuam existindo. Nada é gravado
        até você clicar em <b>Criar modelo</b>.
    </div>
</div>

<!-- ====================================================== 4 -->
<div class="section" id="campos">
    <h2>4. Os tipos de campo e as perguntas no tablet</h2>

    <div class="keep">
    <h3>Quem preenche cada campo</h3>
    <table class="ref">
        <tr><th style="width:30%">Quem</th><th>Como configurar</th><th style="width:30%">Quando usar</th></tr>
        <tr>
            <td><b>O atendente</b>, ao preparar o documento</td>
            <td>É o padrão: no documento, preencha o campo.</td>
            <td>Dados do atendimento: espaço, data do evento, valor.</td>
        </tr>
        <tr>
            <td><b>Quem assina</b>, no tablet</td>
            <td>No <b>documento</b>, marque <b>Perguntar ao signatário</b> ao lado do campo. No modelo, escreva, se
                quiser, a <b>Pergunta no tablet</b> (por exemplo "Qual é o seu telefone para contato?"); em branco,
                a pergunta é o nome do campo. Documento com pergunta ao signatário só é assinado no tablet — para
                o gov.br, preencha todos os campos.</td>
            <td>Dados que só a pessoa sabe ou que ela precisa declarar: telefone, e-mail, opções de uso.</td>
        </tr>
        <tr>
            <td><b>O sistema</b>, sozinho</td>
            <td>Escolha o tipo <b>Data da assinatura — automática</b>.</td>
            <td>A data do documento.</td>
        </tr>
    </table>
    </div>

    <div class="box tip">
        <b class="h">Campo que a pessoa nunca responde: "Só o atendente responde"</b>
        Valor, número do contrato, desconto: no modelo, marque <b>Só o atendente responde</b> no campo. No documento
        ele aparece sem a opção <b>Perguntar ao signatário</b> ("Só o atendente responde (regra do modelo)"), e nem o
        link remoto o pergunta.
    </div>

    <h3>Os tipos</h3>
    <table class="ref">
        <tr><th style="width:27%">Tipo</th><th style="width:36%">O que a pessoa digita</th><th>Como sai no documento</th></tr>
        <tr><td>Texto</td><td>Qualquer texto curto</td><td>Como foi digitado</td></tr>
        <tr><td>Texto longo</td><td>Várias linhas</td><td>Como foi digitado</td></tr>
        <tr><td>Número</td><td>150 ou 2,5</td><td>150 ou 2,5</td></tr>
        <tr><td>Valor em reais (R$)</td><td>1.500,00</td><td>R$ 1.500,00</td></tr>
        <tr><td>CPF</td><td>Com ou sem pontos; o sistema confere se é válido</td><td>123.456.789-09</td></tr>
        <tr><td>CNPJ</td><td>Com ou sem pontos; o sistema confere se é válido</td><td>11.222.333/0001-81</td></tr>
        <tr><td>E-mail</td><td>Um endereço válido</td><td>maria@exemplo.com</td></tr>
        <tr><td>Telefone</td><td>DDD e número</td><td>(24) 99999-1234</td></tr>
        <tr><td>CEP</td><td>8 números</td><td>27255-125</td></tr>
        <tr><td>Data abreviada</td><td>Escolhe no calendário</td><td>03/10/2026</td></tr>
        <tr><td>Data por extenso</td><td>Escolhe no calendário</td><td>3 de outubro de 2026</td></tr>
        <tr><td>Hora</td><td>14:30</td><td>14:30</td></tr>
        <tr><td>Opção única</td><td>Escolhe <b>uma</b> das opções que você listou</td><td>A opção escolhida</td></tr>
        <tr><td>Múltipla escolha</td><td>Marca <b>várias</b> das opções que você listou</td><td>Piscina, Academia e Quadra</td></tr>
        <tr><td>Sim ou não</td><td>Sim / Não</td><td>Sim ou Não</td></tr>
        <tr><td>Data da assinatura — automática</td><td>Ninguém digita</td><td>A data do dia, abreviada ou por extenso</td></tr>
    </table>

    <h3>Campos de escolha: como informar as opções</h3>
    <p>Ao escolher <b>Opção única</b> ou <b>Múltipla escolha</b>, aparece a caixa de opções. Escreva cada opção
        numa linha. São necessárias pelo menos duas.</p>

    <div class="box warn">
        <b class="h">Atenção ao "Valor em reais"</b>
        Esse tipo já escreve o <code>R$</code>. Se o texto do Word tiver <code>R$ [[Valor]]</code>, o documento sai
        com "R$ R$ 1.500,00". Deixe só <span class="mk">[[Valor]]</span> no texto.
    </div>

    <div class="box tip">
        <b class="h">Sobre a data automática</b>
        A data é a do dia em que a pessoa abre o documento no tablet para assinar, e não a do dia em que o atendente
        o preparou. Em documento com mais de um signatário, vale a data do primeiro que assinar.
    </div>
</div>

<!-- ====================================================== 5 -->
<div class="section" id="revisar">
    <h2>5. Revisar um modelo e ajustar o papel timbrado</h2>

    <h3>Revisar o texto de um modelo</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Em <span class="menu">Assinaturas → Modelos</span>, abra o modelo e clique em <span class="btn">Revisar</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Envie o Word corrigido em <span class="btn">Escolher arquivo .docx</span> — ou ajuste só os campos e as regras.<br>
                Não tem mais o Word original? Clique em <span class="btn2">Baixar o texto atual em Word</span> (ou em
                <span class="btn2">Baixar Word</span>, na tela do modelo): sai o texto que está valendo, com os campos
                entre colchetes. Edite no Word, sem mexer no que está entre os colchetes, salve e envie. Os campos
                voltam com o tipo, a pergunta e as opções que já tinham. No histórico de versões, o link
                <b>Word</b> baixa o texto de uma versão anterior.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>Clique em <span class="btn">Salvar como versão 2</span> (o número sobe a cada revisão).</td>
        </tr>
    </table>

    <div class="box tip">
        <b class="h">Revisar nunca altera o que já foi assinado</b>
        Cada revisão cria uma <b>versão nova</b>. Os documentos já emitidos continuam com o texto da versão em que
        foram gerados; os próximos usam a nova. O histórico de versões fica na página do modelo.
    </div>

    <p>Um modelo que já gerou documentos não é apagado: ao excluí-lo, ele fica <b>inativo</b>. Os inativos saem da
        lista principal e ficam na aba <b>Inativos</b> de <span class="menu">Assinaturas → Modelos</span>.</p>

    <div class="keep">
    <h3>Exigir outro modelo junto (modelo vinculado)</h3>
    <p>Quando quem assina um modelo precisa assinar também outro (todo contrato de locação leva o termo de uso de
        imagem, por exemplo). <b>O vínculo vale num sentido só</b>: quem assina o contrato assina o termo, mas um
        documento só do termo não traz o contrato.</p>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>No modelo principal, em <span class="btn">Revisar</span>, vá a <b>Modelos exigidos junto</b>, escolha o
                outro modelo e clique em <span class="btn2">+ Exigir este modelo</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Campos:</span> para cada campo do outro modelo, escolha <b>Mesmo campo que…</b> (um
                campo deste modelo do mesmo tipo, mesmo com nome diferente, como "Nome completo" e "Nome") ou
                <b>Campo próprio</b>. Campo ligado é preenchido uma vez e sai nos dois textos. Os de mesmo nome e
                mesmo tipo já vêm ligados.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Onde assina:</span> para cada parte do outro modelo, <b>junto com todos</b>, <b>na
                parte deste modelo</b> escolhida, ou <b>parte nova</b> — que se soma às deste modelo e pede um
                signatário a mais no documento.</td>
        </tr>
    </table>
    <div class="box tip">
        <b class="h">No documento</b>
        O texto do outro modelo entra no <b>mesmo PDF</b>, em página nova, e a assinatura aparece no lugar de cada
        texto. Valem as regras mais exigentes dos dois (foto, conferência de identidade, visto), e os anexos e itens
        de revisão se somam. Revisar o outro modelo depois não muda documento já criado; desativado, ele trava os
        documentos novos do principal até o vínculo sair.
    </div>
    </div>

    <h3>Cabeçalho e rodapé da empresa</h3>
    <p>O papel timbrado é <b>um só</b> para todos os documentos.</p>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Em <span class="menu">Assinaturas → Modelos</span>, clique em <span class="btn2">Cabeçalho e rodapé</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Envie a imagem do cabeçalho e a do rodapé</span> (PNG ou JPG, até 2 MB cada).<br>
                Informe a altura em milímetros e a posição (esquerda, centro ou direita). Para uma arte que vai de
                uma borda à outra da folha, marque <b>Ocupar a largura inteira do papel</b>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Se quiser, preencha o "Texto do rodapé"</span> — uma linha com razão social, CNPJ e endereço.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td>Clique em <span class="btn">Salvar papel timbrado</span> e depois em <b>Ver exemplo em PDF</b> para conferir.</td>
        </tr>
    </table>
    <p>O código de validação continua no rodapé de todas as páginas. A mudança vale para os documentos congelados
        <b>a partir dali</b>; os anteriores mantêm o cabeçalho que tinham.</p>
</div>

<!-- ====================================================== 6 -->
<div class="section" id="documento">
    <h2>6. Emitir um documento no balcão</h2>
    <p class="lead">Este é o passo a passo de cada atendimento.</p>

    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Abra <span class="menu">Assinaturas → Documentos</span>, clique em <span class="btn">Novo documento</span>
                e escolha o modelo.<br>
                A tela é dividida em passos — <b>1. Documento</b>, <b>2. Signatários</b>, <b>3. Dados do
                documento</b>, <b>4. Anexos</b> —, um de cada vez. Confira o título e clique em
                <span class="btn">Continuar</span>; <span class="btn2">Voltar</span> e os nomes dos passos, no alto,
                levam de volta a um passo já visto.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Informe quem vai assinar.</span><br>
                Cada pessoa tem um cartão — "Signatário 1", "Signatário 2". Se o modelo tem partes, comece por
                <b>Assina como</b>: a parte escolhida entra no título do cartão ("Signatário 1 - Contratante").<br>
                Digite o nome, o título ou o CPF em <b>Buscar associado</b> e clique no resultado: nome, CPF, e-mail e
                telefone são preenchidos. Pelo <b>título</b> aparecem o titular e os dependentes. Quem não é
                associado é digitado à mão. O <b>e-mail</b> é o que permite à pessoa receber a via assinada.<br>
                Quem tem <b>usuário no Lara</b> (um funcionário, um gerente): busque em <b>Usuário do Lara</b> pelo nome,
                matrícula ou e-mail. Os dados vêm do cadastro dele, travados, e ele assina pelo QR ou pelo link como
                qualquer pessoa. Usuário sem CPF no cadastro não pode ser escolhido. No modelo, uma parte pode já trazer o
                usuário (<b>Assinada por um usuário do Lara</b>).<br>
                Para mais gente (uma testemunha, um responsável legal), use <b>+ Acrescentar signatário</b> — até
                cinco.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Preencha os "Dados do documento".</span><br>
                Aparecem todos os campos do modelo, cada um com a mesma pergunta que o tablet faz (o nome do campo
                fica embaixo, em letra pequena, quando é diferente); os com <b>*</b> são obrigatórios. Para que a própria pessoa
                responda um campo no tablet, marque <b>Perguntar ao signatário</b> ao lado dele: o campo some e vira
                pergunta. Se o documento for para o <b>gov.br</b>, não marque nenhum — lá não há perguntas. Um aviso
                logo abaixo mostra o que o sistema preenche sozinho.<br>
                Quase sempre o nome, o CPF e o contato pedidos são os de quem assina: clique em
                <span class="btn2">Preencher com os dados dos signatários</span> e confira os campos destacados.
                O que não for preenchido sozinho tem, embaixo, a lista <b>Usar dados do signatário…</b> — escolha
                ali o dado e de quem.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td>Clique em <span class="btn">Criar rascunho</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">5</span></td>
            <td><span class="t">Confira o texto com a pessoa.</span><br>
                A página do documento mostra o texto já preenchido. Se algo estiver errado, clique em
                <span class="btn2">Editar</span> e corrija.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">6</span></td>
            <td><span class="t">Clique em <span class="btn">Congelar e liberar</span> e confirme.</span><br>
                A partir daqui o documento não muda mais. A situação passa a "Aguardando assinatura".</td>
        </tr>
        <tr>
            <td class="n"><span class="num">7</span></td>
            <td><span class="t">No quadro "Assinatura no tablet", clique em <span class="btn">Liberar para assinatura</span>.</span><br>
                Aparece um QR Code com contagem regressiva (por padrão, 5 minutos). Peça para a pessoa apontar a
                câmera do tablet para ele.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">8</span></td>
            <td><span class="t">Acompanhe pela sua tela.</span><br>
                Ela mostra, sozinha, em que etapa a pessoa está: tablet conectado, documento visualizado, identidade
                confirmada, assinado. Quando termina, a página se atualiza.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">9</span></td>
            <td><span class="t">Se houver outro signatário,</span> clique de novo em <span class="btn">Liberar para
                assinatura</span>: é um QR Code por pessoa. <b>A ordem é livre</b> — com mais de uma pessoa
                faltando, escolha em <b>Quem vai assinar agora</b> quem está no balcão.</td>
        </tr>
    </table>

    <div class="keep">
    <h3>Situações do balcão</h3>
    <table class="ref">
        <tr><th style="width:38%">Aconteceu</th><th>O que fazer</th></tr>
        <tr><td>O QR Code expirou antes de a pessoa ler</td><td>Clique em <span class="btn2">Gerar outro código</span>.</td></tr>
        <tr><td>Liberei para a pessoa errada, ou ela desistiu</td><td>Clique em <b>Cancelar liberação</b>. O documento continua valendo; libere de novo quando for a hora.</td></tr>
        <tr><td>A pessoa demorou e o tablet voltou à tela inicial</td><td>A sessão do tablet dura 15 minutos por padrão. Gere outro código e recomece.</td></tr>
        <tr><td>Percebi um erro depois de congelar</td><td>Clique em <b>Cancelar</b> no topo da página e emita um documento novo.</td></tr>
        <tr><td>O tablet não tem câmera funcionando</td><td>Se aparecer na sua tela "Sem câmera no tablet? Dite este código", dite o código de 8 caracteres; no tablet, a pessoa toca em <b>Digitar código</b>.</td></tr>
        <tr><td>O sistema não deixa congelar</td><td>Leia a mensagem: falta um campo obrigatório, um signatário, ou alguém para assinar por uma das partes.</td></tr>
        <tr><td>Todos assinaram, mas o documento não conclui</td><td>Falta um anexo obrigatório: o quadro <b>Anexos</b> diz qual. Envie, e o documento conclui sozinho.</td></tr>
        <tr><td>O tablet diz "Aguardando o atendente conferir as suas respostas"</td><td>Confira as respostas no quadro <b>Conferência das respostas</b> e aprove, devolva ou corrija (abaixo).</td></tr>
    </table>
    </div>

    <div class="keep">
    <h3>Conferência das respostas (documento com perguntas no tablet)</h3>
    <p>Quando há campo marcado para <b>Perguntar ao signatário</b>, a pessoa só assina no balcão depois que você
        confere as respostas. No quadro <b>Assinatura no tablet</b>, o cartão <b>Conferência das respostas</b> mostra
        o que ela digita, <b>campo a campo</b>. Quando ela toca em <i>Continuar</i>, aparece "Aguardando a sua
        conferência":</p>
    <table class="ref">
        <tr><th style="width:32%">Botão</th><th>O que acontece</th></tr>
        <tr><td><span class="btn">Aprovar respostas</span></td><td>O tablet libera o aceite e a assinatura.</td></tr>
        <tr><td><span class="btn2">Devolver com observação</span></td><td>Escreva o que corrigir. O tablet volta às perguntas com o seu recado; o reenvio volta para a sua conferência.</td></tr>
        <tr><td><span class="btn2">Corrigir</span></td><td>Você ajusta as respostas e clica em <b>Salvar correção e aprovar</b>. O documento é refeito, e a pessoa lê de novo antes de assinar.</td></tr>
    </table>
    <p>Se a pessoa mudar uma resposta depois da aprovação, a conferência volta. Depois da primeira assinatura as
        respostas não mudam mais, e os próximos signatários não passam por ela. Link remoto, diretoria e Termo de
        Menores não têm conferência.</p>
    </div>

    <div class="keep">
    <h3>Anexos: identidade, comprovante</h3>
    <p>O modelo pode pedir arquivos — identidade, comprovante de residência —, e o documento pode pedir outros, só
        dele, no passo <b>Anexos</b> do formulário (<span class="btn2">+ Pedir anexo</span>, marcando
        <b>Obrigatório</b> se for o caso).</p>
    <ul>
        <li>Envie os arquivos na página do documento, no quadro <b>Anexos</b> (depois de congelar, ele fica logo acima
            do texto): escolha o arquivo — ou <b>vários de uma vez</b>, até 10, como frente e verso — e clique em
            <span class="btn">Enviar</span>. Faltou algum? <span class="btn2">Enviar mais arquivos</span> no
            mesmo item. Um arquivo que ninguém pediu vai em <b>Outro anexo</b>, com o nome do que é.</li>
        <li>Aceita <b>PDF, JPG ou PNG</b>, até 10 MB cada. Foto do celular serve.</li>
        <li>Os anexos podem chegar antes ou depois da assinatura. Mas o documento só <b>conclui</b> com os
            <b>obrigatórios</b>: se todos assinaram e falta algum, ele fica <b>Assinado</b>, esperando, e conclui
            sozinho quando o último chegar.</li>
        <li>No rascunho, dá para remover e enviar de novo. Depois de congelar, ainda dá para enviar, mas o que foi
            enviado não sai mais. Concluído, nada muda.</li>
        <li>Os anexos não entram no PDF assinado: ficam guardados com ele, e o manifesto lista cada um. Não vão na
            via por e-mail.</li>
    </ul>
    </div>

    <h3 style="page-break-before: always; margin-top: 0;">Documento pronto, com imagens: enviar em PDF</h3>
    <p>Para um documento que precisa ir <b>como está</b>, com fotos ou diagramação própria (o modelo guarda só o
        texto). O PDF entra inteiro; o sistema só acrescenta assinaturas, visto e uma linha de validação no pé da
        página — deixe 2 cm livres no rodapé. Arquivo recusado? Use <b>Imprimir → Salvar como PDF</b> e envie o novo.</p>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Em <span class="btn">Novo documento</span>, escolha <b>Enviar documento pronto (PDF)</b>. Informe o
                título, o arquivo, as regras de assinatura e quem assina, e clique em
                <span class="btn">Enviar e criar rascunho</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td><span class="t">Marque o lugar de cada assinatura.</span><br>
                Em <b>Lugar das assinaturas</b>, clique no nome da pessoa e depois no documento, em cima da linha
                onde ela assina. Repita para cada um e clique em <span class="btn">Salvar lugares</span>. Quem ficar
                sem lugar assina numa folha de assinaturas ao fim. Depois, congele e libere como sempre.</td>
        </tr>
    </table>
</div>

<!-- ====================================================== 7 -->
<div class="section" id="tablet">
    <h2>7. O que a pessoa vê no tablet</h2>
    <p class="lead">Conhecer as telas ajuda a orientar quem está assinando. As etapas marcadas como "se o modelo
        pedir" só aparecem em alguns modelos.</p>

    <table class="tablet">
        <tr>
            <td><b>1. Leitura do QR</b>A pessoa aponta a câmera para o código na tela do atendente.</td>
            <td><span class="opt">se o modelo pedir</span><b>2. Perguntas</b>"Antes de ler, responda": as perguntas do modelo. Depois, <i>Continuar</i>.</td>
            <td><b>3. Documento</b>Rola o texto até o fim; só então o botão vira <i>Li o documento</i>.</td>
            <td><b>4. Identidade</b>Digita os quatro primeiros dígitos do CPF (ou o CPF completo, ou o código que
                chegou no e-mail). Sem o código, <b>Não recebi o código</b> (depois de um minuto): a primeira vez
                manda outro; a segunda deixa fotografar ou anexar um documento de identidade e seguir.</td>
        </tr>
        <tr>
            <td><b>5. Aceite</b>Marca "Li e concordo" e, quando o modelo pede foto, marca também que
                <b>autoriza a captura da imagem</b> — sem as duas marcações o tablet não segue. Se quiser, pede a
                via por e-mail. Com perguntas, espera a <b>conferência do atendente</b>.</td>
            <td><b>6. Assinatura</b>Assina com o dedo ou a caneta. <i>Limpar</i> apaga e deixa refazer.</td>
            <td><span class="opt">se o modelo pedir</span><b>7. Visto</b>"Agora faça o seu visto": a rubrica que vai em todas as páginas.</td>
            <td><span class="opt">se o modelo pedir</span><b>8. Foto</b>A câmera abre; a pessoa toca em <span class="btn">Tirar foto</span> quando estiver pronta, e o tablet conta 3 segundos e fotografa. Ela vê a foto e escolhe <i>Tirar nova foto</i> ou <i>Usar esta foto</i>. Depois: "Assinatura concluída".</td>
        </tr>
    </table>

    <h3>O que vale saber</h3>
    <ul>
        <li><b>As respostas entram no documento antes da leitura.</b> O texto que a pessoa lê já traz o que ela
            respondeu. Se ela notar um erro, o botão <b>Corrigir respostas</b>, na tela do documento, volta às
            perguntas.</li>
        <li><b>O atendente confere as respostas antes da assinatura.</b> Enquanto ele não aprova, o aceite fica
            travado com "Aguardando o atendente conferir as suas respostas". Se ele devolver, o tablet volta às
            perguntas com o recado; se ele corrigir, o documento é refeito e a pessoa lê de novo.</li>
        <li><b>Depois da assinatura, as respostas não mudam mais</b> — nem para o próximo signatário, que já vê o
            documento respondido e não recebe as perguntas.</li>
        <li><b>Recusar</b> está disponível em todas as etapas. Se a pessoa recusa, o documento inteiro é encerrado
            como "Recusado".</li>
        <li><b>Toda tela tem Voltar.</b> Do aceite, da assinatura, do visto e da foto, volta-se um passo. No primeiro
            passo, <i>Voltar</i> sai do documento sem assinar (não é recusa: ele continua pendente) — para recomeçar,
            gere outro QR Code.</li>
        <li><b>O tablet avisa antes de encerrar por inatividade.</b> Basta tocar em <i>Continuar</i>.</li>
        <li><b>Nada fica guardado no tablet.</b> Ao fim de cada atendimento ele volta sozinho à tela de espera.</li>
        <li>A via por e-mail só é oferecida a quem tem e-mail informado no documento.</li>
    </ul>
</div>

<!-- ====================================================== 8 -->
<div class="section" id="depois">
    <h2>8. Depois de assinado: onde está o documento e a revisão</h2>

    <h3>No sistema</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Abra <span class="menu">Assinaturas → Documentos</span>. A busca aceita título, nome do modelo, nome ou
                e-mail do signatário, CPF (inteiro ou um pedaço), código de validação e o nome de quem gerou. Digite
                várias palavras para estreitar: <code>maria piscina</code> acha o termo da piscina da Maria.<br>
                Ao lado da busca há filtros por <b>situação</b>, <b>modelo</b> (inclusive os inativos e os documentos
                enviados prontos em PDF), <b>período</b> de criação, <b>Gerados por mim</b> e <b>Arquivados</b>.<br>
                Para tirar da lista um documento que não precisa mais aparecer, abra-o e clique em
                <span class="btn2">Arquivar</span>. Nada muda no documento: a situação continua a mesma e, se
                ainda falta alguém, a pessoa ainda pode assinar. Ele passa a aparecer só com o filtro
                <b>Arquivados</b>; para trazê-lo de volta, abra-o e clique em <span class="btn2">Desarquivar</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Abra o documento e clique em <span class="btn">PDF assinado</span>, no topo.<br>
                O botão <span class="btn2">PDF original</span> traz o documento como a pessoa leu, sem as assinaturas.
                Enquanto falta alguém, o botão <span class="btn2">PDF atual</span> mostra o documento com quem já assinou.</td>
        </tr>
    </table>

    <h3>O que vem no PDF assinado</h3>
    <ul>
        <li>O documento, com a assinatura de cada pessoa no lugar dela e, se o modelo pedir, o visto em todas as páginas.</li>
        <li>Ao final, o <b>manifesto de assinatura</b>: quem assinou, quando, a foto (se houver), o registro de cada
            etapa e um QR Code de validação. O CPF aparece mascarado.</li>
        <li>Documento assinado <b>pelo gov.br</b> é diferente: o PDF assinado é o próprio arquivo que voltou do gov.br,
            sem página a mais. O que seria o manifesto vem num arquivo separado, o <span class="btn2">Relatório
            gov.br</span>, com o botão ao lado de <span class="btn">PDF assinado</span> (ver a seção 9).</li>
        <li>Os <b>anexos</b> (identidade, comprovante) não entram no PDF: ficam guardados com o documento, e o
            manifesto lista cada um.</li>
        @if(config('signature.pades.enabled'))
            <li><b>Lacre do clube:</b> todo PDF assinado (e o relatório do gov.br) sai lacrado digitalmente com o
                certificado ICP-Brasil do clube{{ config('signature.pades.tsa_url') ? ', com carimbo de tempo' : '' }}.
                O lacre não assina por ninguém: prova que o arquivo não mudou depois de emitido. Qualquer pessoa
                confere em <code>validar.iti.gov.br</code>. O lacre não aparece na página: ele está no painel de
                assinaturas do leitor de PDF.</li>
        @endif
    </ul>

    <div class="keep">
    <h3>Outros caminhos</h3>
    <table class="ref">
        <tr><th style="width:30%">Onde</th><th>O que é</th></tr>
        <tr>
            <td><b>E-mail da pessoa</b></td>
            <td>Quem marcou no tablet que quer a via e tem e-mail informado recebe o PDF assinado alguns instantes depois.
                Quem assinou pelo gov.br recebe sempre, com o relatório junto.</td>
        </tr>
        <tr>
            <td><b>Pasta de rede</b><br><span class="small">(se o arquivamento estiver ligado)</span></td>
            <td>Uma cópia de cada PDF assinado é guardada no servidor de arquivos, em<br>
                <code>Lara/DocumentosAssinados</code> → pasta do <b>modelo</b> → pasta da <b>pessoa</b> (o primeiro
                signatário).<br>
                O arquivo se chama, por exemplo:<br>
                <span class="small">2026-10-03 - Maria de Souza e Joao Pereira - 6W5YTTTJGRCU.pdf</span><br>
                (data da assinatura, quem assinou e código de validação), sem acentos. Com três ou mais pessoas,
                aparecem as duas primeiras e “e mais N”. Documento enviado pronto, em PDF, fica na pasta
                <b>Documentos avulsos</b>, com o título no nome do arquivo. Os do módulo Contratos ficam em
                <code>Lara/Contratos</code>, na pasta com o nome do contratado. A pasta é uma <b>cópia</b>: renomear ou
                apagar um arquivo ali não muda nada no sistema.</td>
        </tr>
        <tr>
            <td><b>Página de validação</b></td>
            <td>Qualquer pessoa pode conferir se um documento é autêntico pelo endereço impresso no rodapé de cada
                página, ou lendo o QR Code do manifesto. A página confirma o documento; ela não entrega o PDF.
                Ela só abre de dentro da rede do clube. Por isso, no PDF assinado com o lacre do clube (e no assinado
                pelo gov.br), o QR Code e o rodapé já levam ao validador oficial: basta ler o QR e enviar o PDF.
                De qualquer lugar, use o validador oficial do governo,
                <code>validar.iti.gov.br</code>: ele confere as assinaturas do gov.br e de certificado ICP-Brasil e,
                quando o lacre do clube está ligado, também o lacre de qualquer PDF finalizado.</td>
        </tr>
    </table>
    </div>

    <div class="keep">
    <h3>A revisão interna</h3>
    <p>Todo documento concluído passa por uma <b>revisão</b>, menos o Termo de Menores e os contratos: outra pessoa
        confere se os processos internos daquele atendimento foram feitos. O que conferir vem do modelo, em <b>Itens
        da revisão</b> (por exemplo "Cadastro atualizado no sistema", "Pagamento lançado").</p>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Abra <span class="menu">Assinaturas → Revisão</span>. A lista traz os documentos concluídos que ainda
                não foram revisados, o mais antigo primeiro.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Clique em <span class="btn2">Revisar</span>. Na aba <b>Revisão</b> do documento, marque cada item que foi
                feito, escolha <b>Tudo em ordem</b> ou <b>Com pendência</b> e clique em
                <span class="btn">Registrar revisão</span>. Com pendência, escreva na observação o que falta.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>Com pendência, o documento continua na lista. Resolvido o que faltava, revise de novo e marque
                <b>Tudo em ordem</b>. É aí que ele sai de <b>Assinado*</b> e passa a <b>Finalizado</b>.</td>
        </tr>
    </table>
    <div class="box tip">
        <b class="h">Regras</b> O documento fica disponível para revisão <b>a partir do dia seguinte</b> à conclusão, e quem
        acompanhou a assinatura (gerou o documento, o QR Code, o convite ou conferiu o arquivo do gov.br)
        <b>não</b> revisa — a lista diz o motivo. A <b>coordenação</b> pode revisar antes do prazo e também os
        próprios documentos; a revisão fica marcada assim.
    </div>
    </div>

</div>

<!-- ====================================================== 9 -->
<div class="section" id="govbr">
    <h2>9. Assinatura pelo gov.br (quem não vem ao balcão)</h2>

    <p>Quem não pode vir ao clube assina o PDF do documento no portal do gov.br, com a própria conta gov.br
        (nível <b>prata ou ouro</b>), e devolve o arquivo. O sistema confere se é este documento, se nada mudou
        depois da assinatura, se o certificado é do gov.br e não foi revogado, e se o CPF é de um dos signatários —
        e, se estiver tudo certo, registra a assinatura, como o tablet. O sistema não é acessível de fora: o arquivo
        sempre volta <b>por você</b>.</p>

    <p>Quem tem <b>certificado digital ICP-Brasil</b> (e-CPF, em cartão, token ou na nuvem) pode assinar o mesmo
        PDF no programa do certificado, em vez do gov.br, e devolvê-lo do mesmo jeito: a aba é a mesma e a
        conferência também. A tela mostra o tipo de cada assinatura: <b>gov.br</b> é assinatura eletrônica
        <b>avançada</b>; <b>certificado ICP-Brasil</b> é <b>qualificada</b>, a de maior valor na lei.</p>

    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Prepare e <b>congele</b> o documento como sempre. Abra a aba <span class="menu">Assinatura gov.br</span>
                e clique em <span class="btn">Preparar para o gov.br</span>.<br>
                <span class="small">A partir daí o documento é assinado só pelo gov.br (o tablet não libera mais), a
                data da assinatura entra no texto, se o modelo tiver esse campo, e o prazo passa a ser de 7 dias. Se o
                modelo pede <b>visto</b>, ele é retirado deste documento: a assinatura do gov.br vale para o arquivo
                inteiro.</span></td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>A aba lista quem falta assinar. Confira o e-mail de quem vai assinar e clique em
                <span class="btn">Enviar por e-mail</span> ao lado do nome — <b>em qualquer ordem</b>. A pessoa
                recebe o PDF para assinar e o passo a passo.<br>
                <span class="small">Prefere enviar por conta própria? Baixe o PDF pelo link da aba (sempre
                <b>depois</b> de preparar) e envie como quiser.</span></td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>A pessoa abre <code>assinador.iti.br</code>, entra com a conta gov.br, envia o PDF, assina e baixa o
                arquivo assinado. Depois, <b>entrega esse arquivo no atendimento do clube</b> — o retorno
                não é por e-mail.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td>Salve o arquivo que chegou, abra a aba <span class="menu">Assinatura gov.br</span>, escolha o arquivo
                e clique em <span class="btn">Conferir assinatura</span>. Se estiver certo, a pessoa passa a
                <b>Assinou</b>. Se não, a aba mostra o que não passou.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">5</span></td>
            <td><span class="t">Tem mais alguém para assinar?</span> Clique em <span class="btn">Enviar por e-mail</span>
                ao lado do nome dela. O e-mail já leva <b>o arquivo com as assinaturas de quem já assinou</b> — as
                assinaturas vão se somando no mesmo arquivo. Repita os passos 3 e 4.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">6</span></td>
            <td>Quando todos assinaram, o documento fica <b>Assinado</b> e, em seguida, <b>Assinado*</b> até a revisão interna: o PDF
                assinado é o arquivo que voltou do gov.br, acompanhado do <b>relatório</b> da conferência. A via (os
                dois arquivos) vai por e-mail a quem tem e-mail cadastrado e a cópia vai para a pasta de rede.</td>
        </tr>
    </table>

    <div class="keep">
    <h3>Um de cada vez, em qualquer ordem</h3>
    <p>Não importa quem assina primeiro. O que importa é que seja <b>um de cada vez</b>: cada pessoa assina o
        arquivo que já traz as assinaturas anteriores. Se você mandar o convite a duas pessoas ao mesmo tempo, as
        duas recebem o mesmo arquivo; a primeira que voltar é registrada, e a segunda é <b>recusada</b>
        ("não traz a assinatura de…"). Nesse caso, clique de novo em <span class="btn">Enviar por e-mail</span>
        para a segunda pessoa — o e-mail novo leva o arquivo certo — e peça que assine de novo.</p>
    </div>

    <div class="keep">
    <h3>Tablet e gov.br no mesmo documento: não dá</h3>
    <p>Cada documento é assinado todo no tablet ou todo pelo gov.br — <b>nos dois sentidos</b>:</p>
    <ul>
        <li><b>gov.br e depois tablet:</b> a assinatura do gov.br fica dentro do arquivo, e qualquer mudança nele a
            desfaz. Para pôr a assinatura do tablet, o sistema precisaria montar o PDF de novo — e isso apagaria a
            do gov.br.</li>
        <li><b>Tablet e depois gov.br:</b> a assinatura do tablet só é desenhada no PDF na hora de finalizar. O
            arquivo que a pessoa assinaria no gov.br não teria a assinatura do tablet, e a finalização, ao desenhá-la,
            apagaria a do gov.br.</li>
    </ul>
    <p>Por isso, quando alguém já assinou no tablet, o botão <span class="btn">Preparar para o gov.br</span> não
        aparece; e depois de preparado, o tablet não libera mais aquele documento. Se precisar mudar de caminho,
        cancele e emita um documento novo.</p>
    </div>

    <div class="keep">
    <h3>O que vale saber</h3>
    <ul>
        <li><b>Não serve para todo documento.</b> Documento com perguntas respondidas no tablet é assinado só no
            balcão — a aba avisa.</li>
        <li><b>Modelo com visto também vai ao gov.br:</b> ao preparar, o visto sai deste documento (o PDF é refeito
            sem as caixas de visto). Por isso, baixe ou envie o PDF <b>depois</b> de preparar — um arquivo baixado
            antes ainda tinha as caixas e é recusado.</li>
        <li><b>O arquivo tem de ser o que saiu do gov.br, sem mexer.</b> Abrir e salvar de novo em outro programa
            (inclusive "imprimir em PDF") desfaz a assinatura, e o arquivo é recusado.</li>
        <li><b>Quem confere é o CPF, não o nome.</b> A assinatura de alguém que não está na lista de signatários é
            recusada, mesmo que o nome pareça certo.</li>
        <li><b>O e-mail não tem link para o sistema</b>, que não é acessível de fora: o arquivo sempre volta por
            você. A aba mostra cada convite enviado, para quem e quando.</li>
        <li><b>Foto e conferência de identidade do tablet não se aplicam:</b> a identidade é a da conta gov.br,
            provada pelo certificado com o CPF.</li>
        <li><b>Anexos</b> (identidade, comprovante) funcionam igual: envie-os no quadro Anexos da página do
            documento. Sem os obrigatórios, o documento assinado não conclui.</li>
        <li>O PDF assinado não ganha página de manifesto (acrescentar uma página desfaria as assinaturas): o registro
            sai no <span class="btn2">Relatório gov.br</span>, que vai junto na via por e-mail e fica para baixar na
            página do documento.</li>
        <li>A hora da assinatura é a informada pelo gov.br (ou, no certificado ICP-Brasil, pelo programa que
            assinou).</li>
        <li><b>Certificado revogado é recusado.</b> O sistema consulta a lista de certificados revogados de cada
            certificado. Se a lista estiver fora do ar, a linha "Certificado não revogado" aparece como <b>não
            conferida</b> e a assinatura não é recusada por isso; o validador oficial, <code>validar.iti.gov.br</code>,
            confere de novo a qualquer momento.</li>
    </ul>
    </div>
</div>

<!-- ====================================================== 10 -->
<div class="section" id="remota">
    <h2>10. Assinatura a distância por link (sem gov.br)</h2>

    <p>Quem não pode vir ao clube também pode assinar por um <b>link enviado por e-mail</b>. O link abre uma tela
        no <b>site do clube</b> (o mesmo das reservas), sem login. A pessoa digita o <b>CPF completo</b>, lê o
        documento, aceita, assina na tela com o dedo ou o mouse e tira uma <b>foto</b>. É o mesmo registro do tablet:
        o PDF assinado sai igual, com o manifesto.</p>

    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Prepare e <b>congele</b> o documento como sempre. Na página dele, abaixo de
                <span class="menu">Assinatura no tablet</span>, fica o quadro <span class="menu">Assinatura remota</span>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Confira o e-mail de quem vai assinar (ele vem preenchido com o do cadastro e pode ser corrigido) e clique
                em <span class="btn">Enviar link</span>. A pessoa recebe o e-mail na hora. Logo depois, o link aparece no quadro:
                clique em <span class="btn2">Copiar link</span> para encaminhar também pelo WhatsApp, por exemplo. Ele
                aparece só nessa hora; ao sair ou recarregar a página, não dá para ver de novo.<br>
                <span class="small">O link vale <b>7 dias</b> a partir do envio, e o prazo do documento é estendido até
                    lá. <b>Enviar novo link</b> dá mais 7 dias a partir do novo envio.</span></td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>A pessoa abre o link num <b>celular ou computador com câmera</b>, digita o CPF e segue as telas. Se o
                documento pede <b>anexos</b> (identidade, comprovante), ela mesma envia por lá. O quadro mostra quantas
                vezes o link foi aberto e se o CPF errou. Enquanto ela assina, o cartão dela mostra
                <b>Assinando a distância, pelo link</b>.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td>Assinou: a pessoa passa a <b>Assinou</b>. Com todos assinados, o documento fica <b>Assinado</b> e depois
                <b>Assinado*</b>, como no tablet.</td>
        </tr>
    </table>

    <div class="keep">
    <h3>O que vale saber</h3>
    <ul>
        <li><b>Serve para qualquer documento</b>, inclusive com perguntas a quem assina e com visto.</li>
        <li><b>Tablet e link no mesmo documento: pode.</b> Uma pessoa assina no balcão e outra pelo link. Se a mesma
            pessoa tiver o QR na tela e o link no e-mail, vale o que ela usar primeiro.</li>
        <li><b>A conferência é sempre pelo CPF completo</b>, mesmo que o modelo peça só os quatro primeiros dígitos.
            São <b>5 tentativas por link</b>, somadas mesmo que a pessoa feche e abra de novo. Na quinta errada o link
            é <b>bloqueado</b>: envie um novo.</li>
        <li><b>A foto é sempre obrigatória</b> no link, mesmo que o modelo não peça foto no balcão: ninguém do clube
            está vendo quem assina. Sem câmera, a pessoa não consegue concluir.</li>
        <li><b>Anexos:</b> a pessoa envia pela tela do link os anexos que o documento pede (foto ou PDF). <b>Anexo
            obrigatório faltando impede a assinatura pelo link</b> — diferente do balcão, onde ele só segura a
            conclusão. Se você já tiver o arquivo, envie pela página do documento: ele conta para ela também. Ela pode
            trocar ou apagar o que ela mesma enviou, até assinar; o que você enviou ela vê, mas não apaga. Na página do
            documento, o anexo aparece como enviado por "nome (signatário, pelo link)".</li>
        <li>A pessoa pode abrir o link mais de uma vez dentro dos 7 dias. Abrir num segundo aparelho fecha a tela do
            primeiro.</li>
        <li><span class="btn">Enviar novo link</span> faz o anterior <b>parar de valer</b>. Use quando a pessoa perdeu o
            e-mail, o link venceu ou foi bloqueado.</li>
        <li><span class="btn2">Revogar link</span> faz o link parar de abrir na hora, e quem estiver com a tela aberta
            é desconectado.</li>
        <li>Se você <b>preparar o documento para o gov.br</b>, os links enviados param de valer: aquele documento passa
            a ser assinado só pelo gov.br.</li>
        <li>O <b>diretor</b> também pode receber o link (desde 09/11/2026), com CPF completo e foto. Num documento com
            outros signatários, o link dele só sai depois que eles assinarem (nos contratos, a qualquer hora). O
            <b>Termo de Menores</b> não sai por link pelo painel: quem preenche pelo site do evento recebe o link
            sozinho, e o acompanhante assina na entrada.</li>
        <li>Quem assina pelo link vê quem já assinou, e no documento que lê já aparece a assinatura dessas pessoas.</li>
        <li>O manifesto do PDF assinado diz que foi <b>assinatura remota</b>, para qual e-mail o link foi, quem enviou e
            de qual endereço de internet a pessoa assinou.</li>
        <li>O quadro só aparece quando o site está configurado no servidor. Não apareceu? Fale com a TI.</li>
    </ul>
    </div>
</div>

<!-- ====================================================== 11 -->
<div class="section" id="menores">
    <h2>11. Termo de Menores (tablet, balcão, site e entrada dos eventos)</h2>

    <p>Nos eventos, o <b>pai ou a mãe</b> autoriza a entrada de um <b>menor de idade</b>. O termo sai de quatro
        jeitos: no <b>tablet de autoatendimento</b> (sócio, sem atendente), <b>de casa pelo site</b> (o sócio com o
        login do site; quem não é sócio pelo formulário, anexando o documento dele e o do menor), ou no
        <b>balcão</b>, com os documentos originais. O pai ou a mãe também pode autorizar o menor a vir com
        <b>outro adulto</b> (o <b>acompanhante</b>), que assina na entrada do evento. Cada termo assinado é um
        documento como os outros: PDF com comprovante, via por e-mail e cópia na pasta de rede.</p>

    <h3>Antes do evento: cadastrar o termo</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>O texto do evento (nome, local, datas) fica num <b>modelo</b>, em <span class="menu">Assinaturas →
                Modelos</span>. Os dados da pessoa entram sozinhos, pelos campos <code>[[nome_responsavel]]</code>,
                <code>[[parentesco_responsavel]]</code>, <code>[[e_mail_responsavel]]</code>, <code>[[cpf_responsavel]]</code>, <code>[[rg_responsavel]]</code>,
                <code>[[endereco_responsavel]]</code>, <code>[[nome_menor]]</code>, <code>[[idade_menor]]</code>,
                <code>[[cpf_menor]]</code> e <code>[[rg_menor]]</code> — todos do tipo <b>Texto</b>. A data vai num
                campo do tipo <b>Data da assinatura</b>. Exija a foto e use a conferência "CPF completo".</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Em <span class="menu">Assinaturas → Termo de Menores → Termos dos eventos</span>, informe o nome do
                evento, o modelo e o período em que o tablet aceita termos novos. Só um termo fica disponível por
                vez: o sistema recusa período que cruza o de outro. Se o modelo não servir, a tela diz por quê.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>Para oferecer <b>acompanhante</b>, escolha também o <b>Modelo com acompanhante</b>: o mesmo texto com
                o campo <code>[[nome_acompanhante]]</code> (e, se quiser, <code>[[cpf_acompanhante]]</code>).</td>
        </tr>
        <tr>
            <td class="n"><span class="num">4</span></td>
            <td>Para aceitar pelo site, marque <b>Aceitar pelo site</b> e, se quiser, a data em que o link abre. Em
                <span class="btn2">Editar</span> aparece o <b>link fixo do evento</b>: ele não muda e pode ir para
                cartaz e redes sociais.</td>
        </tr>
    </table>

    <h3>No balcão</h3>
    <p>Para quem não é sócio, para o caso que o tablet não atende (neto, enteado, filho sem cadastro) e para o termo
        com acompanhante. Peça os <b>documentos originais</b> do pai ou da mãe e do menor (que mostra a filiação).
        Em <span class="menu">Assinaturas → Termo de Menores → Balcão</span>, escolha o evento, se o menor vem com o
        pai ou a mãe ou com acompanhante, preencha os dados, marque <b>Conferi os documentos originais</b> e clique
        em <span class="btn">Gerar termo</span>. Libere a assinatura no tablet do balcão como qualquer documento. O
        comprovante com o QR Code vai para o e-mail informado.</p>

    <h3>De casa, pelo site</h3>
    <p>O pai ou a mãe abre o link do evento. O <b>sócio</b> entra com o login do site (só titular ou cônjuge, para
        o filho ou a filha). <b>Sem login ou não sócio</b>: confirma o e-mail com um código de 6 números, preenche os
        dados, anexa o documento dele e o do menor (pode ser foto do celular), confirma o CPF, tira a foto e assina.
        Depois de assinar, recebe o <b>comprovante</b> por e-mail, com QR Code e um código de 8 letras e números.</p>

    <h3>Na entrada do evento: o celular da equipe</h3>
    <p>A conferência é feita <b>pelo site do clube</b>, num celular pareado em
        <span class="menu">Assinaturas → Termo de Menores → Entrada</span> (<span class="btn">Gerar QR de
        pareamento</span>; vale 5 minutos, o aparelho fica pareado por 12 horas). Quem confere digita o <b>próprio
        nome e CPF</b>. Leia o QR do comprovante (ou digite o código, o nome ou o CPF): o cartão mostra o menor, o pai
        ou a mãe, a foto de quem assinou e <b>cada documento anexado, uma página por vez</b>. Confira e toque em
        <span class="btn">Conferido</span>. No termo com acompanhante, toque em <span class="btn2">Colher assinatura
        do acompanhante</span>: ele fotografa o documento dele, assina e tira a foto no próprio celular.</p>

    <h3>No dia: parear o tablet</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>No tablet, abra o endereço do sistema terminado em <code>%%ENDERECO_DO_TABLET_MENORES%%</code>. Ele
                mostra o leitor de QR.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>No computador, em <span class="menu">Assinaturas → Termo de Menores → Tablet</span>, clique em
                <span class="btn">Gerar QR de pareamento</span> e aponte a câmera do tablet para o código. O QR vale
                5 minutos.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>O tablet fica pareado por <b>12 horas</b>. Depois disso, ele pede o pareamento de novo. Para tirar
                um tablet de uso antes, clique em <span class="btn2">Desparear</span> na lista da mesma tela.</td>
        </tr>
    </table>

    <h3>O que o sócio faz no tablet</h3>
    <ol>
        <li>Digita o <b>número do título</b> e toca no seu nome. Só o <b>pai ou a mãe</b> assina: aparecem o
            titular e o cônjuge do título, maiores de 18 anos.</li>
        <li>Confirma com o <b>CPF completo</b>. São 5 tentativas.</li>
        <li>Se faltar e-mail ou RG no cadastro do clube, o tablet pede — dá para <b>pular</b>, e o termo sai com
            "não informado". Sem e-mail, não há via.</li>
        <li>Confirma <span class="btn2">Sou o pai</span> ou <span class="btn2">Sou a mãe</span> e escolhe o
            <b>filho ou a filha</b>. Aparecem os filhos e filhas menores de idade do título. Quem já tem termo no
            evento aparece como <b>Já autorizado ✓</b>. Neto, sobrinho e outros casos não passam pelo tablet:
            a pessoa procura a organização do evento.</li>
        <li>Lê o termo, aceita, assina na tela e tira a foto.</li>
        <li>Aparece a <b>tela verde</b>: "Apresente ao Representante do Clube", com o nome e a idade do menor e o
            nome e a foto do responsável. Ela só sai quando alguém toca em <span class="btn2">Concluir</span> ou em
            <span class="btn2">Autorizar outro menor</span> (mesmo responsável, sem CPF de novo).</li>
    </ol>

    <div class="keep">
    <h3>Na entrada: a pulseira</h3>
    <p>Confira na tela verde o nome do menor e a foto de quem assinou, e coloque a pulseira. Se a tela verde já
        saiu, abra <span class="menu">Assinaturas → Termo de Menores → Histórico</span>: cada cartão repete a tela
        verde. Busque pelo nome do menor, do responsável ou pelo número do título.</p>
    </div>

    <div class="keep">
    <h3>O que vale saber</h3>
    <ul>
        <li><b>Um termo por menor.</b> Dois filhos, dois termos — o segundo sai pelo
            <span class="btn2">Autorizar outro menor</span>.</li>
        <li>Termo novo para um menor cujo termo ainda não foi assinado cancela o anterior (é assim que se troca o
            acompanhante).</li>
        <li>O termo de menores <b>não passa pela revisão interna</b>.</li>
        <li>Nada do que o sócio digita no tablet muda o cadastro do clube.</li>
        <li>O tablet volta sozinho ao início depois de 2 minutos parado (menos na tela verde).</li>
        <li>"Não há termo disponível hoje": não há termo cadastrado para a data, ou ele foi desativado.</li>
    </ul>
    </div>
</div>

<!-- ====================================================== 11 -->
<div class="section" id="diretoria">
    <h2>12. Assinatura da Diretoria (diretores no tablet)</h2>

    <p>Diretores do clube assinam documentos <b>sem passar pelo atendente</b>: no tablet do balcão, tocam em
        <span class="btn">Assinatura da Diretoria</span>, entram com a <b>matrícula e o PIN do Lara</b> e veem todos
        os documentos que esperam a assinatura deles.</p>

    <h3>Antes: cadastrar as áreas</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Em <span class="menu">Assinaturas → Diretoria</span>, crie cada área ("Diretoria Financeira",
                "Diretoria Social"). O nome sai impresso sob o nome de quem assina.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>Em cada área, inclua o <b>titular</b> e, se houver, os <b>substitutos</b>. Só aparecem diretores do
                setor <b>Diretoria</b>, ativos e com matrícula. Um titular novo encerra o anterior; o histórico fica na
                tela.<br>
                <span class="small">O diretor precisa de <b>CPF</b> no cadastro: em <span class="menu">Usuários</span>,
                abra o usuário e preencha o campo <b>CPF</b> (ou cadastre-o em <span class="menu">Funcionários</span>,
                com a mesma matrícula). Sem CPF, ele aparece na lista do documento como "sem CPF no cadastro" e não
                pode ser escolhido.</span></td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td><span class="t">Opcional, no modelo:</span> numa parte de assinatura (por exemplo "Clube"), escolha
                <b>Assinada pela diretoria</b> e a área. Todo documento desse modelo já nasce com o titular dela.</td>
        </tr>
    </table>

    <h3>No balcão: emitir o documento</h3>
    <ul>
        <li>No signatário, use <b>Diretor do clube</b> e escolha o <b>titular ou um substituto</b>. Nome, CPF e e-mail
            vêm do cadastro do Lara — não é preciso digitar.</li>
        <li>A pessoa escolhida é a que assina: o nome e o CPF dela vão impressos no documento. Se ela não puder
            assinar, <b>cancele e emita de novo</b> com quem a substitui.</li>
        <li>O documento ganha <b>7 dias</b> de prazo ao congelar e fica <b>sem prazo</b> quando só falta a
            diretoria assinar. Se ele tem outros signatários (o sócio, por exemplo),
            <b>só vai para a diretoria depois que eles assinarem</b> (nos contratos não há essa ordem): até lá não aparece no tablet do diretor, e o
            <b>e-mail de aviso</b> (sem link) sai quando o último deles assina. Sem outros signatários, o aviso sai
            no congelamento. A lista <span class="menu">Documentos</span> tem o filtro <b>Aguardando diretoria</b> (só
            os que já chegaram à diretoria).</li>
    </ul>

    <h3>No tablet: o diretor assina</h3>
    <table class="steps">
        <tr>
            <td class="n"><span class="num">1</span></td>
            <td>Na tela de espera, toque em <span class="btn">Assinatura da Diretoria</span> e entre com a matrícula
                e o <b>PIN</b>. Sem PIN? Cadastre no seu <b>Perfil</b>, no Lara.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">2</span></td>
            <td>No alto, escolha a aba <b>Documentos</b> (os do módulo Assinaturas) ou <b>Contratos</b> (os do módulo
                Contratos) — cada uma mostra quantos esperam por você. Toque no documento da lista. Leia até o fim, aceite, assine, faça o visto (se o documento pedir) e
                tire a <b>foto</b> — para o diretor ela é sempre obrigatória. Não há conferência de CPF: o PIN já
                identificou você.<br>
                <span class="small"><b>Vários de uma vez:</b> marque a caixa ao lado de cada documento (ou
                <i>Marcar todos</i>) e toque em <span class="btn">Assinar selecionados</span>. O tablet mostra um
                documento de cada vez para você ler; depois, um aceite, uma assinatura e uma foto valem para todos.
                Documento com perguntas a responder não entra no lote — assine esse sozinho. O lote é de uma aba só:
                contratos e documentos vão em lotes separados.</span></td>
        </tr>
        <tr>
            <td class="n"><span class="num">+</span></td>
            <td><span class="t">Acompanhar:</span> a aba <b>Já assinados</b> mostra o que você assinou nos últimos 90
                dias e em que pé está — quem ainda falta, ou "Concluído" quando a via final saiu.</td>
        </tr>
        <tr>
            <td class="n"><span class="num">3</span></td>
            <td>Assinado, o tablet volta à sua lista. Toque em <span class="btn">Sair</span> ao terminar — e, se
                esquecer, ele sai sozinho depois de {{ app(\App\Services\Signature\Directors\DirectorKioskService::class)->idleSeconds() }}
                segundos parado.</td>
        </tr>
    </table>

    <div class="keep">
    <h3>O que vale saber</h3>
    <ul>
        <li>Errar o PIN cinco vezes trava a matrícula por 15 minutos.</li>
        <li>O diretor <b>não</b> assina pelo QR Code do atendente: no tablet, só pela entrada com matrícula e PIN — o painel
            nem oferece o QR para ele. A distância, ele assina pelo <b>link por e-mail</b> (seção 10) ou pelo <b>gov.br</b>:
            documento preparado para o gov.br sai da lista do tablet e segue a seção 9.</li>
        <li>Na lista, cada documento diz quem já assinou e quem falta; aberto, o documento já mostra a assinatura de
            quem assinou antes.</li>
        <li>O comprovante do PDF assinado registra que o próprio diretor abriu o documento no tablet, com a
            matrícula e o PIN.</li>
    </ul>
    </div>
</div>

<!-- ====================================================== 13 -->
<div class="section" id="contratos">
    <h2>13. Contratos: redigir, validar na Gerência e mandar assinar</h2>
    <p>Em vez de imprimir o contrato, levar ao gerente e redigitar a cada observação, o contrato é escrito no
        Lara, a Gerência valida no próprio Lara e, aprovado, o documento de assinatura sai pronto.</p>

    <h3>O caminho</h3>
    <ol>
        <li><span class="menu">Contratos → Contratos → Novo contrato</span>: escolha o setor (só o seu setor e a
            Gerência veem o contrato) e, se quiser, um modelo do setor. Já tem o contrato num Word? Escolha
            <b>A partir de um Word</b>: o Lara separa as cláusulas e os itens sozinho, ou você mesmo aponta onde começa e
            termina cada parte. O contrato leva o nome do arquivo.</li>
        <li>O contrato abre no <b>editor em tela cheia</b>, que funciona como um Word: a faixa de botões no alto, a
            navegação pelas cláusulas à esquerda, a página no meio (escreva direto nela) e, à direita, as ferramentas do
            Lara — <b>Variáveis</b>, <b>Biblioteca</b>, <b>Partes</b> (CNPJ do clube, contratada, fiadores, vigência, quem
            assina e o texto da qualificação, com campos como <code>{nome}</code>), <b>Considerandos</b>,
            <b>Conferência</b> e <b>Claude</b>. Ele se salva sozinho.</li>
        <li>Para <b>juntar itens</b>, clique no número de um (1.2) e, com Shift, no de outro (1.4): a barra embaixo oferece
            <b>Juntar em 1.2</b>, e cada item vira um parágrafo do 1.2.</li>
        <li><b>Enviar à Gerência</b> (no alto, à direita). O coordenador da Gerência recebe um e-mail.</li>
        <li>A Gerência lê e <b>aprova</b>, ou <b>devolve</b> com observações (gerais ou em cada cláusula). Ela também
            pode ajustar o texto direto e aprovar. O <b>visto</b> do gerente é uma imagem PNG enviada uma vez em
            <span class="menu">Contratos → Meu visto</span>: na aprovação ele vai para o pé de todas as páginas do
            documento de assinatura. Sem o visto enviado, o botão Aprovar não funciona.</li>
        <li>Devolvido: as observações aparecem em cada cláusula do editor. Ajuste, marque como "Resolvida" e envie de
            novo. A Gerência vê o que mudou desde a última devolução, sem reler tudo.</li>
        <li>Aprovado: o contrato ganha o número (<code>CT-e - 12/26</code>, uma sequência só para todos os setores) e o
            <b>documento de assinatura é gerado e congelado na hora</b>, em <span class="menu">Contratos → Assinaturas</span>
            (só lá: desde 14/12/2026 o documento de contrato não aparece em <span class="menu">Assinaturas → Documentos</span>,
            e um link antigo para Assinaturas abre a aba de Contratos). O Lara já manda o link
            de assinatura a todos os do Clube (presidente, diretores, testemunhas); a <b>contratada e o fiador</b>
            recebem o link só depois que o presidente assina. Uma cópia do documento vai para o servidor de arquivos
            (NAS) na aprovação e é trocada a cada assinatura, até a via final. Para ver pela tela em qualquer etapa,
            abra o <b>PDF atual</b> (na tela do contrato, na lista ou no documento): ele traz o visto da Gerência e as
            assinaturas feitas até ali.</li>
    </ol>

    <h3>Validar pelo tablet do balcão (Gerência)</h3>
    <ol>
        <li>Na tela de espera do tablet de assinatura, toque em <span class="menu">Validação de contratos (Gerência)</span>.</li>
        <li>Entre com a sua <b>matrícula</b> (desde 11/12/2026 sem PIN; só entra quem é ativo no setor Gerência).</li>
        <li>Toque num contrato da lista. Aparecem o recado de quem enviou, o que mudou desde a última devolução,
            os anexos e o contrato inteiro.</li>
        <li>Para pedir mudança numa cláusula, <b>toque nela</b> e escreva a observação. A cláusula fica marcada.</li>
        <li><b>Revisão do Claude</b> mostra e pede a análise automática; <b>Editar texto</b> ajusta o título e o texto
            das cláusulas (partes, variáveis e signatários, só no computador).</li>
        <li>Toque em <b>Devolver</b> (as observações vão juntas) ou <b>Aprovar</b>. Ao aprovar, o tablet
            mostra o seu <b>visto</b> (o PNG enviado no computador): ele vai em todas as páginas do documento.</li>
        <li>Toque em <b>Sair</b> ao terminar. Parado por alguns minutos, o tablet sai sozinho.</li>
    </ol>

    <h3>Revisão automática pelo Claude</h3>
    <p>Quem redige pode pedir enquanto escreve: no editor, na aba <b>Claude</b>, <b>Salvar e analisar</b> salva o contrato
        e pede a análise. A Gerência pede também durante a validação, na tela do contrato:</p>
    <ol>
        <li>Na tela do contrato (no computador), no cartão <span class="menu">Revisão automática (Claude)</span>,
            confira a lista <b>Trechos com dados sensíveis</b>: as partes do contrato com valores, CPF, documentos ou
            endereço (a qualificação das partes, a cláusula do valor…) <b>não são enviadas</b>, a menos que você marque.
            Marque só as que quiser que o Claude também confira.</li>
        <li>Clique em <b>Analisar com o Claude</b>. Leva de alguns segundos a um minuto.</li>
        <li>Volta um resumo das inconsistências e uma lista de apontamentos (grave, atenção, detalhe), cada um com a
            cláusula, o problema e uma sugestão de alteração.</li>
        <li>Concordou com um apontamento? <b>Levar para a observação da cláusula</b> copia o texto para a observação
            daquela cláusula. Depois é só devolver como de costume.</li>
        <li>Mudou o texto? O cartão avisa, e <b>Analisar o texto atual</b> pede uma revisão nova. Sem mudança, a
            revisão anterior continua valendo. Para incluir outros trechos, use <b>Analisar de novo escolhendo outros
            trechos</b>.</li>
    </ol>
    <p>São sugestões de uma IA: confira antes de usar. Ela não aprova, não devolve nem altera nada, e não substitui a
        leitura. O texto do contrato é enviado à Anthropic (a empresa do Claude) para a análise, menos os trechos
        sensíveis que você não marcou; o cartão mostra em <b>Não enviados ao Claude</b> o que ficou de fora (e,
        por isso, não foi analisado).</p>

    <h3>O que o Lara faz por você</h3>
    <ul>
        <li><b>Numeração automática.</b> CLÁUSULA PRIMEIRA, 1.1, 1.1.1: não se digita. Inserir, apagar ou mover uma
            cláusula renumera tudo. <b>Enter</b> divide o item, <b>Tab</b> faz o subitem 1.1.1 e <b>Backspace</b> no começo
            junta com o de cima.</li>
        <li><b>Remissão que acompanha.</b> Para citar outra cláusula, use <span class="menu">Inserir → Remissão</span>
            no texto: se a ordem mudar, o número citado muda junto. Uma remissão digitada à mão ("conforme o item 7.1")
            vira aviso na conferência.</li>
        <li><b>Variáveis.</b> Valor, prazo, percentual e datas são preenchidos uma vez e usados com
            <span class="menu">Inserir → Variável</span> ou digitando 5 letras do nome (o Lara sugere; Enter insere). No
            texto, a variável aparece como uma ficha com o valor real ao lado. Valor sai com o extenso: R$ 8.900,00 (oito mil e novecentos
            reais). Os termos das partes (<code>[[contratante]]</code>, <code>[[contratada]]</code>) saem em negrito e
            sempre escritos igual.</li>
        <li><b>Conferência.</b> A aba <b>Conferência</b> diz o que falta (trava o envio): variável sem valor, CNPJ ou
            CPF inválido, remissão quebrada, cláusula vazia, falta de quem assina pela contratada. E o que vale
            conferir: palavra parecida com o termo de uma parte ("CONTRADATA", "CONTRATADO"), contrato sem
            testemunhas.</li>
        <li><b>O clube</b> é qualificado pelo CNPJ escolhido e representado pelo presidente (o titular da
            Presidência em <span class="menu">Assinaturas → Diretoria</span>), que assina sem precisar ser incluído.</li>
        <li><b>A data</b> do fecho ("Volta Redonda, 3 de novembro de 2026") é a da assinatura, preenchida sozinha.
            O documento sai com visto (rubrica) em todas as páginas.</li>
        <li><b>Escrever com conforto.</b> Ctrl+Z e Ctrl+Y desfazem e refazem, Ctrl+S salva na hora e Ctrl+Enter cria uma
            cláusula. Arraste as cláusulas na navegação para mudar a ordem. Ao colar do Word ou de um PDF, entra só o
            texto; várias linhas viram itens. Em <span class="menu">Exibir</span>: foco na cláusula, zoom e o editor
            anterior, em passos.</li>
    </ul>

    <h3>Reaproveitar</h3>
    <ul>
        <li><b>Contratada:</b> ao salvar, os dados dela ficam guardados. No próximo contrato, use "Buscar no cadastro".</li>
        <li><b>Biblioteca de cláusulas:</b> o botão "Salvar na biblioteca" de cada cláusula abre uma janela com o título,
            a categoria e o setor; se o setor já tem uma cláusula com o mesmo título, ela pergunta se substitui ou salva
            como outra. "Da biblioteca…" insere uma cópia. Mudar a biblioteca não mexe em contrato já feito.</li>
        <li><b>Onde a cláusula entra:</b> "+ Cláusula" e "Da biblioteca…" aparecem no alto da lista e no fim dela
            (a cláusula entra por último). No pé de cada cláusula, "+ Cláusula abaixo" e "Da biblioteca abaixo…" põem a
            nova logo depois daquela. A numeração se ajusta sozinha.</li>
        <li><b>Modelos:</b> na tela do contrato, "Salvar como modelo do setor" leva título, termos, partes,
            variáveis (sem valor), considerandos e cláusulas — como modelo novo ou substituindo um do setor. O modelo
            se edita no mesmo editor em tela cheia, e só grava no botão "Salvar modelo".</li>
        <li><b>Variáveis:</b> "Remover" no cartão tira a variável (se ela está no texto, você escolhe se fica o valor
            como texto fixo ou nada). Variável que não aparece no texto não trava o envio.</li>
        <li><b>Aditivo:</b> de um contrato aprovado, "Criar aditivo" já vem com as partes, as variáveis e os
            signatários; o número é o do contrato com A1, A2…</li>
    </ul>

    <h3>O que vale saber</h3>
    <ul>
        <li><b>Ler na tela do contrato:</b> o texto aparece numa folha como a do editor, com <span class="btn2">Sumário</span>,
            zoom e <span class="btn2">Tela cheia</span>. Na folha ficam as observações da Gerência (dentro da cláusula), a
            marca "nova" ou "mudou" desde a versão devolvida e o que a Conferência acusa. A Gerência escreve a observação
            de cada cláusula em <b>+ Observação nesta cláusula</b> e devolve ou aprova no cartão da direita.</li>
        <li><b>Anexos</b> (a proposta, um projeto) são incluídos na tela do contrato e seguem junto para a assinatura.</li>
        <li><b>Word:</b> o botão <span class="menu">Word</span> baixa o contrato em .docx para o fornecedor revisar. O
            que vale é o assinado no Lara: alterações pedidas pelo fornecedor são feitas no editor.</li>
        <li><b>Mudar depois de aprovado:</b> "Reabrir para alteração" volta o contrato a rascunho. Como a aprovação
            já congela o documento, primeiro cancele o documento de assinatura (ou faça um aditivo).</li>
    </ul>
</div>

<!-- ====================================================== 14 -->
<div class="section" id="problemas">
    <h2>14. Problemas comuns</h2>

    <table class="ref">
        <tr><th style="width:38%">O que aconteceu</th><th>Causa provável e o que fazer</th></tr>
        <tr>
            <td>O sistema recusou o meu arquivo do Word</td>
            <td>Ele não está em <code>.docx</code>. Abra no Word e use <b>Salvar como → Documento do Word (.docx)</b>.
                PDF e <code>.doc</code> não são aceitos.</td>
        </tr>
        <tr>
            <td>O tablet disse "Falha na comunicação com o servidor (código …)" ao salvar</td>
            <td>A assinatura <b>não</b> foi gravada: o tablet volta ao traço e a pessoa pode tentar de novo. Se repetir,
                anote o <b>código</b> e o horário e passe à TI — é um erro do servidor, não da conexão. "Sem resposta
                do servidor" é que é problema de rede (Wi-Fi do tablet).</td>
        </tr>
        <tr>
            <td>O arquivo do gov.br foi recusado</td>
            <td>Abra o envio na aba <b>Assinatura gov.br</b> e veja o item marcado com X. Os mais comuns: a pessoa
                devolveu o PDF <b>sem assinar</b>; assinou <b>outro documento</b> (de outro atendimento, um PDF
                baixado antes de "Preparar para o gov.br", ou um arquivo salvo de novo); ou quem assinou <b>não está na
                lista de signatários</b>; ou o certificado foi <b>revogado</b>. Peça que assine de novo o PDF certo, em
                <code>assinador.iti.br</code>, e envie o arquivo baixado de lá.</td>
        </tr>
        <tr>
            <td>O arquivo do gov.br é "válido", mas não registrou a assinatura</td>
            <td>A aba diz o motivo em amarelo. Os mais comuns: o documento não foi <b>preparado para o gov.br</b>; ou
                a pessoa assinou o <b>original</b> (ou o mesmo arquivo que outra pessoa assinou ao mesmo tempo) em vez
                do arquivo com as assinaturas anteriores. Reenvie o convite a ela — o e-mail novo leva o arquivo
                certo — e peça que assine de novo.</td>
        </tr>
        <tr>
            <td>Um campo não apareceu na lista</td>
            <td>Confira no Word se ele está com <b>dois</b> colchetes de cada lado, sem quebra de linha no meio do
                nome. Corrija e envie de novo.</td>
        </tr>
        <tr>
            <td>O documento saiu com <code>[[alguma coisa]]</code> impresso</td>
            <td>O marcador foi digitado errado no Word (por exemplo, com um colchete só de um lado). Corrija o Word e
                revise o modelo.</td>
        </tr>
        <tr>
            <td>Saiu "R$ R$ 1.500,00"</td>
            <td>O texto tem <code>R$</code> antes de um campo do tipo "Valor em reais". Tire o <code>R$</code> do Word
                e revise o modelo.</td>
        </tr>
        <tr>
            <td>A numeração das cláusulas saiu diferente</td>
            <td>A numeração automática do Word é copiada como texto. Se alguma saiu errada, digite os números à mão
                no Word e revise o modelo.</td>
        </tr>
        <tr>
            <td>Saiu uma lacuna <code>________</code> no texto</td>
            <td>É um campo que a pessoa responde no tablet, ou a data automática, e ainda não tem valor. Some quando
                o documento é aberto no tablet e as perguntas são respondidas.</td>
        </tr>
        <tr>
            <td>O tablet diz "QR Code expirado" ou "já foi usado"</td>
            <td>Cada código serve uma vez e por poucos minutos. Clique em <b>Gerar outro código</b>.</td>
        </tr>
        <tr>
            <td>O tablet diz que "os dados não conferem"</td>
            <td>Os dígitos do CPF digitados não batem com o CPF informado no documento. São cinco tentativas. Se o
                CPF do documento estiver errado, cancele e emita outro.</td>
        </tr>
        <tr>
            <td>O documento ficou em "Assinado" (sem asterisco) e não passa a "Assinado*"</td>
            <td>O PDF final é montado em segundo plano. Se passar de alguns minutos, avise a TI: o serviço que monta
                o arquivo está parado. Nada se perde — a assinatura está registrada.</td>
        </tr>
        <tr>
            <td>O botão "Preparar para o gov.br" não aparece</td>
            <td>A aba diz o motivo: alguém já assinou no tablet, há campo marcado em <b>Perguntar ao
                signatário</b>, o modelo tem visto em todas as páginas, ou o documento ainda não foi congelado.
                Campo marcado: cancele e refaça o documento preenchendo esse campo você mesmo.</td>
        </tr>
        <tr>
            <td>A pessoa não recebeu a via por e-mail</td>
            <td>Ela precisa ter marcado a opção no tablet e ter e-mail informado no documento. Você pode baixar o
                <b>PDF assinado</b> e enviar.</td>
        </tr>
    </table>
</div>

<!-- ====================================================== 10 -->
<div id="cola" style="padding-top: 22px;">
    <h2>15. Cola rápida dos marcadores</h2>
    <p>Para deixar ao lado do computador de quem escreve os modelos.</p>

    <table class="ref">
        <tr><th style="width:42%">Escreva no Word</th><th style="width:58%">O que acontece</th></tr>
        <tr><td><span class="mk">[[Nome do campo]]</span></td><td>Vira um campo. O nome é o que o atendente vê.</td></tr>
        <tr><td><span class="mk">[[assinatura]]</span></td><td>Lugar onde todos os signatários assinam.</td></tr>
        <tr><td><span class="mk">[[assinatura: Contratante]]</span></td><td>Lugar onde assina a parte "Contratante".</td></tr>
        <tr><td>Dois marcadores de assinatura em linhas seguidas ou numa tabela</td><td>As assinaturas saem lado a lado.</td></tr>
        <tr><td><span class="mk">[[Data da assinatura]]</span></td><td>O sistema sugere o tipo "Data da assinatura — automática".</td></tr>
        <tr><td><span class="mk">[[CPF ...]]</span> <span class="mk">[[E-mail]]</span><br>
                <span class="mk">[[Telefone]]</span> <span class="mk">[[CEP]]</span><br>
                <span class="mk">[[Valor ...]]</span> <span class="mk">[[Data ...]]</span></td>
            <td>O sistema sugere o tipo certo pelo nome. Confira sempre na tela do modelo.</td></tr>
    </table>

    <h3>Antes de enviar o Word, confira</h3>
    <ul>
        <li>O arquivo está em <code>.docx</code>, e todo campo tem dois colchetes de cada lado.</li>
        <li>Há um marcador de assinatura — ou um por parte.</li>
        <li>Não há <code>R$</code> antes de um campo de valor, nem o título repetido no topo do texto.</li>
        <li>As alterações de revisão foram aceitas.</li>
    </ul>

    <h3>Antes de congelar um documento, confira</h3>
    <ul>
        <li>O nome e o CPF de quem assina — e, em contrato, quem assina por cada parte.</li>
        <li>Os dados preenchidos, lendo o texto na tela com a pessoa.</li>
        <li>O e-mail, se a pessoa quiser receber a via.</li>
    </ul>

    <p class="small foot">Assinatura de documentos no Lara — guia do usuário. Os prazos citados (5 minutos do QR Code,
        15 minutos de sessão do tablet, 7 dias do documento e do link remoto) são os padrões do sistema e podem ter sido ajustados
        pela TI.</p>
</div>

</div>
</body>
</html>
@endverbatim
