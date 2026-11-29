---
id: visao-geral
titulo: Mautic MCP
grupo: Visão geral
---

## 1. O que é o plugin {#o-que-e}

- O Mautic MCP prepara o Mautic para receber **agentes de IA** pelo protocolo MCP.
- Cada instância do Mautic tem **um só endpoint**: `POST /api/mcp`.
- O login é por **OAuth2**. O agente (por exemplo, o AI Agent do n8n) usa as mesmas permissões de um usuário do Mautic.
- As ferramentas (tools) vêm do servidor: o agente pergunta quais existem e chama as que precisa.

:::exemplo
**Agente no n8n**

- Um nó MCP Client por instância, com uma URL e uma credencial OAuth2.
- O agente lista as ferramentas e chama **search_contacts** para achar um contato pelo e-mail.

O agente só vê o que o usuário do OAuth2 tem permissão de ver.
:::

## 2. Como as ferramentas funcionam {#ferramentas}

- Cada ferramenta é uma classe PHP com a etiqueta `mautic_mcp.tool`.
- Outros plugins (Custom Objects, n8n Dispatch, patches) entregam as **suas** ferramentas a este plugin. Eles nunca criam outro `/api/mcp`.
- Sem este plugin, os outros plugins funcionam como antes. Sem os outros, este plugin lista só as suas ferramentas.
- Ferramenta que **escreve ou apaga** declara dicas (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`). Assim o cliente MCP sabe pedir confirmação antes de gravar.
- Ferramentas que gravam começam em simulação (`dryRun`).

## 3. Onde fica no Mautic {#onde-fica}

- **Configurações > Plugins > Mautic MCP**: o bloco do plugin e a janela de configuração.
- A janela tem as abas **Sobre**, **Habilitar/Autenticar** e **Histórico de mudanças**.
- Depois de atualizar o plugin, rode `cache:clear` e `mautic:plugins:reload`, e abra Configurações > Plugins.
- O botão **Ativo** da janela hoje não liga nem desliga nada.
