# Prompt para o agent do Lara Externos: consulta de motos elétricas

**Sistema externo:** Lara Externos (Monitor de Acesso, app da guarita)

## Contexto

Motos e scooters elétricas não têm placa, então a câmera da portaria não as identifica. Desde 14/12/2026 a secretaria cadastra no Lara o sócio, a identificação (normalmente o número do chassi) e de 1 a 3 fotos de cada uma.

> **Atualização de 23/12/2026:** na tela, o campo passou a se chamar **Identificação** (antes "Chassi"). O campo da API continua `chassis` — só o rótulo muda. Se o app já está pronto, troque os textos conforme o item "O que fazer no app" e o prompt [motos-eletricas-identificacao-prompt.md](motos-eletricas-identificacao-prompt.md). O porteiro precisa consultar esse cadastro no app da guarita para conferir de quem é o veículo.

É **só consulta**: não abre cancela, não registra entrada e não cadastra. Cadastro e correção são feitos no Lara, pela secretaria.

## API do Lara

As duas rotas usam o token da portaria que o app já envia para `/api/fleet/*` (`Authorization: Bearer <token>`, escopo `portaria`). Não é preciso token novo.

### Buscar

`GET /api/parking/electric-vehicles?q=<texto>`

`q` aceita de 2 a 100 caracteres:

- **matrícula**, sempre inteira;
- parte do **nome** do sócio;
- **identificação** (`chassis`) inteira ou um pedaço (3 ou mais letras e números), com ou sem espaço e hífen;
- **marca/modelo** ou **cor**. Várias palavras se somam: `scooter vermelha`.

Codifique o texto na URL (`encodeURIComponent` ou equivalente).

```json
{
  "ok": true,
  "truncated": false,
  "vehicles": [
    {
      "id": 7,
      "title_code": "12345",
      "member_name": "Marina Costa",
      "member_type": "titular",
      "chassis": "LX500ABC123",
      "brand_model": "Voltz EV1",
      "color": "Vermelha",
      "photos": [
        {
          "id": 15,
          "path": "/api/parking/electric-vehicles/7/photos/15",
          "thumb_path": "/api/parking/electric-vehicles/7/photos/15?size=thumb"
        }
      ]
    }
  ]
}
```

- `member_type`: `titular` ou `dependente`.
- `chassis` (a identificação) pode ser `null`: o veículo não tem identificação, ou o número está ilegível. Nesse caso a conferência é só pelas fotos.
- `brand_model` e `color` podem ser `null`.
- Vêm no máximo 20 resultados. `truncated: true` quer dizer que há mais.
- Só aparecem cadastros ativos. Moto vendida sai da busca.
- Nada encontrado: 200 com `vehicles: []`.

| Resposta | Quando |
|---|---|
| 401 ou 403 | Token ausente, vencido ou sem o escopo `portaria` |
| 422, `error: term_required` | `q` com menos de 2 ou mais de 100 caracteres |

### Foto

`GET <path>` devolve `image/jpeg` (até 1600 px). `thumb_path` devolve a miniatura (480 px).

- `path` é relativo: junte com o endereço do Lara que o app já usa.
- A foto **também exige o token**. Uma tag `<img>` apontando direto para o Lara não envia o cabeçalho e recebe 401. Busque a imagem pelo servidor do app e repasse ao navegador, ou baixe com o cabeçalho e mostre como blob. **Não coloque o token na URL nem no navegador**, se hoje ele só existe no servidor.
- 404: o cadastro recebeu baixa ou a foto foi trocada. Refaça a busca.
- O `id` da foto muda quando ela é trocada, então dá para guardar a imagem em cache por um dia.

## O que fazer no app

1. **Tela "Motos elétricas"**, com acesso fácil a partir da tela principal. Um campo de busca só, grande, com o texto "Matrícula, nome, identificação, modelo ou cor", e o botão **Buscar** (Enter também busca).
2. **Resultado em cartões**: a miniatura da primeira foto, o nome do sócio, a matrícula, titular ou dependente, marca/modelo, cor e a identificação em letra grande e de largura fixa.
3. **Ao tocar no cartão**, mostre todas as fotos grandes e a identificação em destaque, com o rótulo **Identificação**, para o porteiro comparar com o veículo.
4. **Sem identificação** (`null`): mostre o aviso "Sem identificação: confira pelas fotos" no lugar do número.
5. **Nada encontrado**: "Nenhuma moto elétrica encontrada. Confira a matrícula ou oriente o sócio a procurar a secretaria para cadastrar."
6. **`truncated: true`**: "Há mais resultados. Digite a matrícula ou mais letras do nome."
7. **Sem conexão ou erro 5xx**: avise que a consulta não funcionou e ofereça tentar de novo. Não mostre "não encontrada", que faria o porteiro mandar à secretaria quem já tem cadastro.
8. Não guarde nomes, matrículas e fotos no aparelho além do cache da sessão: são dados pessoais de sócios.

Siga o visual e os padrões que o app já tem. Se algo deste prompt não bater com a estrutura do app, aponte antes de mudar.

## Como testar

Use o ambiente de homologação do Lara, com um cadastro feito lá pela secretaria ou pela TI:

- a matrícula inteira acha; um pedaço da matrícula não acha;
- um pedaço da identificação acha, com ou sem hífen;
- duas palavras (`modelo cor`) acham só quem combina com as duas;
- um cadastro sem identificação mostra o aviso;
- as fotos aparecem, e o token não é visível nas ferramentas do navegador;
- depois da baixa no Lara, o veículo some da busca;
- com o Lara fora do ar, aparece a mensagem de erro, e não "nenhuma encontrada".

Ao terminar, atualize a documentação do app.
