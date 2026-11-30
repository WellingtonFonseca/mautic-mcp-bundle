---
id: ep-settings-prefixes
titulo: Ler prefixos
metodo: GET
caminho: /api/settings/prefixes
grupo: Configurações
menu: Ler prefixos
---

Mostra os prefixos registrados de campanhas e segmentos (plugin Patches), com o uso de cada um. Parâmetro `kind` opcional: `campaign` ou `segment`. Só leitura; não altera nada.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 parâmetro inválido · 422 plugin Patches ausente · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/settings/prefixes?kind=campaign" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "campaign": {"prefixes": ["[A]"], "usage": {"[A]": 3}, "unregisteredInUse": {}},
  "segment": {"prefixes": [], "usage": {}, "unregisteredInUse": {}}
}
:::
