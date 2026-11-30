---
id: ep-role-apply
titulo: Aplicar papéis
metodo: POST
caminho: /api/access/roles/apply
grupo: Papéis
menu: Aplicar papéis
---

Cria ou atualiza papéis a partir de definições, casando pelo **nome**. Por padrão só **simula** (`dryRun` = `true`): nada é salvo. Com `dryRun: false` grava tudo em uma transação e registra no log de auditoria.

- `mode` `replace` (padrão): as permissões do papel passam a ser exatamente as da definição. `merge`: só acrescenta.
- `strict` `true`: qualquer permissão desconhecida nesta instância recusa o pedido todo.
- Um papel administrador (`isAdmin: true`) ignora `permissions`.
- Nada é salvo se `blockedBy` não estiver vazio (ex.: tirar `isAdmin` do próprio papel, ou ficar sem administrador ativo).

:::meta
**Login:** OAuth2 · só administrador
:::

### Corpo (JSON)

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| definition | objeto | um dos dois | Uma definição de papel (`name`, `description`, `isAdmin`, `permissions`). |
| definitions | lista | um dos dois | Lista não vazia de definições. Nomes repetidos: 400. |
| mode | texto | não | `replace` (padrão) ou `merge`. |
| dryRun | booleano | não | Padrão `true`. |
| strict | booleano | não | Padrão `false`. |
| source | texto | não | Origem, gravada no log de auditoria. |

:::meta
**Respostas:** 200 (também quando `blockedBy` não está vazio: confira `applied`) · 400 corpo inválido, `mode` inválido, booleano errado, nome repetido · 403 não é administrador.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/access/roles/apply" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H 'Content-Type: application/json' \
  -d '{"definition":{"name":"Vendas","description":"Time comercial","isAdmin":false,"permissions":{"lead:leads":["editown","viewown"]}},"mode":"replace","dryRun":false,"source":"https://mautic.exemplo.com"}'
:::

:::codigo Resposta | 200 OK
{
  "dryRun": false,
  "mode": "replace",
  "applied": true,
  "blockedBy": [],
  "roles": [
    {
      "name": "Vendas",
      "created": true,
      "changed": true,
      "isAdminChange": false,
      "added": { "lead:leads": ["editown", "viewown"] },
      "removed": {},
      "unknownPermissions": [],
      "usersAffected": 0
    }
  ]
}
:::
