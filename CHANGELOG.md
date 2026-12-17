# Changelog

Um bloco por dia, do mais novo para o mais antigo. Formato fixo: "## AAAA-MM-DD" e uma linha "- " por mudança (a tela do plugin lê este arquivo).

## 2026-12-17
<!-- v0.49.0 -->
- Novas ferramentas MCP segments_create e segments_edit: criam e editam UM segmento (rotas REST POST /api/mcp/segments e PATCH /api/mcp/segments/{id}). Com dryRun (padrão true) só mostram o que mudaria e devolvem uma chave para confirm_action. O segmento criado é sempre público e nunca de central de preferências; o alias não pode ser trocado na edição. Mudar filtro ou publicar um segmento publicado o reconstrói na hora (rebuild, padrão true). Não apagam segmentos nem mexem em contatos.

## 2026-12-15
<!-- v0.47.0 -->
<!-- v0.48.0 -->
- Configurações via MCP: novo grupo unsubscribe (descadastro) em settings_export, settings_apply e settings_diff, com show_contact_preferences (o link de descadastro abre a tela de preferências do contato) e os itens dessa tela (frequência, pausa, canais preferidos, categorias e segmentos). Só sai se pedido pelo nome.
<!-- v0.46.0 -->
- Removidas as receitas (prompts MCP e a ferramenta get_recipe). O servidor não anuncia mais prompts, o que deixa o contexto da IA menor. As ferramentas continuam as mesmas.

## 2026-12-11
<!-- v0.45.0 -->
- Cadastro automático de cliente OAuth (/oauth/mcp/register): URIs de redirecionamento https agora só são aceitas para hosts permitidos pelo operador (padrão: claude.ai, claude.com, chatgpt.com, vscode.dev; ajustável no parâmetro mcp_dcr_redirect_hosts do config/local.php). http em localhost, 127.0.0.1 e [::1] continua liberado. URIs com usuário ou senha são recusadas.
- Cadastro automático de cliente OAuth: além do limite de 20 por hora por IP (IPv6 conta por rede /64), há um limite global de 200 cadastros por hora.

## 2026-12-08
<!-- v0.39.0 -->
<!-- v0.40.0 -->
<!-- v0.41.0 -->
<!-- v0.42.0 -->
<!-- v0.43.0 -->
<!-- v0.44.0 -->
- Cadastro automático de cliente OAuth (/oauth/mcp/register): quem se cadastra de novo enviando o client_id e o client_secret do cliente anterior (mesmo nome e mesmas URIs de redirecionamento) reaproveita esse cliente, em vez de criar um novo a cada sessão. Sem esses dados, continua criando um cliente novo.
- Chaves de confirmação (dryRun): agora valem para o mesmo usuário em qualquer cliente OAuth, não só no cliente que gerou a chave. A lista de confirmações (answerableHere) segue a mesma regra.
- Ferramenta MCP fields_set_description agora aceita campos de Objeto Personalizado (object custom_object + customObject com o alias do objeto), com a nova rota REST PATCH /api/mcp/custom-objects/{customObject}/fields/{alias}/description. Só o texto da descrição é gravado; exige o plugin Custom Objects (senão erro 409) e permissão de ver e editar o objeto (senão 403).
- Campos de objeto personalizado: a janela do campo ganha o campo Descrição, que explica o significado do campo para a IA. É obrigatória ao salvar na janela, em campo novo e em campo existente. No painel, o campo oculto só bloqueia campo novo.
- API REST de objetos personalizados: cada campo aceita a chave description em POST /api/customobjects e em PUT .../definition (campo novo sem descrição dá erro 422) e no corpo de PATCH .../fields/{alias} (sem a chave mantém o texto; vazia apaga). Com dryRun, a descrição só é gravada quando a confirmação é aceita.

