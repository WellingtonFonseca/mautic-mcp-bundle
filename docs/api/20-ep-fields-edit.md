---
id: ep-ep-fields-edit
titulo: Editar um campo
metodo: PATCH
caminho: /api/mcp/fields/{object}/{alias}
grupo: Campos
menu: Editar um campo
---

Edita um campo existente: `changes` traz só o que muda (`label`, `group`, `defaultValue`, `required`, `visible`, `listable`, `publiclyUpdatable`, `unique`, `published`, `charLengthLimit`, `options`). `object` é `contact` ou `company`. Nunca muda alias nem tipo; campo fixo só aceita `label` e `visible`; remover opção em uso ou reduzir `charLengthLimit` abaixo do maior valor gravado é sempre recusado (422). `dryRun` é true por padrão e devolve `confirmation`.

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos · 422 mudança recusada.
:::

:::codigo Pedido | curl
curl -X PATCH "https://SEU-MAUTIC/api/mcp/fields/contact/cidade" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"changes":{"label":"Cidade de residência"},"dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "changes": {"label": {"from": "Cidade", "to": "Cidade de residência"}},
  "unchanged": [],
  "affectedRows": null,
  "warnings": [],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
