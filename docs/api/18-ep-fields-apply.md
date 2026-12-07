---
id: ep-fields-apply
titulo: Aplicar definição de campos
metodo: POST
caminho: /api/mcp/fields/{object}/definition/apply
grupo: Campos
menu: Aplicar definição de campos
---

Cria os campos de uma definição (`definition.fields`, exportada por `GET .../definition`) que ainda não existem. `object` é `contact` ou `company`. Só adição: nunca altera, reordena nem apaga campo existente; alias em uso, reservado ou malformado é recusado, nunca renomeado. `columnPending` lista campos cuja coluna será criada depois, em segundo plano. `descriptions` (`{alias: texto}`, opcional) completa a descrição de campo novo; campo novo sem descrição recusa a aplicação inteira (`missingDescription`). Em campo existente a descrição da definição só é copiada se ele não tiver nenhuma (`descriptionCopied`); senão fica `descriptionKept`; acima de 1000 caracteres vai para `invalid` e nada é gravado. `dryRun` é true por padrão: não grava e devolve o bloco `confirmation` (confirme em `POST /api/confirmations/{key}`).

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/mcp/fields/contact/definition/apply" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"definition":{"fields":[{"alias":"cidade","label":"Cidade","type":"text"}]},"dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "created": [],
  "unchanged": [],
  "typeMismatches": [],
  "aliasCollisions": [],
  "invalid": [],
  "columnPending": [],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
