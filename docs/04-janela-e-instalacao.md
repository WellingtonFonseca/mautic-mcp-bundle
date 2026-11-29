---
id: instalacao
titulo: Janela de configuração e instalação
grupo: Administração
---

## 8. A janela de configuração {#janela}

- A aba **Sobre** mostra o ícone, o nome do plugin e um texto curto (pt-BR e en-US).
- A aba **Histórico de mudanças** lê o `CHANGELOG.md` do plugin, um bloco por dia, do mais novo ao mais antigo.
- A janela tem 780px de largura. Só esta janela fica mais larga.

## 9. Instalação {#instalar}

- O diretório do plugin precisa se chamar `MauticMcpBundle`, dentro de `docroot/plugins`.
- O bloco do plugin só aparece depois de **mudar a versão** em `Config/config.php`, rodar `cache:clear` e `mautic:plugins:reload`, e abrir Configurações > Plugins.
- Sem mudar a versão, o reload não cria a integração e não há bloco.

:::aviso
O ícone do bloco é `Assets/img/mauticmcp.png`, e não `icon.png`. Os dois arquivos devem ser iguais.
:::
