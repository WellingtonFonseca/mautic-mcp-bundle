---
id: ex-search-contacts
titulo: Exemplo: buscar um contato
metodo: POST
caminho: /api/mcp
grupo: Exemplos
menu: Buscar um contato
---

Chamada de `tools/call` com a ferramenta `search_contacts` e o argumento `email`. A resposta é o envelope JSON-RPC: `result.structuredContent` traz o total e os contatos; `result.content` repete o mesmo JSON como texto; `result.isError` é `false`.

:::codigo tools/call | curl
curl -X POST https://mautic.exemplo.com/api/mcp \
  -H 'Authorization: Bearer SEU_TOKEN' \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"search_contacts","arguments":{"email":"ana@exemplo.com"}}}'
:::

:::codigo Resposta | 200
{
  "jsonrpc": "2.0",
  "id": 1,
  "result": {
    "isError": false,
    "structuredContent": {
      "total": 1,
      "count": 1,
      "contacts": [
        {
          "id": 42,
          "email": "ana@exemplo.com",
          "firstname": "Ana",
          "lastname": "Silva",
          "company": "Exemplo",
          "phone": null,
          "points": 10,
          "dateModified": "2026-11-27T14:30:00+00:00"
        }
      ]
    },
    "content": [
      {
        "type": "text",
        "text": "{\"total\":1,\"count\":1,\"contacts\":[{\"id\":42,\"email\":\"ana@exemplo.com\",\"firstname\":\"Ana\",\"lastname\":\"Silva\",\"company\":\"Exemplo\",\"phone\":null,\"points\":10,\"dateModified\":\"2026-11-27T14:30:00+00:00\"}]}"
      }
    ]
  }
}
:::