## 2026-12-07
<!-- v0.30.0 -->
<!-- v0.31.0 -->
<!-- v0.32.0 -->
<!-- v0.33.0 -->
<!-- v0.34.0 -->
<!-- v0.35.0 -->
<!-- v0.36.0 -->
<!-- v0.37.0 -->
<!-- v0.38.0 -->
- Ferramenta MCP fields_apply_definition e rota REST de aplicar definição: a descrição da definição é copiada para um campo que já existe só se ele estiver sem descrição; se já tem outra, ela é mantida e o campo vai para descriptionKept. Descrição acima de 1000 caracteres em campo existente é recusada (vai para invalid, nada é gravado).
- fields_apply_definition: campo novo sem descrição recusa a aplicação INTEIRA (nada é criado) e lista os campos em missingDescription, a menos que o mapa descriptions {alias: texto} cubra todos. fields_get_definition passa a exportar a descrição de cada campo.
- Nova ferramenta MCP fields_set_description e rota REST PATCH /api/mcp/fields/{object}/{alias}/description (object: contact ou company; vale também para campos fixos): define ou substitui a descrição de UM campo (1 a 1000 caracteres). dryRun true por padrão, mostra from/to e devolve confirmation para confirm_action. Exige lead:fields:full.
- Tela de edição de campos de contato e empresa (inclusive campos fixos): novo campo Descrição, obrigatório, até 1000 caracteres. Explica o significado do campo para a IA.
- API REST de campos (/api/fields/contato ou empresa): GET devolve a chave description; POST e PATCH/PUT recusam descrição vazia ou acima de 1000 caracteres com erro 422. PATCH/PUT sem a chave mantém a descrição gravada; sem nenhuma gravada, dá 422.
- Ferramentas MCP de campos: fields_create e fields_apply_definition exigem description; fields_edit aceita description (obrigatória se o campo ainda não tem); fields_list e fields_get devolvem a descrição.
- Novas ferramentas MCP do glossário de IA: glossary_get (somente leitura; lê os significados dos campos, com filtros e paginação; exige ver campos) e glossary_build (reconstrói o glossário; dryRun é true por padrão e só informa as contagens, com dryRun false grava; exige gerenciar campos). fields_list e fields_get passam a avisar (glossaryHint) que o significado do campo está em glossary_get. Novas receitas glossary e segments-build
- Glossário de IA (sem tela): novas rotas REST GET /api/mcp/glossary (lê os significados dos campos, com filtros e paginação; exige ver campos) e POST /api/mcp/glossary/build (reconstrói; exige gerenciar campos). Novo comando mautic:mcp:glossary:build, com --if-stale para construir só quando estiver desatualizado. A construção é manual. Requer a atualização do banco do plugin.
- Novas ferramentas MCP somente leitura para campos personalizados: fields_list (lista os campos de contato ou empresa, com aviso de coluna ainda não criada), fields_get (um campo pelo alias, com opções e uso em segmento) e fields_types (tipos de campo). Exigem a permissão de ver campos
- Nova rota REST somente leitura GET /api/mcp/fields/types: lista os tipos de campo personalizado (alias, nome traduzido e chaves de properties) e os tipos que usam lista. Exige a permissão de ver campos
- Novas ferramentas MCP somente leitura: fields_usage (lista os segmentos que usam um campo de contato ou empresa; sem a permissão de ver segmentos de outros, devolve só a contagem) e fields_get_definition (exporta a definição dos campos em JSON, com definitionVersion; por padrão todos os não fixos, ou só os aliases pedidos). Exigem a permissão de ver campos
- Novas rotas REST somente leitura GET /api/mcp/fields/{object}/{alias}/usage e GET /api/mcp/fields/{object}/definition (object: contact ou company; na definição, ?aliases=a,b exporta só esses). Exigem a permissão de ver campos
- Novas ferramentas MCP de escrita só de adição para campos personalizados: fields_apply_definition (cria os campos de uma definição exportada por fields_get_definition que ainda não existem) e fields_create (cria um campo). Nunca alteram, reordenam nem apagam um campo existente; alias já usado, reservado ou malformado é recusado, nunca renomeado; campo cuja coluna ainda será criada em segundo plano vem em columnPending. dryRun é true por padrão e devolve um bloco confirmation para confirm_action. Exigem a permissão de editar campos
- Novas rotas REST POST /api/mcp/fields/{object}/definition/apply e POST /api/mcp/fields/{object}/create (object: contact ou company; dryRun true por padrão, com bloco confirmation). Exigem a permissão de editar campos
- Novas ferramentas MCP fields_edit (edita um campo existente: nome, grupo, valor padrão, obrigatório, visível, listável, atualizável publicamente, identificador único, publicado, limite de caracteres e lista de opções) e fields_reorder (muda a ordem de exibição dos campos listados). Nunca mudam alias nem tipo, nem apagam campo ou valor; campo fixo só aceita nome e visível; remover opção de lista que algum contato ainda usa é sempre recusado, e limite de caracteres abaixo do maior valor gravado também. O relatório traz affectedRows e warnings. dryRun é true por padrão e devolve um bloco confirmation para confirm_action. Exigem a permissão de editar campos
- Novas rotas REST PATCH /api/mcp/fields/{object}/{alias} e POST /api/mcp/fields/{object}/reorder (object: contact ou company; dryRun true por padrão, com bloco confirmation). Exigem a permissão de editar campos
- Nova ferramenta MCP fields_delete e rota REST DELETE /api/mcp/fields/{object}/{alias}: apaga UM campo personalizado e a coluna dele no banco, com todos os valores gravados (irreversível). Sempre recusa, sem exceção: campo usado em filtro de segmento, campo fixo, identificador único, coluna ainda não criada e campo em edição por outro usuário. O relatório traz deletable, blockedBy e rowsWithValue. dryRun é true por padrão e devolve um bloco confirmation para confirm_action; com dryRun false é preciso confirmAlias igual ao alias. Exigem a permissão de editar campos

