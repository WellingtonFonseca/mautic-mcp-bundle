---
id: ep-segment-rebuild
titulo: Recalcular um segmento
metodo: POST
caminho: /api/segments/{id}/rebuild
grupo: Segmentos e plugins
menu: Recalcular um segmento
---

Pede o recálculo do segmento agora, o mesmo que `mautic:segments:update --list-id={id}`, sem esperar o cron. O recálculo roda em segundo plano: a resposta 202 vem assim que ele começa. Para acompanhar, veja a data "última construção" do segmento (`GET /api/segments/{id}`).

:::meta
**Login:** OAuth2 · precisa de permissão para editar o segmento
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id numérico do segmento. |

:::meta
**Respostas:** 202 iniciado · 401 sem login · 403 sem permissão de editar · 404 segmento não existe · 409 segmento não publicado (o comando ignora esses) · 500 não foi possível iniciar.
:::

:::codigo Pedido | curl
curl -X POST "https://SEU-MAUTIC/api/segments/12/rebuild" \
  -H "Authorization: Bearer SEU_TOKEN_OAUTH"
:::

:::codigo Resposta | 202 Accepted
{
  "segment": { "id": 12, "name": "Clientes ativos" },
  "status": "dispatched"
}
:::
