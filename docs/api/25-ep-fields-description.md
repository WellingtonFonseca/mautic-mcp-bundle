---
id: ep-ep-fields-description
titulo: Definir a descrição de um campo
metodo: PATCH
caminho: /api/mcp/fields/{object}/{alias}/description
grupo: Campos
menu: Descrição de um campo
---

Define ou substitui a descrição (glossário de IA) de UM campo existente. `object` é `contact` ou `company`; campo fixo também vale. Para um campo de Objeto Personalizado use `PATCH /api/mcp/custom-objects/{customObject}/fields/{alias}/description` (`{customObject}` é o alias do objeto; só o texto da descrição é gravado, nunca a definição; exige o plugin Custom Objects, senão 409; exige permissão de ver e de editar esse objeto, senão 403; só aceita `description` e `dryRun`). Corpo: `description` (1 a 1000 caracteres) e `dryRun` (true por padrão: não grava e devolve o bloco `confirmation`; confirme em `POST /api/confirmations/{key}`).

:::meta
**Login:** OAuth2 · permissão de editar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 sem permissão de editar campos · 404 campo não existe · 422 descrição vazia ou acima de 1000 caracteres.
:::

:::codigo Pedido | curl
curl -X PATCH "https://SEU-MAUTIC/api/mcp/fields/contact/cidade/description" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"description":"Cidade de residência do contato.","dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "object": "contact",
  "alias": "cidade",
  "dryRun": true,
  "applied": false,
  "from": "",
  "to": "Cidade de residência do contato.",
  "unchanged": false,
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
