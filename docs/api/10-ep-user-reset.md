---
id: ep-user-reset
titulo: Enviar redefinição de senha
metodo: POST
caminho: /api/access/users/{id}/reset
grupo: Usuários
menu: Enviar redefinição de senha
---

Envia ao usuário o e-mail de redefinição de senha. Não altera a senha.

:::meta
**Login:** OAuth2 · só administrador
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id numérico do usuário. |


:::meta
**Respostas:** 200 · 401 sem login · 403 não é administrador · 404 usuário não existe.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/access/users/7/reset" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "applied": true,
  "blockedBy": [],
  "username": "bruno"
}
:::
