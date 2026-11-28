# Changelog

Um bloco por dia, do mais novo para o mais antigo. Formato fixo: "## AAAA-MM-DD" e uma linha "- " por mudança (a tela do plugin lê este arquivo).

## 2026-11-28
<!-- v0.2.1 -->
- No modal do plugin, na aba Sobre, o título agora mostra o nome e a versão instalada (nome • versão)

## 2026-11-27
- A lista de ferramentas MCP (tools/list) agora informa as anotações de cada ferramenta (somente leitura, destrutiva, idempotente, mundo aberto) para os clientes decidirem quando pedir confirmação; search_contacts é marcada como somente leitura
- Descoberta OAuth2 para clientes MCP: o plugin publica /.well-known/oauth-protected-resource (e /api/mcp), /.well-known/oauth-authorization-server e o 401 de /api/mcp traz o cabeçalho WWW-Authenticate com resource_metadata; os clientes OAuth2 continuam criados à mão no Mautic (sem registro dinâmico) e, com a integração despublicada, as rotas respondem 404

## 2026-11-19
- Nova rota POST /api/mcp (MCP, JSON-RPC 2.0) com a ferramenta somente leitura search_contacts, que busca contatos por texto ou e-mail exato (um corpo JSON malformado e não vazio recebe 400 do próprio Mautic, antes do plugin; o erro -32700 só sai para corpo vazio)

## 2026-11-18
- A aba Sobre mostra o nome do plugin entre o ícone e o texto
- O plugin aparece em Configurações > Plugins com o próprio ícone e uma janela de configurações com as abas Sobre e Histórico de mudanças
