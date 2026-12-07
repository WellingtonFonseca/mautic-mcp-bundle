---
id: ferramentas
titulo: Ferramentas do plugin
grupo: Ferramentas
---

## 6. Ferramentas deste plugin {#lista}

| Ferramenta | O que faz | Escreve? |
|---|---|---|
| `search_contacts` | Busca contatos por texto livre (`query`) ou e-mail exato (`email`). Devolve até `limit` contatos (1 a 50, padrão 10), do mais ativo ao menos | Não |
| `list_installed_plugins` | Lista os plugins instalados na instância, com a versão, e a versão do núcleo do Mautic. Exige a permissão `plugin:plugins:manage` | Não |
| `cookbook_recipes` | Lista as receitas (passo a passo para agentes) ou devolve o texto de uma, com `name` | Não |
| `access_roles_list` | Lista os papéis (id, nome, descrição, admin), com filtro `search` pelo nome. Exige `user:roles:view` | Não |
| `access_role_get` | Mostra um papel por `id` ou `name`, com a matriz de permissões. Exige `user:roles:view` | Não |
| `access_roles_lookup` | Lista curta de papéis (id e nome) para escolher um papel. Exige `user:users:create` ou `user:users:edit` | Não |
| `access_users_list` | Lista os usuários, com filtros `search`, `roleName` e `active`. Nunca devolve senha. Exige `user:users:view` | Não |
| `access_user_get` | Mostra um usuário por `id` ou `username`. Nunca devolve senha, hash, token ou chave de API. Exige `user:users:view` | Não |
| `access_user_self` | Mostra o usuário desta conexão. Não exige permissão extra | Não |
| `access_user_check_permission` | Diz se um usuário tem cada permissão da lista `permissions` (`bundle:level:nome`). Outro usuário exige `user:users:view` | Não |
| `access_permissions_catalog` | Catálogo das permissões aceitas em um papel. Exige `user:roles:view` | Não |
| `access_role_get_definition` | Exporta um papel (`name`) como definição portátil. Exige `user:roles:view` | Não |
| `access_roles_export` | Exporta todos os papéis em um JSON portátil. Exige `user:roles:view` | Não |
| `segments_list` | Lista os segmentos (id, nome, alias, publicado, global, `filterCount`, `contactCount`), por nome. Filtros `search`, `publishedOnly`, `start`, `limit` (1 a 100, padrão 20). `contactCount` é a contagem em cache. Exige `lead:lists:viewown` ou `viewother` | Não |
| `segment_get` | Mostra um segmento (`id`) com os filtros em forma compacta. Exige `lead:lists:viewown` ou `viewother` | Não |
| `segment_stats` | Crescimento do segmento por dia: adicionados, removidos e total. `dateFrom` e `dateTo` (AAAA-MM-DD; padrão últimos 30 dias; no máximo 366 dias). Exige `lead:lists:viewown` ou `viewother` | Não |
| `segment_usage` | Onde o segmento é usado: campanhas, outros segmentos e e-mails, e `canDelete` (falso se outro segmento filtra por ele). Não apaga nada. Só lista o que você pode ver | Não |
| `segment_contacts` | Contatos do segmento: só id, e-mail e nome, com o total. `manual`: `any` (padrão), `added` ou `removed`; `start`, `limit`. Exige permissão de ver segmentos e contatos | Não |
| `contact_segments` | Segmentos de um contato (id, nome, alias). Exige `lead:leads:viewown` ou `viewother` | Não |
| `campaigns_list` | Lista as campanhas (id, nome, publicada, categoria, datas e número de contatos atuais), por nome. Filtros `search`, `publishedOnly`, `start`, `limit` (1 a 100, padrão 20). Exige `campaign:campaigns:viewown` ou `viewother` | Não |
| `campaign_get` | Mostra uma campanha (`id`): segmentos e formulários que a alimentam e os eventos em forma compacta. Exige `campaign:campaigns:viewown` ou `viewother` | Não |
| `campaign_stats` | Como a campanha roda: contatos ativos e removidos e, por evento, disparados, caminho "não", falhas, agendados e atrasados. `dateFrom` e `dateTo` (AAAA-MM-DD; padrão últimos 30 dias; no máximo 366 dias) | Não |
| `settings_contact_columns_get` | Colunas da lista de contatos, na ordem (`columns` com `alias`, `label`, `known`) e `available` com todos os aliases aceitos. Só leitura; só administrador | Não |
| `settings_prefixes_get` | Prefixos registrados de campanhas e segmentos, com `usage` e `unregisteredInUse`. `kind`: `campaign` ou `segment` (padrão: ambos). Só leitura; só administrador; exige o plugin Patches | Não |
| `campaigns_prefixes_get` | Atalho de `settings_prefixes_get` com `kind=campaign` fixo: prefixos de campanhas, com `usage` e `unregisteredInUse`. Sem argumentos. Só leitura; só administrador; exige o plugin Patches | Não |
| `segments_prefixes_get` | Atalho de `settings_prefixes_get` com `kind=segment` fixo: prefixos de segmentos, com `usage` e `unregisteredInUse`. Sem argumentos. Só leitura; só administrador; exige o plugin Patches | Não |
| `fields_list` | Lista os campos personalizados de contato ou empresa (`object`), na ordem dos campos: id, nome, alias, tipo, grupo, publicado, obrigatório, fixo, `columnPending` e outros. `columnPending` true: a coluna do campo ainda não foi criada no banco, não trate o campo como pronto. Filtros `search` (parte do nome ou alias) e `publishedOnly`. Só leitura. Exige `lead:fields:view` | Não |
| `fields_get` | Devolve um campo personalizado de contato ou empresa pelo `alias` (`object`): os dados de `fields_list` mais `defaultValue`, `properties` (por exemplo as opções de um select) e `usedInSegment` (true quando um filtro de segmento usa o campo). Só leitura. Exige `lead:fields:view` | Não |
| `fields_types` | Lista os tipos de campo personalizado deste Mautic: alias, nome e chaves de `properties` de cada tipo, e `listTypes`, os tipos cujos valores vêm de uma lista. Sem argumentos. Só leitura. Exige `lead:fields:view` | Não |
| `fields_usage` | Lista os segmentos cujos filtros usam um campo personalizado de contato ou empresa (`object`, `alias`): `usedInSegment`, `segmentCount` e `segments` (id e nome). Sem a permissão `lead:lists:viewother` só a contagem vem e `segmentsHidden` é verdadeiro. Só leitura. Exige `lead:fields:view` | Não |
| `fields_get_definition` | Exporta a definição dos campos personalizados de contato ou empresa (`object`) em JSON: `definitionVersion` (hash do conteúdo) e `fields`. Padrão: todos os campos não fixos; `aliases` exporta só os pedidos (fixos permitidos). Só leitura; nada é aplicado. Exige `lead:fields:view` | Não |
| `fields_apply_definition` | Cria os campos de uma definição (`definition`, exportada por `fields_get_definition`, até 100 campos) que ainda não existem no contato ou empresa (`object`). `descriptions` (mapa `{alias: texto}`, opcional) completa a descrição de campos novos; campo novo sem descrição recusa a aplicação inteira. Em campo existente a descrição só é copiada se ele não tiver nenhuma (senão fica `descriptionKept`). Só adição: nunca altera, reordena nem apaga campo existente. Relatório: `created`, `unchanged`, `typeMismatches` (alias existe com outro tipo), `aliasCollisions` (alias em uso, reservado ou malformado: recusado, nunca renomeado), `descriptionCopied`, `descriptionKept`, `missingDescription`, `invalid`, `columnPending` (coluna criada depois em segundo plano: campo ainda não usável), `limitHit` e `notApplied`. `dryRun` é true por padrão e devolve `confirmation` para `confirm_action`. Exige `lead:fields:full` | Sim |
| `fields_create` | Cria um campo (`object`, `alias`, `label`, `type`, `description` (obrigatória, até 1000 caracteres) e opcionais como `group`, `isPublished`, `isRequired`, `defaultValue`, `properties`). Mesmo relatório e mesmas regras de `fields_apply_definition`; `order` é ignorado (o campo vai para o fim). `dryRun` é true por padrão. Exige `lead:fields:full` | Sim |
| `fields_edit` | Edita UM campo existente (`object`, `alias`, `changes` com só o que muda): `label`, `description` (obrigatória se o campo ainda não tem; também em campo fixo), `group`, `defaultValue`, `required`, `visible`, `listable`, `publiclyUpdatable`, `unique`, `published`, `charLengthLimit` (1 a 191) e `options` (a lista COMPLETA nova, em select, multiselect e lookup). Nunca muda `alias` nem tipo, nem apaga campo ou valor. Campo fixo só aceita `label` e `visible`. Recusado sempre, sem exceção: remover opção que algum contato ainda tem gravada (ou quando a checagem não termina) e `charLengthLimit` abaixo do maior valor gravado. Relatório: `changes` (de/para), `unchanged`, `affectedRows` (null quando não foi contado, "unknown" quando a contagem passou de 100000 linhas ou estourou o tempo) e `warnings` (ex.: mudar `unique` afeta deduplicação e mesclagem de contatos). `dryRun` é true por padrão e devolve `confirmation` para `confirm_action`. Exige `lead:fields:full` | Sim |
| `fields_set_description` | Define ou substitui a descrição de UM campo existente (`object`, `alias`, `description` de 1 a 1000 caracteres; campos fixos também). `dryRun` é true por padrão: mostra `from` e `to` e devolve `confirmation` para `confirm_action`. Exige `lead:fields:full` | Sim |
| `fields_reorder` | Muda a ordem de exibição de campos existentes (`object`, `aliases` na ordem desejada, mínimo 2, sem repetir): os campos listados trocam entre si as posições que já ocupam; os não listados não se mexem. Só a ordem muda. Relatório: `order` (`from`/`to`) e `unchanged`. `dryRun` é true por padrão e devolve `confirmation`. Exige `lead:fields:full` | Sim |
| `fields_delete` | Apaga UM campo personalizado (`object`, `alias`) e a coluna dele no banco, com TODOS os valores gravados: não dá para desfazer. Recusado sempre, sem exceção (`blockedBy`, com `code`): `used_in_segment` (um filtro de segmento usa o campo; tire-o dos segmentos antes, veja `fields_usage`), `fixed`, `unique_identifier` (remova `unique` com `fields_edit` antes), `column_pending` e `locked` (outro usuário edita o campo). Relatório: `deletable`, `blockedBy`, `rowsWithValue` (linhas com valor; null se a coluna ainda não existe; "unknown" quando a contagem passou de 100000 linhas ou estourou o tempo) e `warnings`. `dryRun` é true por padrão: nada é apagado e vem `confirmation` para `confirm_action`. Com `dryRun` false apaga direto e `confirmAlias` deve ser igual a `alias`. Exige `lead:fields:full` | Sim |
| `glossary_get` | Lê o glossário de IA: o significado de cada campo (contato, empresa, objeto personalizado) e termo de negócio. Filtros: `search`, `object`, `customObject`, `missingOnly`, `limit` (padrão 50, máximo 200) e `offset`. Cada entrada traz `meaning`, `values`, `synonyms` e `missing` (true: o campo ainda não tem descrição; a IA deve perguntar, não adivinhar). Devolve sempre `builtAt`, `stale`, `staleSince` e `missingCount`. Só leitura. Exige `lead:fields:view` | Não |
| `glossary_build` | Reconstrói o glossário a partir das descrições dos campos e dos termos livres. Grava só as tabelas derivadas do glossário e é idempotente. `dryRun` é true por padrão: só informa `entryCount`, `missingCount`, `fieldCount` e `termCount`, sem gravar; com `dryRun` false reconstrói. Chame quando `glossary_get` mostrar `stale` true ou `builtAt` nulo. Exige `lead:fields:full` | Sim |
| `settings_export` | Exporta configurações em JSON portátil para copiar a outra instância. `keys`: chaves ou grupos (`contact_columns`, `campaign_prefixes`, `segment_prefixes`, `prefixes`) e valores únicos: `sender` (remetente e reply-to), `locale_time` (idioma, fuso e formatos de data), `import_export` e `patches_flags`, ou uma chave sozinha; esses grupos só saem se pedidos pelo nome; sem `keys`, o pacote padrão. Só leitura; só administrador | Não |
| `settings_contact_columns_set` | Grava as colunas da lista de contatos (`columns`, lista completa que substitui a salva). Alias que não é campo desta instância é pulado e avisado em `warnings`; com `strict` true nada é salvo. `dryRun` é true por padrão: não salva e devolve `before`, `after`, `diff` e `warnings`. Só administrador | Sim |
| `settings_prefixes_set` | Grava os prefixos de campanhas ou segmentos (`kind`, `prefixes`). `mode`: `replace` (padrão, a lista fica igual à enviada; prefixo removido ainda em uso é avisado) ou `merge` (só acrescenta). `dryRun` é true por padrão. Só administrador; exige o plugin Patches | Sim |
| `settings_diff` | Compara o pacote de `settings_export` (campo `settings`) com as configurações desta instância, chave a chave: `before`, `after`, `changed`, `diff`, `warnings`, `error`. `keys` limita a comparação (vazio é recusado); `modes` troca `replace` por `merge` (só prefixos); `strict` falha tudo se algo estiver errado. Só leitura; só administrador | Não |
| `settings_apply` | Grava nesta instância as configurações de um pacote de `settings_export`, igualando-as à instância de referência. Mesmos campos de `settings_diff` mais `source`. `dryRun` é true por padrão; com `strict` qualquer problema não grava nada. Uma gravação do arquivo de configuração e uma atualização do cache. Só administrador | Sim |
| `campaign_contacts` | Contatos atuais da campanha: só id, e-mail e nome, com o total. `start`, `limit`. Exige permissão de ver campanhas e de ver contatos | Não |
| `contact_campaigns` | Campanhas em que um contato está ou esteve (id, nome, publicada, data, adicionado ou removido à mão). Exige `lead:leads:viewown` ou `viewother` | Não |
| `contact_campaign_events` | Eventos de campanha de um contato, do mais novo ao mais antigo, com agendados. `campaignId` opcional; `start`, `limit`. Exige permissão de ver contatos e campanhas | Não |
| `campaign_health` | Atalho: a campanha (`campaign_get`) e os números (`campaign_stats`) numa resposta, mais `attention` com os eventos que falharam ou estão atrasados | Não |
| `contact_journey` | Atalho: segmentos, campanhas e últimos eventos de campanha de um contato (`limit`, padrão 20, máximo 100) | Não |
| `access_users_export` | Exporta os usuários (com o hash da senha, para o clone manter a senha). Só administrador | Não |
| `access_diff` | Compara papéis (`definitions`, vindos de outra instância) com os desta, sem gravar. Só administrador | Não |
| `access_role_apply_definition` | Deixa um papel igual à `definition` (`mode` replace ou merge; `strict`; `source` para o registro). Só administrador. Padrão `dryRun` true (só mostra); envie `dryRun` false para gravar | Sim |
| `access_roles_apply_all` | Igual a `access_role_apply_definition`, para vários papéis (`definitions`) de uma vez | Sim |
| `access_role_create` | Cria um papel (`name`, `description`, `isAdmin`, `permissions`). Só administrador. Padrão `dryRun` true | Sim |
| `access_role_update` | Edita um papel (`name`; `description`, `isAdmin`, `permissions` opcionais; `permissions` troca a matriz inteira). Só administrador. Padrão `dryRun` true | Sim |
| `access_role_delete` | Apaga um papel (`name` e `confirmName` iguais). Só administrador. Padrão `dryRun` true | Sim |
| `access_users_apply` | Cria ou atualiza usuários pelo `username` a partir de `definitions` (a lista `users` de `access_users_export` de outra instância), mantendo a mesma senha (`passwordHash`). `sendReset` envia troca de senha aos criados. Só administrador. Padrão `dryRun` true | Sim |
| `access_user_create` | Cria um usuário (`username`, `email`, `roleName`; opcionais `firstName`, `lastName`, `locale`, `timezone`, `active`). Exige `passwordHash` ou `sendReset` true. Só administrador. Padrão `dryRun` true | Sim |
| `access_user_update` | Edita um usuário pelo `username` exato; só os campos enviados mudam. Só administrador. Padrão `dryRun` true | Sim |
| `access_user_set_active` | Ativa ou desativa um usuário (`username`, `active`). Só administrador. Padrão `dryRun` true | Sim |
| `access_user_delete` | Apaga um usuário (`username` e `confirmUsername` iguais). Só administrador. Padrão `dryRun` true | Sim |
| `access_user_send_password_reset` | Envia o e-mail de troca de senha a um usuário (`username`). Só administrador. Padrão `dryRun` true | Sim |

