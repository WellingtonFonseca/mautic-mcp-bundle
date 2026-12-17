---
id: ep-segments-edit
titulo: Editar um segmento
metodo: PATCH
caminho: /api/mcp/segments/{id}
grupo: Segmentos
menu: Editar um segmento
---

Edita um segmento: `changes` traz só o que muda (`name`, `description`, `isPublished`, `publicName`, `category`, `prefix`, `filters`). `filters` substitui a lista inteira; `filters: []` deixa o segmento sem ninguém e só passa com `confirmEmpty: true` (senão 422). O alias não muda (400). `dryRun` é true por padrão e devolve `confirmation`. `rebuild` (padrão true) recalcula se os filtros mudaram ou se o segmento foi publicado.

:::meta
**Login:** OAuth2 · permissão de editar segmentos (lead:lists:editown ou editother)
:::

:::meta
**Respostas:** 200 · 400 entrada inválida · 401 sem login · 403 sem permissão · 404 segmento não existe · 422 filtros vazios sem confirmEmpty.
:::

:::codigo Pedido | curl
curl -X PATCH "https://SEU-MAUTIC/api/mcp/segments/12" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"changes":{"name":"Clientes do Sudeste"},"dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "dryRun": true,
  "action": "edit",
  "id": 12,
  "changes": {"name": {"from": "Clientes de SP", "to": "Clientes do Sudeste"}},
  "filtersChanged": false,
  "warnings": [],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
