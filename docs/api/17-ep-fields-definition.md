---
id: ep-fields-definition
titulo: Exportar definição dos campos
metodo: GET
caminho: /api/mcp/fields/{object}/definition
grupo: Campos
menu: Exportar definição dos campos
---

Exporta a definição dos campos personalizados em JSON, para copiar a outra instância. `object` é `contact` ou `company`. Padrão: todos os campos não fixos. `aliases` (lista separada por vírgula) exporta só os pedidos. Só leitura; nada é aplicado.

:::meta
**Login:** OAuth2 · permissão de ver campos (lead:fields:view)
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão de ver campos.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/mcp/fields/contact/definition?aliases=cidade,plano" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "object": "contact",
  "definitionVersion": "9f2c...",
  "count": 1,
  "fields": [{"alias": "cidade", "label": "Cidade", "type": "text", "group": "core"}]
}
:::
