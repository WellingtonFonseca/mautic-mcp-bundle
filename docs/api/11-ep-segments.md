---
id: ep-segments
titulo: Consultas de segmentos
metodo: GET
caminho: /api/segments/list/overview
grupo: Segmentos
menu: Consultas de segmentos
---

Quatro rotas de leitura que o Mautic nativo não tem. Respondem o mesmo que as ferramentas MCP de segmentos e nada gravam.

| Rota | O que devolve |
|---|---|
| `GET /api/segments/list/overview` | Segmentos com a contagem em cache. Query: `search`, `publishedOnly`, `start`, `limit` (1 a 100, padrão 20) |
| `GET /api/segments/{id}/stats` | Contatos adicionados, removidos e total por dia. Query: `dateFrom`, `dateTo` (AAAA-MM-DD; padrão últimos 30 dias; máximo 366 dias) |
| `GET /api/segments/{id}/usage` | Campanhas, segmentos e e-mails que usam o segmento, e `canDelete` |
| `GET /api/segments/{id}/contacts` | Id, e-mail e nome dos contatos, com `total`. Query: `manual` (`any`, `added`, `removed`), `start`, `limit` |

:::meta
**Login:** OAuth2 · `lead:lists:viewown` ou `viewother`; `/contacts` exige também `lead:leads:viewown` ou `viewother` · **Respostas:** 200 · 400 argumento inválido · 401 sem login · 403 sem permissão · 404 segmento não existe.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/segments/12/contacts?limit=2" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::
