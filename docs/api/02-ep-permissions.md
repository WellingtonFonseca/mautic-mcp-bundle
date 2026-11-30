---
id: ep-permissions
titulo: Catálogo de permissões
metodo: GET
caminho: /api/access/permissions
grupo: Papéis
menu: Catálogo de permissões
---

Lista as permissões que esta instância aceita, no formato `bundle:nível` → nomes. Use para montar o campo `permissions` de um papel.

:::meta
**Login:** OAuth2 · precisa de `user:roles:view`
:::

### Parâmetros

Nenhum.

:::meta
**Respostas:** 200 · 401 sem login · 403 sem `user:roles:view`.
:::

:::codigo Pedido | curl
curl -X GET "https://SEU-MAUTIC/api/access/permissions" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "permissions": {
    "lead:leads": ["create", "delete", "editother", "editown", "full", "viewother", "viewown"],
    "user:roles": ["create", "delete", "edit", "full", "view"]
  }
}
:::
