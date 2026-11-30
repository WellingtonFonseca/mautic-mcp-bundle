---
id: ep-users-definitions
titulo: Exportar usuários
metodo: GET
caminho: /api/access/users/definitions
grupo: Usuários
menu: Exportar usuários
---

Devolve a definição de todos os usuários, em ordem de `username` (formato `mautic.access.users.v1`). Traz `passwordHash`: trate o resultado como segredo. Senha em texto, tokens, chaves de API e preferências nunca saem.

:::meta
**Login:** OAuth2 · só administrador
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| roleName | query | não | Só os usuários desse papel. |

:::meta
**Respostas:** 200 · 401 sem login · 403 não é administrador · 404 papel não existe.
:::

:::codigo Pedido | curl
curl -X GET "https://SEU-MAUTIC/api/access/users/definitions?roleName=Vendas" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "format": "mautic.access.users.v1",
  "source": "https://mautic.exemplo.com",
  "exportedAt": "2026-11-30T12:00:00+00:00",
  "users": [
    {
      "format": "mautic.access.user.v1",
      "username": "ana",
      "email": "ana@exemplo.com",
      "firstName": "Ana",
      "lastName": "Silva",
      "position": "",
      "timezone": "",
      "locale": "",
      "signature": "",
      "roleName": "Vendas",
      "active": true,
      "passwordHash": "$2y$13$HASH_DE_EXEMPLO"
    }
  ]
}
:::
