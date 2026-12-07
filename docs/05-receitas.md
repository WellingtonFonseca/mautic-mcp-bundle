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

### Verificar uma campanha (`campaign-health`)

1. `campaign_health` com o `id` mostra a campanha, os números do período e `attention`.
2. `active` 0 numa campanha publicada: ninguém entrou; confira os segmentos com `segment_get`.
3. Evento com `failed` maior que 0 teve falhas; com `overdue` maior que 0 há contatos agendados no passado (o cron da campanha está atrasado ou parado).
4. `campaign_contacts` e `contact_campaign_events` mostram quem foi afetado.
5. A IA entrega estado, membros e uma linha por evento com problema. Só lê, não grava.

### Auditar segmentos (`segments-audit`)

1. `segments_list` lê todos os segmentos (repita com `start` até cobrir o `total`).
2. Candidatos: contagem 0 ou não publicado.
3. `segment_usage` mostra se algo usa o segmento; `segment_stats` mostra se nunca foi montado ou não teve movimento.
4. A IA entrega os grupos: vazios e sem uso, vazios mas usados, nunca montados, não publicados. Só lê; apagar fica com você.

### Manter o glossário de IA (`glossary`)

1. `glossary_get` mostra `builtAt`, `stale` e `missingCount`.
2. Com `stale` true ou `builtAt` nulo, `glossary_build` com `dryRun` true informa as contagens sem gravar.
3. Com o seu OK, `glossary_build` com `dryRun` false reconstrói. A construção é sempre manual.
4. Campos com `missing` true não têm descrição: peça o significado a você, não adivinhe.

### Montar um segmento a partir de uma descrição (`segments-build`)

1. `glossary_get` com `search` para cada termo do pedido; use alias, tipo, valores e significado.
2. Termo sem entrada ou com `missing` true: a IA pergunta o que significa.
3. `fields_get` confirma que o campo existe, está publicado e com `columnPending` false; `segments_list` mostra se já existe segmento parecido.
4. A IA propõe os filtros com o significado de cada um. Só lê; você cria o segmento no Mautic.
