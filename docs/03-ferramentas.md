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

:::exemplo
**Buscar um contato**

Chamada de `tools/call` com a ferramenta `search_contacts` e o argumento `email`.

O resultado traz o contato achado e o total de resultados.
:::

:::codigo tools/call | curl
curl -X POST https://mautic.exemplo.com/api/mcp \
  -H 'Authorization: Bearer SEU_TOKEN' \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"search_contacts","arguments":{"email":"ana@exemplo.com"}}}'
:::

:::codigo Resposta | 200
{
  "total": 1,
  "count": 1,
  "contacts": [
    { "id": 42, "email": "ana@exemplo.com", "firstname": "Ana", "points": 10 }
  ]
}
:::
