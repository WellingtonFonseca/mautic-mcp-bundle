---
id: receitas
titulo: Receitas (passo a passo para agentes)
grupo: Receitas
---

## 10. Receitas {#receitas}

As receitas são o passo a passo que a IA segue para tarefas com vários passos. Usam só as ferramentas deste servidor e sempre começam com `dryRun` true: a IA mostra o resultado e pede OK antes de gravar.

- Liste com a ferramenta `cookbook_recipes` (sem `name`). Com `name`, devolve o texto completo da receita.
- As mesmas receitas aparecem como **prompts** MCP (`prompts/list`, `prompts/get`).
- Ao receber uma tarefa de vários passos, a IA deve **começar por aqui**.

### Clonar papéis de uma instância modelo (`access-clone-roles`)

1. Na instância destino, `access_permissions_catalog` mostra quais permissões ela conhece.
2. Na origem, `access_roles_export` exporta todos os papéis.
3. No destino, `access_diff` compara sem gravar.
4. No destino, `access_roles_apply_all` com `mode` replace e `dryRun` true mostra o que muda.
5. A IA mostra o resumo e pede OK (cuidado com permissões removidas e usuários afetados).
6. Mesmo comando com `dryRun` false grava tudo ou nada.
7. `access_diff` de novo: todo papel deve vir com `changed=false`.

### Clonar usuários de uma instância modelo (`access-clone-users`)

1. Clone os papéis antes (receita acima). Usuário cujo papel não existe no destino é ignorado.
2. Na origem, `access_users_export` (a senha vai como hash, nunca em texto).
3. No destino, `access_users_apply` com `dryRun` true mostra criados, alterados e ignorados.
4. A IA mostra o resumo e pede OK. Usuários que existem só no destino não são apagados.
5. Mesmo comando com `dryRun` false grava. Com `sendReset` false ninguém recebe e-mail.
6. Novo `dryRun` true: todo usuário deve vir sem mudança.

### Auditar quem pode fazer algo (`access-audit-permissions`)

1. `access_users_list` com `active` true lista os usuários ativos.
2. Para cada um, `access_user_check_permission` diz se tem a permissão (`bundle:level:nome`).
3. `access_role_get` explica o motivo: papel administrador ou permissão listada.
4. A IA entrega quem tem, quem não tem e quais papéis concedem. Só lê, não grava.

### Editar um papel com segurança (`access-edit-role-safely`)

1. `access_role_get_definition` guarda o "antes".
2. `access_permissions_catalog` mostra os nomes válidos, se preciso.
3. Monte a matriz nova a partir da atual: `permissions` troca a matriz inteira.
4. `access_role_update` com `dryRun` true mostra adicionadas, removidas e usuários afetados.
5. A IA pede OK e repete com `dryRun` false.
6. `access_diff` confirma `changed=false`. Para desfazer, use o "antes" em `access_role_apply_definition`.
