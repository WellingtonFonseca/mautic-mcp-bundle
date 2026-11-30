---
id: ep-settings-contact-columns-set-set
titulo: Gravar colunas dos contatos
metodo: POST
caminho: /api/settings/contact-columns-set
grupo: Configurações
menu: Gravar colunas dos contatos
---

Define as colunas da lista de contatos, na ordem. `columns` substitui a lista salva. Alias que não é campo desta instância é pulado e avisado em `warnings`; com `strict` true nada é salvo. `dryRun` é true por padrão: só simula. Envie `dryRun` false para gravar.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 corpo inválido · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/settings/contact-columns" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H "Content-Type: application/json" \
  -d '{"columns": ["email", "firstname"], "dryRun": false}'
:::

:::codigo Resposta | 200 OK
{
  "before": ["email"],
  "after": ["email", "firstname"],
  "diff": {"added": ["firstname"], "removed": [], "moved": []},
  "warnings": [],
  "saved": true
}
:::
