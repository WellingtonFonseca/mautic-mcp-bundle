---
id: ep-ep-fields-reorder
titulo: Reordenar campos
metodo: POST
caminho: /api/mcp/fields/{object}/reorder
grupo: Campos
menu: Reordenar campos
---

Muda a ordem de exibição dos campos listados em `aliases` (mínimo 2, sem repetir): eles trocam entre si as posições que já ocupam; os não listados não se mexem. `object` é `contact` ou `company`. `dryRun` é true por padrão e devolve `confirmation`.

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos · 422 mudança recusada.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/mcp/fields/contact/reorder" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"aliases":["cidade","estado"],"dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "order": {"from": [{"alias": "estado", "order": 10}, {"alias": "cidade", "order": 11}], "to": [{"alias": "cidade", "order": 10}, {"alias": "estado", "order": 11}]},
  "unchanged": [],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
