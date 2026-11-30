---
id: ep-settings-contact-columns
titulo: Ler colunas dos contatos
metodo: GET
caminho: /api/settings/contact-columns
grupo: Configurações
menu: Ler colunas dos contatos
---

Mostra as colunas da lista de contatos, na ordem. `known` é falso quando o alias não é um campo desta instância; `available` lista os aliases aceitos. Só leitura; não altera nada.

:::meta
**Login:** OAuth2 · só administrador
:::

:::meta
**Respostas:** 200 · 400 parâmetro inválido · 401 sem login · 403 não é administrador.
:::

:::codigo Pedido | curl
curl "https://SEU-MAUTIC/api/settings/contact-columns" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 200 OK
{
  "columns": [{"alias": "email", "label": "Email", "known": true}],
  "available": [{"alias": "email", "label": "Email"}]
}
:::
