---
id: api-intro
extra: api-intro
titulo: API: introdução
grupo: API
menu: Introdução: base, login, erros
---

As rotas `/api/access/*` **não são do Mautic nativo**. O plugin Mautic MCP as cria para dar paridade com o MCP: cada ação básica de papéis e usuários que existe como ferramenta MCP também existe como rota REST. Elas ficam no código do plugin (`Config/config.php`, bloco `routes → api`). O Mautic coloca o prefixo `/api` em todas.

| Item | Valor |
|---|---|
| Endereço base | `https://SEU-MAUTIC/api/access` |
| Login | OAuth2 (token `Bearer`), o mesmo do endpoint MCP. Sem login: **401**. |
| Formato | JSON. Nos envios use `Content-Type: application/json`. |
| Erros | Sempre `{"errors":[{"code":403,"message":"..."}]}`. 400 = dado inválido, 401 = sem login, 403 = sem permissão, 404 = papel ou usuário não existe, 409 = nome repetido. |
| Simulação | As rotas `apply` só simulam (`dryRun` = `true`) até você enviar `"dryRun": false`. |

### Permissões

- Ler o catálogo de permissões e exportar papéis (`GET /permissions`, `GET /roles/definition`, `GET /roles/definitions`): precisa da permissão `user:roles:view`.
- Aplicar papéis (`POST /roles/apply`): só administrador.
- Todas as rotas de usuários (exportar, aplicar, apagar, ativar, redefinir senha): só administrador. A exportação traz o hash da senha.
- Quem chama não pode se apagar, se desativar nem tirar o próprio papel de administrador, e nenhuma ação pode deixar a instância sem administrador ativo: a resposta traz `blockedBy` e nada é salvo.

:::aviso
Enquanto o plugin Patches ainda tiver cópia destas rotas e das rotas `POST /api/segments/{id}/rebuild` e `GET /api/plugins-installed`, o plugin MCP não as registra (mesmos caminhos, mesmo comportamento).
:::

:::meta
Nos exemplos o endereço, o token, os nomes e os e-mails são fictícios.
:::

:::codigo Formato de erro | 403 | err
{
  "errors": [
    { "code": 403, "message": "Only an admin can change roles." }
  ]
}
:::
