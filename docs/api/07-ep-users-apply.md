---
id: ep-users-apply
titulo: Aplicar usuários
metodo: POST
caminho: /api/access/users/apply
grupo: Usuários
menu: Aplicar usuários
---

Cria ou atualiza usuários a partir de definições, casando pelo `username`. Por padrão só **simula** (`dryRun` = `true`). Nunca apaga usuário. A senha vai como hash (`passwordHash`), sem texto puro.

Um usuário vira `skipped` (ignorado, com `skipReasons`) quando: o papel (`roleName`) não existe aqui ou o nome é ambíguo; `passwordHash` não é um hash válido; usuário novo sem `passwordHash` ou sem `email`; o e-mail já é de outro usuário ou se repete no pedido.

`onlyOnTarget` lista os usernames que existem nesta instância e não estavam no pedido. Nada é salvo se `blockedBy` não estiver vazio.

:::meta
**Login:** OAuth2 · só administrador
:::

### Corpo (JSON)

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| definitions | lista | sim | Lista não vazia. Cada item: `username` (obrigatório), `email`, `firstName`, `lastName`, `position`, `timezone`, `locale`, `signature`, `roleName`, `active`, `passwordHash`. |
| dryRun | booleano | não | Padrão `true`. |
| sendReset | booleano | não | Padrão `false`. `true`: envia e-mail de redefinição de senha aos usuários **criados**. |
| source | texto | não | Origem, gravada no log de auditoria. |

:::meta
**Respostas:** 200 (confira `applied` e `blockedBy`) · 400 corpo inválido, `username` ausente, `active` não booleano, username repetido · 403 não é administrador · 409 dois usuários com o mesmo username.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/access/users/apply" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H 'Content-Type: application/json' \
  -d '{"definitions":[{"username":"bruno","email":"bruno@exemplo.com","firstName":"Bruno","roleName":"Vendas","active":true,"passwordHash":"$2y$13$HASH_DE_EXEMPLO"}],"dryRun":false,"sendReset":false}'
:::

:::codigo Resposta | 200 OK
{
  "dryRun": false,
  "applied": true,
  "blockedBy": [],
  "users": [
    {
      "username": "bruno",
      "created": true,
      "changed": true,
      "changes": ["username"],
      "skipped": false,
      "skipReasons": []
    }
  ],
  "onlyOnTarget": ["ana"]
}
:::
