---
id: ep-glossary-build
titulo: Construir o glossário
metodo: POST
caminho: /api/mcp/glossary/build
grupo: Campos
menu: Construir o glossário
---

Reconstrói o glossário de IA a partir das descrições dos campos e dos termos livres. Só reescreve as tabelas derivadas do glossário; pode ser repetido sem efeito colateral.

Também dá para construir pelo terminal: `php bin/console mautic:mcp:glossary:build` (opção `--if-stale` constrói só se o glossário estiver desatualizado). A construção é manual.

:::meta
**Login:** OAuth2 · permissão de gerenciar campos (lead:fields:full)
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão de gerenciar campos.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/mcp/glossary/build" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{"entryCount": 42, "missingCount": 3, "fieldCount": 38, "termCount": 4}
:::
