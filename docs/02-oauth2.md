---
id: oauth2
titulo: Login OAuth2
grupo: Uso
---

## 4. Como o agente faz login {#login}

- O firewall `api` do Mautic já cobre `^/api`: a rota `/api/mcp` exige o token **Bearer** sem código extra.
- Sem token, a resposta é **401** com o cabeçalho `WWW-Authenticate: Bearer resource_metadata="..."`. Só a rota `/api/mcp` recebe esse cabeçalho.
- Com token inválido ou expirado, o cabeçalho também traz `error="invalid_token"`, para o cliente renovar o login.
- Os clientes OAuth2 podem ser criados **à mão** no Mautic ou se cadastrar sozinhos em `/oauth/mcp/register` (RFC 7591, sempre ligado enquanto a integração está publicada; limite de 20 cadastros por hora por IP).
- Clientes cadastrados sozinhos só usam login de usuário (nunca acesso de máquina) e o PKCE S256 é obrigatório para eles.

## 5. Rotas públicas de descoberta {#descoberta}

| Rota | Para que serve |
|---|---|
| `/.well-known/oauth-protected-resource` | Descreve o recurso `/api/mcp` (RFC 9728). Existe também `.../api/mcp` |
| `/.well-known/oauth-authorization-server` | Descreve o servidor de login (RFC 8414), com o `registration_endpoint` |
| `/oauth/mcp/register` | Cadastro automático de cliente (RFC 7591, POST com JSON) |

- Elas apontam para `/oauth/v2/authorize` e `/oauth/v2/token` do próprio Mautic. As URLs vêm de `site_url`.
- Com a integração **despublicada**, as duas rotas devolvem 404 e o cabeçalho não é enviado.
- O campo `code_challenge_methods_supported` anuncia `S256`. O plugin confere o PKCE (só S256; `plain` é recusado). Código pedido sem `code_challenge` continua valendo para credenciais feitas à mão (como a do n8n), mas não para clientes cadastrados sozinhos.

:::aviso
Nenhum segredo aparece nesses documentos. Guarde o client id e o secret só na credencial do n8n.
:::