## 2026-12-02
<!-- v0.27.0 -->
<!-- v0.28.0 -->
<!-- v0.29.0 -->
- Livro de receitas: nova receita confirm-simulation ensina a IA a mostrar a simulação com a chave de confirmação, esperar o sim ou não do usuário e chamar confirm_action. As receitas que gravam (clonar papéis, clonar usuários, editar papel, replicar configurações) agora apontam para ela em vez de repetir dryRun false
- Chave de confirmação no dryRun: as ferramentas MCP que gravam (papéis, usuários, configurações) e as rotas REST de gravação agora devolvem, no relatório de simulação, um bloco confirmation com uma chave (UUID) válida por 7 dias. A nova ferramenta confirm_action (key e decision sim ou não) aplica a simulação ou a descarta. Se os dados mudaram desde a simulação, nada é gravado e vem um novo relatório com nova chave. Chamar com dryRun false continua gravando direto. Pela API REST: GET e POST /api/confirmations/{key}
- Novas ferramentas MCP só leitura, só para administrador: campaigns_prefixes_get (prefixos de campanhas) e segments_prefixes_get (prefixos de segmentos). Mesmos dados de settings_prefixes_get com o tipo fixo, para a IA encontrar os prefixos de cada um sem argumentos

## 2026-12-01
<!-- v0.25.0 -->
- No formulário de credencial OAuth2 em Configurações > Credenciais de API, um aviso mostra a URL exata do Access Token e do endpoint MCP desta instância, com o tipo de concessão (Client Credentials) e um botão Copiar em cada URL

