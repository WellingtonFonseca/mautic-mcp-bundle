---
id: oauth2
titulo: Login OAuth2
grupo: Uso
---

## 4. Como o agente faz login {#login}

- O firewall `api` do Mautic já cobre `^/api`: a rota `/api/mcp` exige o token **Bearer** sem código extra.
- Sem token, a resposta é **401** com o cabeçalho `WWW-Authenticate: Bearer resource_metadata="..."`. Só a rota `/api/mcp` recebe esse cabeçalho.
- Os clientes OAuth2 são criados **à mão** no Mautic. Não existe registro dinâmico de cliente.

## 5. Rotas públicas de descoberta {#descoberta}

| Rota | Para que serve |
|---|---|
| `/.well-known/oauth-protected-resource` | Descreve o recurso `/api/mcp` (RFC 9728). Existe também `.../api/mcp` |
| `/.well-known/oauth-authorization-server` | Descreve o servidor de login (RFC 8414) |

- Elas apontam para `/oauth/v2/authorize` e `/oauth/v2/token` do próprio Mautic. As URLs vêm de `site_url`.
- Com a integração **despublicada**, as duas rotas devolvem 404 e o cabeçalho não é enviado.
- O campo `code_challenge_methods_supported` fica de fora de propósito: o OAuth2 do Mautic não confere PKCE.

:::aviso
Nenhum segredo aparece nesses documentos. Guarde o client id e o secret só na credencial do n8n.
:::
