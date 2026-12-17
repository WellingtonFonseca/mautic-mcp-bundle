---
id: ep-segments-create
titulo: Criar um segmento
metodo: POST
caminho: /api/mcp/segments
grupo: Segmentos
menu: Criar um segmento
---

Cria um segmento. Campos: `name` (obrigatório, 1 a 191 caracteres), `alias`, `description`, `isPublished` (padrão true), `publicName`, `category` (id), `prefix`, `filters` (lista). O segmento sai sempre público; `isGlobal` e `isPreferenceCenter` são recusados (400). Com o plugin Patches, `prefix` é obrigatório e `publicName` é ignorado. `dryRun` é true por padrão: valida, não grava e devolve `confirmation`. `rebuild` (padrão true) recalcula o segmento publicado com filtros depois de gravar; o resultado vem em `rebuild` (`dispatched`, `not_published`, `failed`, `skipped` ou `not_needed`).

:::meta
**Login:** OAuth2 · permissão de criar segmentos (lead:lists:create)
:::

:::meta
**Respostas:** 200 · 400 entrada inválida · 401 sem login · 403 sem permissão · 409 alias já usado.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/mcp/segments" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"name":"Clientes de SP","dryRun":true}'
:::

:::codigo Resposta | 200 OK
{
  "dryRun": true,
  "action": "create",
  "after": {"name": "Clientes de SP", "alias": "clientes-de-sp", "published": true, "filters": []},
  "changes": [],
  "filtersChanged": false,
  "warnings": [],
  "confirmation": {"key": "UUID", "expiresAt": "...", "howTo": "..."}
}
:::