## 2026-11-30
<!-- v0.17.0 -->
<!-- v0.18.0 -->
<!-- v0.19.0 -->
<!-- v0.20.0 -->
<!-- v0.21.0 -->
<!-- v0.22.0 -->
<!-- v0.23.0 -->
<!-- v0.24.0 -->
- As ferramentas MCP de configurações (settings_export, settings_diff e settings_apply) agora também copiam valores únicos entre instâncias, só quando pedidos pelo nome: remetente (mailer_from_name, mailer_from_email, mailer_reply_to_email), idioma, fuso e formatos de data (locale, default_timezone, date_format_full, date_format_short, date_format_dateonly, date_format_timeonly), importação e exportação (contact_export_in_background, background_import_if_more_rows_than, parallel_import_limit) e patches_segment_filters_ui (exige o plugin Patches). Valor inválido na instância de destino vira erro naquela chave
- Novas ferramentas MCP de configurações, só leitura e só para administrador: settings_contact_columns_get (colunas da tela de contatos), settings_prefixes_get (prefixos de campanhas e segmentos) e settings_export (JSON portátil para copiar as configurações a outra instância). Rotas novas: GET /api/settings/contact-columns, /api/settings/prefixes e /api/settings/export
- Novas ferramentas MCP para replicar configurações entre instâncias, só para administrador: settings_diff (compara o pacote de settings_export com esta instância, sem gravar) e settings_apply (iguala esta instância à de referência; simulação por padrão, grava com dryRun false; uma lista keys vazia é recusada). Rotas novas: POST /api/settings/diff e /api/settings/apply
- Novas ferramentas MCP que gravam configurações, só para administrador: settings_contact_columns_set (colunas da tela de contatos; alias inexistente é pulado e avisado, ou nada é salvo com strict) e settings_prefixes_set (prefixos de campanhas e segmentos; substitui a lista ou só acrescenta com merge). Por padrão rodam em simulação (dryRun) e só gravam com dryRun false; a resposta mostra antes, depois, diferenças e avisos. Rotas novas: POST /api/settings/contact-columns e /api/settings/prefixes
- As ferramentas MCP agora cumprem o modo estrito do OpenAI no n8n (corrige o erro "required must include declared property" em access_diff e outras): todo campo aparece como obrigatório, o opcional aceita null, e objetos livres (como as permissões de um perfil) passam a ser uma string com JSON
- As ferramentas MCP agora publicam esquemas de entrada aceitos pelo OpenAI no n8n (corrige o erro "schema must specify a type" em access_diff e outras ferramentas de acesso)
- Novas rotas da API: POST /api/segments/{id}/rebuild (recalcula um segmento agora) e GET /api/plugins-installed (lista os plugins e a versão do Mautic), vindas do plugin Patches; só ficam ativas quando o Patches não as tem mais
- O site de documentação do projeto agora mostra o Changelog no fim da página, igual à aba Changelog do plugin
<!-- v0.14.2 -->
<!-- v0.14.3 -->
<!-- v0.14.4 -->
<!-- v0.14.5 -->
<!-- v0.15.0 -->
<!-- v0.16.0 -->
- Novas ferramentas MCP de consulta de campanhas (somente leitura): campaigns_list, campaign_get, campaign_stats, campaign_contacts, contact_campaigns e contact_campaign_events
- Novos atalhos MCP: campaign_health (como a campanha está rodando e quais eventos pedem atenção) e contact_journey (segmentos, campanhas e últimos eventos de um contato)
- Nova rota REST de campanhas: GET /api/campaigns/{id}/stats
- Novas receitas: campaign-health (verificar uma campanha) e segments-audit (auditar segmentos vazios ou sem uso)
- Novas ferramentas MCP de consulta de segmentos (somente leitura): segments_list, segment_get, segment_stats, segment_usage, segment_contacts e contact_segments
- Novas rotas REST de segmentos: GET /api/segments/list/overview, /api/segments/{id}/stats, /api/segments/{id}/usage e /api/segments/{id}/contacts
- Documentação: o exemplo "Buscar um contato" agora fica no grupo MCP, acima da API, e a nova seção Receitas traz exemplos prontos de uso
- Nova seção na documentação da API: as 9 rotas REST /api/access (permissões, papéis e usuários: ler definições, aplicar, apagar, ativar ou desativar e enviar troca de senha), com parâmetros e exemplos de resposta

