---
id: ep-user-active
titulo: Ativar ou desativar um usuário
metodo: POST
caminho: /api/access/users/{id}/active
grupo: Usuários
menu: Ativar ou desativar um usuário
---

Liga ou desliga o usuário. Desativar recusa (200 com `applied: false`) se for o próprio usuário que chama ou o último administrador ativo.

:::meta
**Login:** OAuth2 · só administrador
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id numérico do usuário. |
| active | corpo | sim | `true` ativa, `false` desativa (booleano). |

:::meta
**Respostas:** 200 (confira `applied`) · 400 `active` ausente ou não booleano · 401 sem login · 403 não é administrador · 404 usuário não existe.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/access/users/7/active" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H 'Content-Type: application/json' \
  -d '{"active":false}'
:::

:::codigo Resposta | 200 OK
{
  "applied": true,
  "blockedBy": [],
  "username": "bruno"
}
:::
