---
id: ferramentas
titulo: Ferramentas do plugin
grupo: Ferramentas
---

## 6. Ferramentas deste plugin {#lista}

| Ferramenta | O que faz | Escreve? |
|---|---|---|
| `search_contacts` | Busca contatos por texto livre (`query`) ou e-mail exato (`email`). Devolve até `limit` contatos (1 a 50, padrão 10), do mais ativo ao menos | Não |
| `list_installed_plugins` | Lista os plugins instalados na instância, com a versão, e a versão do núcleo do Mautic. Exige a permissão `plugin:plugins:manage` | Não |
| `cookbook_recipes` | Lista as receitas (passo a passo para agentes) ou devolve o texto de uma, com `name` | Não |
| `access_roles_list` | Lista os papéis (id, nome, descrição, admin), com filtro `search` pelo nome. Exige `user:roles:view` | Não |
| `access_role_get` | Mostra um papel por `id` ou `name`, com a matriz de permissões. Exige `user:roles:view` | Não |
| `access_roles_lookup` | Lista curta de papéis (id e nome) para escolher um papel. Exige `user:users:create` ou `user:users:edit` | Não |
| `access_users_list` | Lista os usuários, com filtros `search`, `roleName` e `active`. Nunca devolve senha. Exige `user:users:view` | Não |
| `access_user_get` | Mostra um usuário por `id` ou `username`. Nunca devolve senha, hash, token ou chave de API. Exige `user:users:view` | Não |
| `access_user_self` | Mostra o usuário desta conexão. Não exige permissão extra | Não |
| `access_user_check_permission` | Diz se um usuário tem cada permissão da lista `permissions` (`bundle:level:nome`). Outro usuário exige `user:users:view` | Não |
| `access_permissions_catalog` | Catálogo das permissões aceitas em um papel. Exige `user:roles:view`. Só aparece com o plugin Patches instalado | Não |
| `access_role_get_definition` | Exporta um papel (`name`) como definição portátil. Exige `user:roles:view`. Só com o plugin Patches | Não |
| `access_roles_export` | Exporta todos os papéis em um JSON portátil. Exige `user:roles:view`. Só com o plugin Patches | Não |
| `access_users_export` | Exporta os usuários (com o hash da senha, para o clone manter a senha). Só administrador. Só com o plugin Patches | Não |
| `access_diff` | Compara papéis (`definitions`, vindos de outra instância) com os desta, sem gravar. Só administrador. Só com o plugin Patches | Não |
| `access_role_apply_definition` | Deixa um papel igual à `definition` (`mode` replace ou merge; `strict`; `source` para o registro). Só administrador. Só com o plugin Patches. Padrão `dryRun` true (só mostra); envie `dryRun` false para gravar | Sim |
| `access_roles_apply_all` | Igual a `access_role_apply_definition`, para vários papéis (`definitions`) de uma vez | Sim |
| `access_role_create` | Cria um papel (`name`, `description`, `isAdmin`, `permissions`). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_role_update` | Edita um papel (`name`; `description`, `isAdmin`, `permissions` opcionais; `permissions` troca a matriz inteira). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_role_delete` | Apaga um papel (`name` e `confirmName` iguais). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_users_apply` | Cria ou atualiza usuários pelo `username` a partir de `definitions` (a lista `users` de `access_users_export` de outra instância), mantendo a mesma senha (`passwordHash`). `sendReset` envia troca de senha aos criados. Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_user_create` | Cria um usuário (`username`, `email`, `roleName`; opcionais `firstName`, `lastName`, `locale`, `timezone`, `active`). Exige `passwordHash` ou `sendReset` true. Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_user_update` | Edita um usuário pelo `username` exato; só os campos enviados mudam. Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_user_set_active` | Ativa ou desativa um usuário (`username`, `active`). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_user_delete` | Apaga um usuário (`username` e `confirmUsername` iguais). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |
| `access_user_send_password_reset` | Envia o e-mail de troca de senha a um usuário (`username`). Só administrador. Só com o plugin Patches. Padrão `dryRun` true | Sim |

- As ferramentas marcadas "Sim" gravam dados; as demais só leem.
- Receitas de acessos: `access-clone-roles`, `access-clone-users`, `access-audit-permissions` e `access-edit-role-safely` (clonar papéis e usuários de uma instância modelo, auditar permissões, editar um papel com segurança).
- As receitas também aparecem como **prompts** MCP (`prompts/list`, `prompts/get`).
- Os plugins parceiros somam as suas ferramentas à lista (por exemplo, as de Custom Objects).

## 7. Dados devolvidos {#retornos}

- **search_contacts**: `total`, `count` e `contacts` (id, e-mail, nome, sobrenome, empresa, telefone, pontos, data de alteração).
- **list_installed_plugins**: `mauticVersion` e `plugins` (nome, bundle, versão, `isMissing`, `published`).
- **cookbook_recipes**: `recipes` (nome, título, descrição) ou `recipe` (nome, título, texto em Markdown).
