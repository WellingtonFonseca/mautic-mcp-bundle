---
id: ep-fields-create
titulo: Criar um campo
metodo: POST
caminho: /api/mcp/fields/{object}/create
grupo: Campos
menu: Criar um campo
---

Cria um campo (`alias`, `label`, `type`, `description` (obrigatória, até 1000 caracteres) e opcionais `group`, `isPublished`, `isRequired`, `isVisible`, `isListable`, `isUniqueIdentifier`, `defaultValue`, `properties`). `object` é `contact` ou `company`. Mesmo relatório e mesmas regras de `.../definition/apply`; campo desconhecido no corpo dá 400. `dryRun` é true por padrão e devolve `confirmation`.

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/mcp/fields/contact/create" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"alias":"cidade","label":"Cidade","type":"text","description":"Cidade de residência do contato","dryRun":true}'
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
