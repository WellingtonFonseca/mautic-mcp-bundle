---
id: ep-fields-usage
titulo: Ler uso de um campo
metodo: GET
caminho: /api/mcp/fields/{object}/{alias}/usage
grupo: Campos
menu: Ler uso de um campo
---

Lista os segmentos cujos filtros usam um campo personalizado. `object` é `contact` ou `company`. Só leitura; não altera nada. Sem a permissão de ver segmentos de outros usuários, só a contagem vem e `segmentsHidden` é `true`.

:::meta
**Login:** OAuth2 · permissão de ver campos (lead:fields:view)
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão de ver campos.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/mcp/fields/contact/cidade/usage" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "object": "contact",
  "alias": "cidade",
  "usedInSegment": true,
  "segmentCount": 1,
  "segments": [{"id": 7, "name": "Clientes de SP"}],
  "segmentsHidden": false
}
:::
