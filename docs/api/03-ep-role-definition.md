---
id: ep-role-definition
titulo: Exportar um papel
metodo: GET
caminho: /api/access/roles/definition
grupo: Papéis
menu: Exportar um papel
---

Devolve a definição portátil de **um** papel, pelo nome (formato `mautic.access.role.v1`). Papel administrador sai com `permissions` vazio.

:::meta
**Login:** OAuth2 · precisa de `user:roles:view`
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| name | query | sim | Nome exato do papel. |

:::meta
**Respostas:** 200 · 403 sem `user:roles:view` · 404 nenhum papel com esse nome · 409 dois papéis com o mesmo nome (renomeie um).
:::

:::codigo Pedido | curl
curl -X GET "https://SEU-MAUTIC/api/access/roles/definition?name=Vendas" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "format": "mautic.access.role.v1",
  "name": "Vendas",
  "description": "Time comercial",
  "isAdmin": false,
  "permissions": {
    "lead:leads": ["editown", "viewown"]
  }
}
:::
