# Prompt para o agent do site (Next.js) — Ingressos: imagem do evento em 16:9

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 30/11/2026. Contrato completo da API: `docs/funcionalidades/ingressos-site-prompt.md` (seção "Telas").

---

A API não mudou. Mudou a orientação que O Lara dá a quem cadastra o evento: a tela de evento agora pede a imagem em **1600 × 900 pixels (proporção 16:9)** e avisa quando o arquivo foge disso. O site precisa exibir a imagem nessa proporção para a arte aparecer inteira.

## Problema hoje

- No **cartão** da lista `/ingressos` a imagem sai em ~16:10, cortando o topo e a base da arte.
- No **detalhe** `/ingressos/{id}` a imagem sai bem mais achatada (~2,3:1), cortando boa parte da arte (título do evento, preço, atração).

## O que fazer no site

1. Na imagem do evento (`image_url`) do **cartão** e do **topo do detalhe**, troque a altura fixa por proporção fixa 16:9:
   - container com `aspect-ratio: 16 / 9` (Tailwind: `aspect-video`), `width: 100%`, `overflow: hidden`;
   - a imagem com `object-fit: cover` e `object-position: center` (com `next/image`: `fill` + `sizes` adequado + `className="object-cover"`).
2. No detalhe, se a imagem ficar grande demais em telas largas, limite a **largura** do container (por exemplo `max-w-3xl`), nunca a altura — limitar a altura muda a proporção e volta a cortar.
3. Sem `image_url`, mantenha o placeholder atual, também em 16:9, para os cartões ficarem alinhados.
4. Não mude a API nem o restante do layout.

## Como testar

- Cadastre no Lara de homologação um evento com uma imagem de 1600 × 900: no cartão e no detalhe a arte aparece inteira, sem corte, no celular e no computador.
- Com uma imagem quadrada ou em pé, ela continua preenchendo o espaço 16:9 (cortada nas bordas) sem distorcer.
