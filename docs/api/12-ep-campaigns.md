---
id: ep-campaigns
titulo: Estatísticas de campanha
metodo: GET
caminho: /api/campaigns/{id}/stats
grupo: Campanhas
menu: Estatísticas de campanha
---

Uma rota de leitura que o Mautic nativo não tem. Responde o mesmo que a ferramenta MCP `campaign_stats` e nada grava. As demais consultas de campanha usam as rotas nativas `/api/campaigns`.

| Rota | O que devolve |
|---|---|
| `GET /api/campaigns/{id}/stats` | Contatos ativos e removidos e, por evento, disparados, caminho "não", falhas, agendados e atrasados. Query: `dateFrom`, `dateTo` (AAAA-MM-DD; padrão últimos 30 dias; máximo 366 dias) |

:::meta
**Login:** OAuth2 · `campaign:campaigns:viewown` ou `viewother` · **Respostas:** 200 · 400 argumento inválido · 401 sem login · 403 sem permissão · 404 campanha não existe.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/campaigns/5/stats?dateFrom=2026-11-01" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::
