---
id: ep-glossary
titulo: Ler o glossário
metodo: GET
caminho: /api/mcp/glossary
grupo: Campos
menu: Ler o glossário
---

Lê o glossário de IA já construído: o significado de cada campo (da descrição do campo) e os termos livres. Só leitura; nunca reconstrói o glossário.

Filtros na URL: `search`, `object` (contact, company ou custom_object), `customObject`, `missingOnly` (1 ou true: só campos sem descrição), `limit` (50; máximo 200) e `offset`.

:::meta
**Login:** OAuth2 · permissão de ver campos (lead:fields:view)
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão de ver campos.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/mcp/glossary?object=contact&missingOnly=1" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "builtAt": "2026-12-07 10:00:00",
  "stale": false,
  "staleSince": null,
  "missingCount": 1,
  "total": 1,
  "limit": 50,
  "offset": 0,
  "entries": [
    {"kind": "field", "term": "cidade", "object": "contact", "alias": "cidade", "label": "Cidade", "type": "text", "meaning": null, "values": [], "synonyms": [], "missing": true}
  ]
}
:::
