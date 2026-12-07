---
id: ep-fields-types
titulo: Ler tipos de campo
metodo: GET
caminho: /api/mcp/fields/types
grupo: Campos
menu: Ler tipos de campo
---

Lista os tipos de campo personalizado que este Mautic conhece: alias, nome traduzido e as chaves de `properties` que um campo daquele tipo pode ter. Também lista os tipos cujos valores vêm de uma lista. Só leitura; não altera nada.

:::meta
**Login:** OAuth2 · permissão de ver campos (lead:fields:view)
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão de ver campos.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/mcp/fields/types" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "types": [
    {"alias": "select", "label": "Select", "properties": ["list"]}
  ],
  "listTypes": [
    {"alias": "select", "label": "Select"}
  ]
}
:::
