# Prompt para o agent do Lara Externos: código novo do ingresso na portaria

**Sistema externo:** Lara Externos (app da guarita / Monitor de Acesso da portaria)

## O que aconteceu

No primeiro evento com ingressos (Clínica de Tênis, 20 e 21/11/2026), só 1 dos 17 ingressos
pagos teve a entrada registrada. Os porteiros não conseguiam digitar o código `ING-XXXXXXXX`,
que mistura letras e números, e as pessoas entravam sem registro. As buscas que falhavam também
não ficavam no histórico.

## O que mudou no Lara (23/11/2026)

1. **Código novo.** Os ingressos novos têm **as iniciais do evento + 5 números**: `CT-48291`
   ("Clínica de Tênis"). Os antigos (`ING-XXXXXXXX`) continuam valendo.
2. **A portaria pode digitar de vários jeitos.** O `target` de `POST /api/company-access/validate-access`
   e de `register-access` reconhece como código de ingresso:
   - `CT-48291` (o QR, ou digitado);
   - `ct48291`, `CT 48291` (sem hífen, minúsculas, com espaço);
   - **só os 5 números**: `48291` (procura nos eventos com a entrada aberta);
   - o antigo `ING-XXXXXXXX` (com ou sem hífen, minúsculas).
3. **Código sem ingresso fica no histórico.** Quando o `target` tem cara de código e não acha
   nada, a resposta continua `{"found": false, "reason": "ticket_not_found", "workers": []}`. A
   diferença: agora o Lara grava uma linha negada no histórico **também na consulta**
   (`validate-access`). No `register-access` continua sendo uma linha só.

**Nenhum contrato mudou.** Rotas, token, corpo e formato da resposta são os mesmos. A linha
do ingresso (`type: "ticket"`, `ticket.code`, `ticket.message`, `ticket.window`…) é igual; só o
valor de `ticket.code` tem o formato novo.

## O que conferir na aplicação

1. **Não valide o formato do código no aparelho.** Se o app só trata como ingresso o texto que
   começa com `ING`, ou se recusa número de 5 dígitos como "CPF inválido", tire essa checagem:
   mande o que o porteiro digitou para o Lara, como vier. O Lara decide se é CPF, código, placa
   ou empresa.
2. **Teclado.** Se o campo abre o teclado numérico para CPF, mantenha: o porteiro pode digitar
   **só os 5 números** do ingresso. Se houver um campo separado para "código do ingresso",
   aceite letras e números, sem forçar o `ING-`.
3. **Dica na tela.** Onde o app explica o que digitar, troque "código ING-…" por "código do
   ingresso (ex.: CT-48291, ou só os 5 números)".
4. **Não consulte a cada tecla.** Como a consulta de código não encontrado agora grava no
   histórico, chame `validate-access` só quando o porteiro confirmar (Enter ou botão), nunca
   enquanto ele digita. Se o app já faz assim, não há o que mudar.
5. **Mensagem do `ticket_not_found`.** Sugestão: "Ingresso não encontrado. Confira as letras e
   os números com a pessoa ou busque pelo CPF."
6. **Registrar sempre.** Se o app tem um fluxo de "liberar sem registrar", deixe o registro como
   caminho principal para o ingresso: a entrada só conta para o evento quando é registrada.

## Como testar (homologação)

1. No Lara, rode `php artisan ingressos:dados-teste` (ou emita uma cortesia num evento com a
   entrada aberta) e anote o código (`XX-12345`).
2. No app, consulte `XX-12345`, `xx12345` e `12345`: as três acham o mesmo ingresso.
3. Registre: a entrada é feita (`ticket_access_granted`) e a segunda vez dá "já utilizado".
4. Consulte `ZZ-00000`: "não encontrado", e o Histórico do Lara mostra a linha
   "Código de ingresso não encontrado".
