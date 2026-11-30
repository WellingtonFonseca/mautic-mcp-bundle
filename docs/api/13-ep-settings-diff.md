---
id: ep-settings-diff
titulo: Comparar configurações
metodo: POST
caminho: /api/settings/diff
grupo: Configurações
menu: Comparar configurações
---

Compara o pacote de `/api/settings/export` (campo `settings`) com as configurações desta instância, sem gravar nada. `keys` (opcional) limita a chaves ou grupos; lista vazia é recusada. `modes` troca `replace` (padrão) por `merge` (só prefixos). Por chave: `before`, `after` (o que um apply gravaria), `changed`, `diff`, `warnings` e `error`.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 corpo inválido ou `keys` vazio · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/settings/diff" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"settings": {"contact_columns": ["email", "phone"]}, "keys": ["contact_columns"]}'
:::

:::codigo Resposta | 200 OK
{"contact_columns": {"before": ["email"], "after": ["email", "phone"], "changed": true, "diff": {"added": ["phone"], "removed": [], "moved": []}, "warnings": []}}
:::
