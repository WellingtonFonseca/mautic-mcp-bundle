---
id: ep-settings-export
titulo: Exportar configurações
metodo: GET
caminho: /api/settings/export
grupo: Configurações
menu: Exportar configurações
---

Exporta configurações em JSON portátil para copiar a outra instância. Parâmetro `keys` opcional (chaves ou grupos separados por vírgula: `contact_columns`, `campaign_prefixes`, `segment_prefixes`, `prefixes`); sem ele, vem o pacote padrão. Só entram chaves permitidas, nunca segredos. Só leitura; não altera nada.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 parâmetro inválido · 422 plugin Patches ausente · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/settings/export?keys=contact_columns,prefixes" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "format": "mautic.settings.v1",
  "instance": "https://SEU-MAUTIC",
  "exportedAt": "2026-11-30T12:00:00+00:00",
  "settings": {"contact_columns": ["email"]},
  "skipped": []
}
:::