- Receitas de consulta: `campaign-health` (verificar uma campanha) e `segments-audit` (auditar segmentos).
- As ferramentas marcadas "Sim" gravam dados; as demais só leem.
- Receitas de acessos: `access-clone-roles`, `access-clone-users`, `access-audit-permissions` e `access-edit-role-safely` (clonar papéis e usuários de uma instância modelo, auditar permissões, editar um papel com segurança).
- As receitas também aparecem como **prompts** MCP (`prompts/list`, `prompts/get`).
- Os plugins parceiros somam as suas ferramentas à lista (por exemplo, as de Custom Objects).
| `confirm_action` | Responde a chave de confirmação (`key`, um UUID) que uma ferramenta de gravação devolveu no bloco `confirmation` do relatório `dryRun`. `decision` `sim` simula de novo: se os dados mudaram, nada é salvo e vem um novo relatório com nova chave (`changed`); se são os mesmos, grava (`applied`, ou `blocked` se uma regra recusar; a chave continua válida). `não` apaga a chave e não salva (`discarded`). Só vale a chave do próprio usuário e cliente OAuth; validade de 7 dias. Chamar a ferramenta com `dryRun` false grava direto, sem chave | Sim |


## 7. Dados devolvidos {#retornos}

- **search_contacts**: `total`, `count` e `contacts` (id, e-mail, nome, sobrenome, empresa, telefone, pontos, data de alteração).
- **list_installed_plugins**: `mauticVersion` e `plugins` (nome, bundle, versão, `isMissing`, `published`).
- **cookbook_recipes**: `recipes` (nome, título, descrição) ou `recipe` (nome, título, texto em Markdown).
