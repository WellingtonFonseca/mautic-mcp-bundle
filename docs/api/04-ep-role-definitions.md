---
id: ep-role-definitions
titulo: Exportar todos os papéis
metodo: GET
caminho: /api/access/roles/definitions
grupo: Papéis
menu: Exportar todos os papéis
---

Devolve a definição de todos os papéis, em ordem de nome (formato `mautic.access.roles.v1`). O resultado pode ser enviado direto em `POST /roles/apply` (campo `definitions`) em outra instância.

:::meta
**Login:** OAuth2 · precisa de `user:roles:view`
:::

### Parâmetros

Nenhum. O campo `source` da resposta traz o endereço desta instância.

:::meta
**Respostas:** 200 · 403 sem `user:roles:view` · 409 dois papéis com o mesmo nome.
:::

:::codigo Pedido | curl
curl -X GET "https://SEU-MAUTIC/api/access/roles/definitions" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "format": "mautic.access.roles.v1",
  "source": "https://mautic.exemplo.com",
  "exportedAt": "2026-11-30T12:00:00+00:00",
  "roles": [
    {
      "format": "mautic.access.role.v1",
      "name": "Vendas",
      "description": "Time comercial",
      "isAdmin": false,
      "permissions": { "lead:leads": ["editown", "viewown"] }
    }
  ]
}
:::
