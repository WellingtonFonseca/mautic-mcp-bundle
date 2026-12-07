---
id: ep-ep-fields-delete
titulo: Apagar um campo
metodo: DELETE
caminho: /api/mcp/fields/{object}/{alias}
grupo: Campos
menu: Apagar um campo
---

Apaga UM campo personalizado e a coluna dele no banco, com todos os valores gravados. Não dá para desfazer. `object` é `contact` ou `company`. É sempre recusado (422), sem exceção: campo usado em filtro de segmento, campo fixo, identificador único, coluna ainda não criada e campo em edição por outro usuário. `dryRun` é true por padrão: nada é apagado e a resposta traz `confirmation`. Com `dryRun` false, `confirmAlias` deve ser igual ao alias do caminho.

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos · 404 campo não existe · 422 apagar recusado.
:::

:::codigo Pedido | curl
curl -X DELETE "https://SEU-MAUTIC/api/mcp/fields/contact/cidade" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "object": "contact",
  "alias": "cidade",
  "dryRun": true,
  "applied": false,
  "deletable": true,
  "blockedBy": [],
  "rowsWithValue": 120,
  "warnings": ["Deleting drops the database column and every value stored in it; this cannot be undone."],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
