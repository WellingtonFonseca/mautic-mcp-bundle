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

### Requisitos

- Mautic 5.0 ou mais novo.
- PHP 8.1 ou mais novo.
- Acesso ao servidor para rodar comandos do Mautic (`bin/console`).
- Um usuário administrador no Mautic.

### Instalar o plugin

1. Baixe o código. Há duas formas:
   - `git clone https://github.com/WellingtonFonseca/mautic-mcp-bundle`
   - ou baixe o **zip** do repositório e descompacte.
2. Coloque a pasta em `docroot/plugins/MauticMcpBundle`.
3. O nome da pasta precisa ser **exatamente** `MauticMcpBundle`. Se vier como `mautic-mcp-bundle`, renomeie.
4. Ajuste o dono dos arquivos para o usuário do servidor web. Exemplo: `chown -R www-data:www-data docroot/plugins/MauticMcpBundle`.
5. Limpe o cache: `php bin/console cache:clear`.
6. Registre o plugin: `php bin/console mautic:plugins:reload`.
7. Abra **Configurações > Plugins**. O bloco **Mautic MCP** deve aparecer.

O plugin não tem dependências extras de Composer. Não é preciso rodar `composer install` dentro da pasta dele.

:::aviso
O bloco só aparece se a **versão** em `Config/config.php` for nova para o Mautic. Se o reload não criar o bloco, aumente a versão, rode `cache:clear` e `mautic:plugins:reload` de novo.
:::

### Ativar

- Clique no bloco **Mautic MCP**.
- A integração já nasce **publicada**. Confira que o botão está em **Sim**.
- Salve.

### Primeiro uso

- Crie um cliente OAuth2 em **Configurações > Credenciais da API**, ou deixe o agente se cadastrar sozinho.
- O passo a passo está em [Login OAuth2](#login).
- O endereço do servidor MCP é `https://seu-mautic.exemplo.com/api/mcp`.
- A API do Mautic precisa estar ligada, com o OAuth2 como método de login.

### Atualizar

1. Troque os arquivos de `docroot/plugins/MauticMcpBundle` pelo código novo (`git pull` ou novo zip).
2. Confira que a **versão** em `Config/config.php` mudou.
3. Rode `php bin/console cache:clear`.
4. Rode `php bin/console mautic:plugins:reload`.
5. Abra **Configurações > Plugins** e confira a versão na aba **Sobre**.

### Desinstalar

1. Em **Configurações > Plugins > Mautic MCP**, ponha **Publicado** em **Não** e salve.
2. Apague a pasta `docroot/plugins/MauticMcpBundle`.
3. Rode `php bin/console cache:clear`.
4. Rode `php bin/console mautic:plugins:reload`.

Os clientes OAuth2 criados continuam no Mautic. Apague-os em **Credenciais da API** se não precisar mais deles.

:::aviso
O ícone do bloco é `Assets/img/mauticmcp.png`, e não `icon.png`. Os dois arquivos devem ser iguais.
:::
