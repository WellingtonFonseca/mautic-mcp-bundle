---
id: ep-confirmations
titulo: Confirmar uma simulação (dryRun)
metodo: POST
caminho: /api/confirmations/{key}
grupo: Confirmações
menu: Confirmar uma simulação
---

As rotas de gravação (`/api/access/roles/apply`, `/api/access/users/apply`, `/api/settings/contact-columns`, `/api/settings/prefixes`, `/api/settings/apply`, `/api/mcp/fields/{object}/definition/apply`, `/api/mcp/fields/{object}/create`, `/api/mcp/fields/{object}/{alias}`, `/api/mcp/fields/{object}/reorder`) devolvem, na simulação (`dryRun` true), um bloco `confirmation` com `key` (UUID), `expiresAt` e `howTo`. A chave vale 7 dias. `POST` com `decision` `sim` aplica; `não` descarta. `GET` mostra a ferramenta e os argumentos guardados (senhas e tokens saem como `***`). Se os dados mudaram desde a simulação, `sim` não grava: devolve um novo relatório com nova chave. Enviar `dryRun` false direto continua gravando sem chave.

:::meta
**Login:** OAuth2 · só vale a chave do mesmo usuário e cliente
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| key | caminho | sim | Chave do bloco `confirmation`. |
| decision | corpo (só POST) | sim | `sim`/`yes` aplica; `não`/`no` descarta. |

:::meta
**Respostas:** 200 · 401 sem login · 404 chave inexistente, vencida ou de outro usuário (a mesma resposta nos três casos).
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/confirmations/CHAVE" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  -H 'Content-Type: application/json' \
  -d '{"decision":"sim"}'
:::
