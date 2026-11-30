---
id: ep-settings-prefixes-set-set
titulo: Gravar prefixos
metodo: POST
caminho: /api/settings/prefixes-set
grupo: Configurações
menu: Gravar prefixos
---

Define os prefixos de campanhas ou segmentos (`kind`: `campaign` ou `segment`). `mode` `replace` (padrão) deixa a lista igual à enviada; prefixo removido ainda em uso é avisado em `warnings`. `merge` só acrescenta. `dryRun` é true por padrão: só simula. Exige o plugin Patches.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/settings/prefixes" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"kind": "campaign", "prefixes": ["CAMP"], "mode": "merge", "dryRun": false}'
:::

:::codigo Resposta | 200 OK
{
  "before": ["A"],
  "after": ["A", "CAMP"],
  "diff": {"added": ["CAMP"], "removed": [], "moved": []},
  "warnings": [],
  "saved": true
}
:::
