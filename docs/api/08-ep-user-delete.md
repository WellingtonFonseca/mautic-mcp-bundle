---
id: ep-user-delete
titulo: Apagar um usuário
metodo: POST
caminho: /api/access/users/{id}/delete
grupo: Usuários
menu: Apagar um usuário
---

Apaga o usuário. Recusa (200 com `applied: false` e `blockedBy`) se for o próprio usuário que chama ou o último administrador ativo.

:::meta
**Login:** OAuth2 · só administrador
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id numérico do usuário. |


:::meta
**Respostas:** 200 (confira `applied`) · 401 sem login · 403 não é administrador · 404 usuário não existe.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/access/users/7/delete" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "applied": true,
  "blockedBy": [],
  "username": "bruno"
}
:::

:::codigo Recusado | 200 OK
{
  "applied": false,
  "blockedBy": ["Would leave no active admin user."],
  "username": "ana"
}
:::
