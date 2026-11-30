---
id: ep-settings-apply
titulo: Aplicar configurações
metodo: POST
caminho: /api/settings/apply
grupo: Configurações
menu: Aplicar configurações
---

Grava nesta instância as configurações de um pacote de `/api/settings/export`, igualando-as à instância de referência. Mesmos campos de `/api/settings/diff`, mais `source` (nome da instância de referência) e `dryRun`, true por padrão: só simula. Com `dryRun` false há uma gravação do arquivo de configuração e uma atualização do cache. `strict` true: qualquer problema não grava nada.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 corpo inválido ou `keys` vazio · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/settings/apply" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"settings": {"contact_columns": ["email", "phone"]}, "keys": ["contact_columns"], "source": "https://REFERENCIA", "dryRun": false}'
:::

:::codigo Resposta | 200 OK
{"contact_columns": {"before": ["email"], "after": ["email", "phone"], "changed": true, "diff": {"added": ["phone"], "removed": [], "moved": []}, "warnings": []}}
:::
