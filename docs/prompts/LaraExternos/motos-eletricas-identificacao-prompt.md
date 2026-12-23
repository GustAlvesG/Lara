# Prompt para o agent do Lara Externos: "Chassi" vira "Identificação" nas motos elétricas

**Sistema externo:** Lara Externos (Monitor de Acesso, app da guarita)
**Data:** 23/12/2026

## O que mudou no Lara

Na tela **SIV › Motos Elétricas**, o campo "Chassi" passou a se chamar **Identificação**: nem toda moto tem o chassi legível, e às vezes a secretaria usa outro número gravado no veículo. É só o nome na tela.

**A API não mudou.** `GET /api/parking/electric-vehicles` continua devolvendo o campo `chassis` (que pode ser `null`), com o mesmo formato, o mesmo escopo `portaria` e a mesma busca. Não renomeie nada no consumo da API.

## O que fazer no app

Na consulta de motos elétricas, troque só os textos que o porteiro vê:

| Antes | Depois |
|---|---|
| Campo de busca: "Matrícula, nome, chassi, modelo ou cor" | "Matrícula, nome, identificação, modelo ou cor" |
| Rótulo "Chassi" no cartão e no detalhe | "Identificação" |
| Aviso "Sem chassi: confira pelas fotos" | "Sem identificação: confira pelas fotos" |

Procure no app qualquer outro texto visível com "chassi" ligado às motos elétricas e troque por "identificação" (palavra feminina: "a identificação"). Nomes de variáveis e o campo `chassis` da resposta ficam como estão.

## Como testar

- A busca por um pedaço da identificação continua achando o cadastro.
- O cartão e o detalhe mostram "Identificação".
- Um cadastro sem identificação mostra o aviso novo.

Ao terminar, atualize a documentação do app. O prompt completo da tela continua em [motos-eletricas-consulta-prompt.md](motos-eletricas-consulta-prompt.md).