## 2026-11-29
<!-- v0.7.0 -->
<!-- v0.8.0 -->
<!-- v0.9.0 -->
<!-- v0.10.0 -->
<!-- v0.10.1 -->
<!-- v0.11.0 -->
<!-- v0.12.0 -->
<!-- v0.13.0 -->
<!-- v0.14.0 -->
<!-- v0.14.1 -->
- Cadastro automático de clientes OAuth2 (RFC 7591) em /oauth/mcp/register, anunciado na ficha do servidor de login (registration_endpoint). Limite de 20 cadastros por hora por IP. Clientes cadastrados assim só usam login de usuário (nunca acesso de máquina) e o PKCE S256 é obrigatório para eles
- Quando o token enviado é inválido ou expirou, o 401 de /api/mcp agora informa error="invalid_token" para o cliente renovar o login; a ficha também anuncia o envio do token pelo cabeçalho e o método de autenticação client_secret_basic
- Login OAuth2 do MCP agora aceita PKCE S256 e anuncia isso na ficha do servidor de login. Código pedido com code_challenge plain é recusado; credenciais feitas à mão (como a do n8n), sem PKCE, continuam funcionando
- Novas receitas MCP para a IA seguir (cookbook_recipes e prompts): access-clone-roles, access-clone-users, access-audit-permissions e access-edit-role-safely. Clonam papéis e usuários de uma instância modelo para outra, auditam permissões e editam um papel com segurança
- As ferramentas MCP de acessos agora funcionam só com o plugin MCP: as rotas /api/access/* passaram do plugin Patches para cá, e o Patches não é mais necessário
- Novas ferramentas MCP de escrita de papéis (exigem administrador; funcionam sem o plugin Patches): access_role_apply_definition e access_roles_apply_all deixam papéis iguais ao de uma instância modelo, access_diff compara papéis sem gravar, e access_role_create, access_role_update e access_role_delete criam, editam e apagam papéis. Por padrão tudo roda em simulação (dryRun); para gravar, envie dryRun false. Apagar exige confirmar o nome do papel
- Novas ferramentas MCP de escrita de usuários (exigem administrador; funcionam sem o plugin Patches): access_users_apply aplica usuários de uma instância modelo mantendo a mesma senha, e access_user_create, access_user_update, access_user_set_active, access_user_delete e access_user_send_password_reset criam, editam, ativam ou desativam, apagam e enviam troca de senha. Por padrão tudo roda em simulação (dryRun); para gravar, envie dryRun false. Apagar exige confirmar o username. Criar exige a senha (passwordHash) ou sendReset true

## 2026-11-28
<!-- v0.2.1 -->
<!-- v0.3.0 -->
<!-- v0.4.0 -->
<!-- v0.4.1 -->
<!-- v0.5.0 -->
<!-- v0.5.1 -->
<!-- v0.6.0 -->
- Campo de objeto personalizado: depois de salvar com erro (por exemplo, sem a Descrição), o botão Cancelar da janela do campo volta a fechar a janela, em vez de mostrar "Não foi possível processar sua solicitação".
- No modal do plugin, na aba Sobre, o título agora mostra o nome e a versão instalada (nome • versão)
- Nova ferramenta MCP somente leitura list_installed_plugins: lista os plugins instalados nesta instância com a versão de cada um (nome, bundle, versão, arquivos ausentes, publicado) e a versão do Mautic, para achar instâncias com plugin desatualizado; exige a permissão de gerenciar plugins
- Novas ferramentas MCP de leitura de acessos: papéis, permissões e usuários (listar, ver, verificar permissão); também exportam papéis e usuários, sem precisar do plugin Patches (a exportação de usuários é só para administrador)

## 2026-11-27
- A lista de ferramentas MCP (tools/list) agora informa as anotações de cada ferramenta (somente leitura, destrutiva, idempotente, mundo aberto) para os clientes decidirem quando pedir confirmação; search_contacts é marcada como somente leitura
- Descoberta OAuth2 para clientes MCP: o plugin publica /.well-known/oauth-protected-resource (e /api/mcp), /.well-known/oauth-authorization-server e o 401 de /api/mcp traz o cabeçalho WWW-Authenticate com resource_metadata; os clientes OAuth2 continuam criados à mão no Mautic (sem registro dinâmico) e, com a integração despublicada, as rotas respondem 404

## 2026-11-19
- Nova rota POST /api/mcp (MCP, JSON-RPC 2.0) com a ferramenta somente leitura search_contacts, que busca contatos por texto ou e-mail exato (um corpo JSON malformado e não vazio recebe 400 do próprio Mautic, antes do plugin; o erro -32700 só sai para corpo vazio)

## 2026-11-18
- A aba Sobre mostra o nome do plugin entre o ícone e o texto
- O plugin aparece em Configurações > Plugins com o próprio ícone e uma janela de configurações com as abas Sobre e Histórico de mudanças
