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

- As três só leem. Nenhuma altera dados.
- As receitas também aparecem como **prompts** MCP (`prompts/list`, `prompts/get`).
- Os plugins parceiros somam as suas ferramentas à lista (por exemplo, as de Custom Objects).

## 7. Dados devolvidos {#retornos}

- **search_contacts**: `total`, `count` e `contacts` (id, e-mail, nome, sobrenome, empresa, telefone, pontos, data de alteração).
- **list_installed_plugins**: `mauticVersion` e `plugins` (nome, bundle, versão, `isMissing`, `published`).
- **cookbook_recipes**: `recipes` (nome, título, descrição) ou `recipe` (nome, título, texto em Markdown).
