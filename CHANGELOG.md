# Changelog

Um bloco por dia, do mais novo para o mais antigo. Formato fixo: "## AAAA-MM-DD" e uma linha "- " por mudança (a tela do plugin lê este arquivo).

## 2026-11-19
- Nova rota POST /api/mcp (MCP, JSON-RPC 2.0) com a ferramenta somente leitura search_contacts, que busca contatos por texto ou e-mail exato (um corpo JSON malformado e não vazio recebe 400 do próprio Mautic, antes do plugin; o erro -32700 só sai para corpo vazio)

## 2026-11-18
- A aba Sobre mostra o nome do plugin entre o ícone e o texto
- O plugin aparece em Configurações > Plugins com o próprio ícone e uma janela de configurações com as abas Sobre e Histórico de mudanças
