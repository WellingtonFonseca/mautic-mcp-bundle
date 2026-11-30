---
id: ep-plugins-installed
titulo: Listar plugins instalados
metodo: GET
caminho: /api/plugins-installed
grupo: Segmentos e plugins
menu: Listar plugins instalados
---

Lista os plugins que o Mautic conhece e a versão do Mautic. Só leitura. O Mautic nativo não tem rota REST para isso. `published` é `true` quando ao menos uma integração do plugin está publicada.

:::meta
**Login:** OAuth2 · permissão `plugin:plugins:manage`
:::

:::meta
**Respostas:** 200 · 401 sem login · 403 sem permissão.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/plugins-installed" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "mauticVersion": "5.2.1",
  "plugins": [
    {
      "name": "Mautic MCP",
      "bundle": "MauticMcpBundle",
      "version": "0.14.5",
      "isMissing": false,
      "published": true
    }
  ]
}
:::
