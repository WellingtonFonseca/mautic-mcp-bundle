---
id: ex-search-contacts
titulo: Exemplo: buscar um contato
metodo: POST
caminho: /api/mcp
grupo: Exemplos
menu: Buscar um contato
---

Chamada de `tools/call` com a ferramenta `search_contacts` e o argumento `email`. O resultado traz o contato achado e o total de resultados.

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
