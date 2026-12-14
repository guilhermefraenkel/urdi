# Prompt de criação do núcleo da Urdi – Urdi Fio

> Para uso no Claude Code. Origem: AR006-PRJ010-T003 (criar banco e tabelas), 11/12/2026. Cobre também o backend das tarefas AR006-PRJ010-T004 (notas e fila), T005 (rotinas) e T006 (login, contas e separação entre usuários).
> Documentos de referência (pastas em `EsteiraDeProducao/esteira-AR006-PRJ009`): "Especificação funcional -v13.md" (T002, referência geral da v1), "Modelo de dados -v4.md" (T007), "API e MCP -v3.md" (T008), "Fórmula de prioridade configurável -v3.md" (T003), "Integração com o Google Drive -v3.md" (T006). Prompt irmão: "Prompt de criação do módulo Pomodoro -v10.md" (AR004-PRJ004-T003).
> **Versão 4 (13/12/2026) – versão atual.** Versões anteriores na mesma pasta (-v1 a -v3).
> - v4: **só a pasta pública fica acessível pelo navegador**, na máquina de desenvolvimento (a pasta do projeto está dentro do `htdocs` do Apache) e no servidor; repositório no GitHub. Nova seção "Ambiente de desenvolvimento e pasta pública".
> - v3: os cinco pontos a confirmar respondidos por Guilherme em 12/12/2026 (Especificação -v13): agrupador e AC vinculada de qualquer área; o tipo do item não muda; "mensalmente" no último dia do mês; rotinas escorregadias pendentes até o fechamento, com **fator de espera** na nota e sem oferta de abandono (a oferta fica só nas fixas); servidor com agendamento de tarefas e SSH, e recálculo com garantia no primeiro acesso do dia.
> - v2: decisões de Guilherme em 12/12/2026 (Especificação 7.3): **entrar com código por e-mail** como jeito principal, **conta sem senha** (senha opcional), **"lembrar este aparelho" por 7 dias renovados a cada uso** (teto de 30 dias), **sessões com nome** que o usuário vê e desconecta, aviso de novo acesso; a **nuvem é opcional** e a Urdi funciona inteira sem ela.
> Escopo aprovado por Guilherme em 11/12/2026: (1) cada módulo traz os scripts das suas próprias tabelas, junto com as regras dele; este prompt cria só as tabelas do núcleo; (2) as únicas telas deste prompt são as de acesso (entrar, aceitar convite, recuperar senha) e uma página inicial provisória. As telas da esteira são do AR006-PRJ012.

---

## Papel e objetivo

Você vai implementar o **núcleo da Urdi**, sistema de organização pessoal para pessoas neurodivergentes (TDAH, superdotação e outras condições), vendido por assinatura em português, inglês e espanhol. A Urdi organiza a vida em Áreas (AR), Atividades contínuas (AC), Projetos (PRJ), Tarefas (T) e Rotinas (R), com uma fila priorizada por nota. Hoje esse método roda numa planilha; a **Urdi Fio (v1)** substitui a planilha e acrescenta o que falta nela.

O núcleo é a base que todos os outros módulos vão usar:
- o esqueleto do projeto e os componentes transversais (multilíngue, CSRF, títulos, erros, auditoria, origem do registro, desfazer, chave de repetição segura);
- as contas, o acesso por convite e a separação total entre usuários;
- a esteira: áreas, itens (ACs, projetos e agrupadores), tarefas e passos, rotinas e checklist, registro de andamento, "vi hoje" e tags;
- os códigos (único e fragmentado), com histórico e leitura tolerante;
- a nota de prioridade configurável, as filas e o modo foco;
- as rotinas: frequências, agendamento, fechamento e histórico;
- a **API REST `/api/v1`** de tudo isso, usada pelas telas e pelas integrações.

Os módulos seguintes vão se apoiar no núcleo e trazer as suas tabelas e regras: anotações, Pomodoro, Google Drive, visões de Yggdrasil e Skald, Bragi, Ting e Ratatosk, métricas e LGPD, telas da esteira, migração da planilha. **Não implemente nenhum deles**, mas deixe os pontos de encaixe descritos em "Ganchos para os módulos seguintes".

Princípios do produto, que devem guiar todas as decisões:
1. **Não perder nada do que se pensou em fazer.** Toda coisa tem um lugar e um histórico. Nada some sem decisão explícita; nada se apaga fisicamente durante o uso.
2. **Movimento, não eficiência.** Importa saber se as coisas andaram ou ficaram paradas, não quanto tempo levaram.
3. **Zero stress.** Sem punição e sem limites artificiais. Recomeçar não tem penalidade.
4. **Linguagem gentil.** Nada de vermelho nem de "atrasado" ou "falhou", inclusive em mensagens de erro e de validação. Um item parado é um convite: "quer retomar?".
5. **A prioridade é do usuário.** Cada pessoa define suas áreas, seus pesos e seu jeito de priorizar.
6. **Medir para melhorar a Urdi, nunca para vigiar a pessoa.** (As métricas são de outro módulo; o núcleo não registra nada além da auditoria.)

## Identidade: a Urdi, as três Nornas e os títulos alternativos

A identidade vem da mitologia nórdica. O nome **Urdi** vem de *urdir* (preparar os fios para tecer) e ecoa **Urd**, uma das três Nornas. A Urdi é sempre no feminino ("a Urdi"). A marca é definida por mercado (no Brasil: Urdi, Urdi Fio, Urdi Bifrost; para o inglês, outra marca a definir) e fica **só nos arquivos de tradução**, nunca no código.

Cada nome da identidade tem três camadas: **título** (o termo nórdico, que não se traduz; exceção: Orvalho), **título alternativo** (nome funcional, traduzível) e **descrição** (traduzível). O usuário escolhe nas preferências como mostrar os nomes (`modo_nomes`):

| Modo | Código | Exemplo |
|---|---|---|
| Os dois (**padrão**) | `both` | **Verdandi** · Agora |
| Só títulos nórdicos | `titles` | **Verdandi** — o que está sendo |
| Só alternativos | `alternatives` | **Agora** |

Nomes da v1 (cada um é uma chave de tradução com título, alternativo e descrição):

| Título | Alternativo | Descrição |
|---|---|---|
| Skuld | Planejar | o que será |
| Verdandi | Agora | o que está sendo |
| Urd | Como foi | o que foi |
| Yggdrasil | Mapa | o mapa da sua esteira |
| Mundos (Mundo) | Áreas (Área) | as frentes da sua vida |
| Orvalho | Rotinas | o cuidado de todo dia |
| Huginn | Captura rápida | o pensamento que voa |
| Muninn | Histórico do item | a memória do item |
| Runas | Tags | as marcas que você dá |
| Skald | Resumo do dia | a história do seu dia |
| Bragi | Ajuda | a palavra que explica |
| Ting | Fale com a gente | onde a gente conversa |
| Ratatosk | Equipe Urdi | quem leva e traz os recados |

O núcleo cria o **componente único de títulos**: um helper no servidor (para os templates) e o equivalente em JavaScript (para as telas), que recebem a chave e o modo e devolvem o texto, a dica com a outra metade (mouse ou toque longo) e o rótulo acessível. No celular, o modo "os dois" mostra o alternativo em letra menor abaixo. Nenhuma tela monta esses nomes à mão. Os termos do método de Guilherme (Pomodoro, {MS}, UC, 3ATV, ROE, Fuga) e os nomes de marca e de plano **não** seguem o modo.

A API e o código usam só os nomes funcionais em português (area, item, tarefa, rotina...).

## Antes de escrever código

1. **Stack (decidida em 10/12/2026): a mesma do Midgard.** O repositório `github.com/guilhermefraenkel/midgard` (privado) é a referência de padrões. Leia-o antes de começar e siga o que ele já faz, com duas exceções: a Urdi nasce com CSRF (o Midgard não tem) e com o multilíngue.
   - **PHP >= 8.1** com **Slim 4** (`slim/slim` ^4.14, `slim/psr7` ^1.7), **PHP-DI 7**, `vlucas/phpdotenv`, `phpmailer/phpmailer`. Autoload PSR-4 com o namespace `App\` em `app/`.
   - **MySQL** com utf8mb4. **Banco, sessão e configuração separados do Midgard**; a integração entre os dois (v2) é só pela API.
   - **Bootstrap 5** e JavaScript simples, **sem etapa de build**.
   - Sem ORM nem biblioteca de migrations: PDO e **scripts SQL versionados e numerados** (ex.: `database/migrations/0001_contas.sql`), com uma tabela que registra os scripts já aplicados e um comando para aplicar os pendentes. Use outro padrão só se o Midgard já tiver um.
   - **PHPUnit** como dependência de desenvolvimento.
   - **Hospedagem:** mesmo servidor do Midgard, publicação manual por **FTP**, sem deploy automático. Domínio de referência **urdi.app.br** (ou subdomínio), **configurável no `.env`**, sem endereço fixo no código. Veja como o Midgard resolve a pasta pública, as tarefas agendadas (cron) e os comandos de linha no servidor, e diga no plano se algo depende de acesso SSH.
2. **Apresente um plano curto** antes de implementar: estrutura de pastas, lista de tabelas, rotas, estratégia de tradução, componentes transversais e a ordem das fases. **Espere a aprovação.**
3. **Implemente por fases** (seção "Fases") e pare ao fim de cada uma para Guilherme conferir.
4. **Se algo estiver ambíguo, pergunte. Não invente regra de negócio.** Os pontos já sabidamente em aberto estão em "Pontos a confirmar no plano".

## Ambiente de desenvolvimento e pasta pública (novo na v4)

- **Repositório:** `https://github.com/guilhermefraenkel/urdi.git` (privado). Pasta local: `C:\Apache24\htdocs\urdi` (Windows, Apache 2.4). O Midgard está em `C:\Apache24\htdocs\midgard` (só leitura, referência de padrões).
- **Cuidado:** a pasta do projeto está **dentro do `htdocs`**, então o Apache da máquina de desenvolvimento serve tudo o que está nela. Sem proteção, qualquer pessoa que alcance esse Apache abre `docs/`, `.env`, `vendor/`, `database/`, `lang/`, `tests/` e o código.
- **Regra:** só a pasta **`public/`** (o `index.php`, CSS, JavaScript, imagens, o som de aviso) pode ser acessível pelo navegador, **na máquina de desenvolvimento e no servidor**. Todo o resto fica fora do alcance da web.
- **Como garantir** (proponha no plano e siga o que o Midgard já faz, se servir):
  - de preferência, um `VirtualHost` (ou `Alias`) do Apache que aponte a raiz do site para `urdi/public`; explique a Guilherme o trecho a pôr no `httpd.conf` e como testar;
  - **além disso**, como proteção de reserva, um `.htaccess` na raiz do projeto que nega tudo e só encaminha para `public/` (e `.htaccess` em `docs/`, `database/` e demais pastas sensíveis negando o acesso), para o caso de o `VirtualHost` não estar ativo;
  - no servidor de produção (FTP), o mesmo princípio: o domínio aponta para `public/`; se a hospedagem não permitir, as pastas sensíveis ficam acima da raiz pública ou bloqueadas por `.htaccess`. Diga no plano qual caminho a hospedagem do Midgard permite.
- **`.env`:** nunca no repositório (no `.gitignore`), nunca acessível pela web; um `.env.example` sem segredos vai no repositório.
- **Teste:** um teste ou script de verificação confirma que pedidos a `/.env`, `/docs/...`, `/vendor/...`, `/database/...` e `/composer.json` são recusados (403 ou 404), e que só o conteúdo de `public/` é servido.

## Multilíngue (obrigatório desde a v1)

Línguas do produto: **português do Brasil, inglês e espanhol**; outras entram só com novos arquivos de tradução. Só o **pt-BR** precisa estar traduzido agora.

1. **Nenhum texto de interface fixo no código**: PHP, templates, JavaScript, e-mails, mensagens de erro e de validação, nomes da identidade, nome da marca, áreas sugeridas. Tudo em arquivos de tradução com **chaves estáveis** (ex.: `acesso.entrar.titulo`, `erro.tarefa_sem_item_dono`). Prefira um formato que sirva ao PHP e ao JavaScript (ex.: JSON em `lang/pt-BR/`).
2. **pt-BR é a língua padrão e a de reserva.** Chave sem tradução na língua do usuário cai no pt-BR; chave inexistente é erro de desenvolvimento, pego por teste.
3. **Cada usuário escolhe sua língua** (`conta.idioma`). Antes do login, a língua vem do navegador, com pt-BR como reserva.
4. **Valores fixos gravados como códigos neutros** e traduzidos só na exibição: status, tipos, frequências, papéis, energia, perfis da prioridade, origem do registro, modo dos nomes, notação dos códigos.
5. **O que o usuário escreve não se traduz:** nomes de áreas, itens, tarefas, passos, rotinas, tags, textos do registro.
6. **Datas e horas guardadas em UTC** e mostradas no **fuso do usuário** (`conta.fuso_horario`), no formato da língua dele. "Hoje", "fim do dia", semana e mês são sempre calculados no fuso do usuário. A semana vai de segunda a domingo em qualquer língua.
7. **Números** no formato da língua do usuário.
8. **Na API:** dados e códigos sempre neutros; mensagens para pessoas na língua do usuário (ou do cabeçalho `Accept-Language`).
9. Layout com folga para textos mais longos.

## Códigos dos itens

Todo item da esteira tem dois códigos, gerados pelo sistema (Especificação 2.0; Modelo de dados 3).

### Código único
- Numérico (ex.: `#1234`), numa **sequência só por conta**, compartilhada por áreas, ACs, projetos (inclusive agrupadores), tarefas e rotinas. Identifica qualquer coisa na conta sem dizer o tipo.
- **Nunca muda**, nem quando o item muda de lugar. É o código usado pela API, pelas integrações, pelo Pomodoro, pelas anotações e pelos nomes das pastas na nuvem.
- Tabelas: `sequencia_conta` (`conta_id`, `proximo_codigo`; incremento com trava de linha, sem buracos por concorrência) e `codigo_unico` (`conta_id`, `codigo`, `entidade_tipo` = `area` | `item` | `tarefa` | `rotina`, `entidade_id`; chave única `conta_id` + `codigo`).
- Passos de tarefa e de rotina **não** têm código único.

### Código fragmentado
- Mostra de onde o item vem, **sem zeros à esquerda**: `AR6`, `AR6-AC1`, `AR6-PRJ9`, `AR6-PRJ9-T15`, `AR4-AC1-R2`, `AR4-AC1-R2-P3`.
- **Não é gravado como texto**: é montado na exibição a partir do `numero` guardado em cada nível.
- A numeração recomeça dentro de cada pai: áreas por conta; ACs e PRJs com numerações **separadas** dentro da área (projetos e agrupadores compartilham a dos PRJs); tarefas por item; rotinas por AC; passos de rotina por rotina.
- Tabela `contador_numero` (`conta_id`, `pai_tipo` = `conta` | `area` | `item` | `rotina`, `pai_id`, `filho_tipo` = `area` | `ac` | `prj` | `tarefa` | `rotina` | `passo_rotina`, `ultimo_numero`). **Só cresce**: nenhum número é reaproveitado, mesmo quando um item sai daquele pai.
- **Item que muda de lugar** (tarefa para outro item; item para outra área) ganha o próximo número livre no novo pai. O código fragmentado antigo vai para `codigo_historico` (`conta_id`, `entidade_tipo`, `entidade_id`, `codigo_fragmentado` normalizado, `valido_ate`), **inclusive o dos filhos**, cujo código muda junto (ex.: as tarefas e rotinas de uma AC que muda de área).
- **Leitura tolerante** (um serviço único, usado por toda entrada de código): normaliza maiúsculas e remove zeros à esquerda (`AR006-PRJ009` = `AR6-PRJ9`; `ar6-prj9` também); aceita `#1234` e `1234` como código único; procura primeiro nos códigos atuais e depois no histórico; quando acha pelo histórico, a resposta avisa que o item mudou de lugar e traz o código atual. A comparação é sempre do **código inteiro** (`AR6-PRJ1` nunca acha `AR6-PRJ10`).
- **Notação exibida** (preferência `notacao_codigo`): `fragmentado`, `unico` ou `nenhum` (padrão para clientes novos: `nenhum`). Muda só a exibição. A API sempre devolve os dois códigos.

## Modelo de dados do núcleo

Base: "Modelo de dados -v3.md". Ajuste nomes e tipos aos padrões do Midgard; mudanças de conteúdo, pergunte.

**Convenções para todas as tabelas de dados do usuário:**
- `id` interno numérico (nunca mostrado ao usuário).
- `conta_id`: **toda consulta e gravação filtra por ele** (separação total entre usuários).
- Autoria: `criado_em`, `atualizado_em`, `criado_por`, `alterado_por` (preparação para a colaboração das v7 a v9; não implemente telas nem permissões de colaboração).
- `origem_registro` nas gravações de dados do usuário: `tela` | `api` | `mcp` | `ia` | `importacao`, **definida pelo servidor** conforme a porta de entrada, nunca pelo cliente.
- Valores fixos como códigos neutros; datas e horas em UTC; utf8mb4.
- Nada se apaga fisicamente durante o uso (status, arquivamento, histórico). A exclusão da conta (LGPD) será de outro módulo.

### Tabelas deste prompt

**Conta e acesso**
- `conta`: `nome`, `email` (único), `senha_hash` (nullable: **a conta pode não ter senha**), `google_sub` (nullable; o "Entrar com Google" é de outro módulo), `email_confirmado_em`, `idioma` (padrão `pt-BR`), `fuso_horario` (padrão `America/Sao_Paulo`), `papel` (`usuario` | `atendente` | `administrador`), `plano`, `ciclo` (`mensal` | `anual`, nullable), `situacao_assinatura` (`convidado` | `em_teste` | `ativa` | `cancelada`), `preco_travado` (nullable), `criada_em`, `ultimo_acesso_em`. Na v1 não há cobrança: as contas nascem como `convidado`.
- `convite`: `email` (opcional), `token_hash`, `criado_por`, `valido_ate`, `usado_em`, `conta_criada_id`.
- `codigo_acesso`: `conta_id` (nullable), `email`, `codigo_hash`, `navegador_hash` (identificador do navegador que pediu), `canal` (`email`; `whatsapp` e `sms` reservados), `criado_em`, `valido_ate`, `tentativas`, `usado_em`, `anulado_em`.
- `sessao`: `conta_id`, `token_hash`, `nome` (automático, ex.: "Chrome no Windows"; editável), `agente_usuario`, `jeito_entrada` (`codigo_email` | `senha` | `google`), `lembrar`, `criada_em`, `ultimo_uso_em`, `expira_em`, `expira_no_maximo_em`, `encerrada_em`, `encerrada_por` (`usuario` | `outra_sessao` | `troca_senha` | `expiracao`). **Sem localização.**
- `recuperacao_senha` (e, se precisar, `confirmacao_email`): `conta_id`, `token_hash`, `valido_ate`, `usado_em`.
- `tentativa_login`: para o limite de tentativas (senha e código).
- `token_api`: `conta_id`, `nome`, `token_hash`, `permissao` (`so_ver` | `ver_e_mudar`), `areas_limitadas` (JSON, nullable; o limite por área entra na v2), `valido_ate`, `revogado_em`, `ultimo_uso_em`. O token aparece uma vez só; guarda-se só o hash.
- `preferencia` (uma linha por conta): `notacao_codigo` (padrão `nenhum`), `modo_nomes` (padrão `both`), `fila_curta_qtd` (padrão 5), `modo_escuro` (`sistema` | `claro` | `escuro`), `reduzir_animacoes`, `celebracao`, `ajudar_melhorar` (padrão ligado; usado pelo módulo de métricas), `conversa_urdi_ligada` (padrão desligado; v3), `ultima_visao` e `filtros_visao` (JSON; módulo de visões). O Modelo de dados -v3 ainda chama o campo da v3 de `conversa_norna_ligada`: use o nome novo.
- `dica_vista` (`conta_id`, `chave_dica`, `vista_em`): a tabela nasce aqui; quem a usa é o módulo Bragi.

**Esteira**
- `area`: `codigo_unico`, `numero`, `nome`, `peso` (1–3), `ordem`, `arquivada`, `pasta_id` (nullable).
- `item` (ACs, projetos e agrupadores numa tabela só): `codigo_unico`, `area_id`, `tipo` (`ac` | `projeto` | `agrupador`), `numero`, `nome`, `status` (`ativo` | `pausado` | `ideia` | `encerrado` | `descartado`), `prioridade` (1–5), `complexidade` (1–5), `peso_ac` (1–3, só AC), `agrupador_id` (só projeto, nullable), `ac_vinculada_id` (só projeto, nullable), `data_criacao`, `data_referencia`, `ultima_movimentacao` (calculada e guardada), `nota` (calculada e guardada, nullable), `nota_calculada_em`, `pasta_id` (nullable).
- `tarefa`: `codigo_unico`, `item_id`, `numero`, `texto`, `status` (`a_fazer` | `em_andamento` | `feita` | `cancelada`), `prazo` (data, nullable), `energia` (`baixa` | `media` | `alta` | null), `criada_em`, `atualizada_em` (a "última atualização" do método), `concluida_em`, `pasta_id` (nullable). **Sem campo de observações** (vão para as anotações, outro módulo).
- `tarefa_passo`: `tarefa_id`, `texto`, `ordem`, `feito`, `feito_em`, `arquivado`.
- `rotina`: `codigo_unico`, `item_id` (a AC), `numero`, `nome`, `status` (`ativa` | `pausada` | `encerrada`), `status_agendamento` (`nao_feito` | `feito` | `feito_parcialmente` | `abandonado`), `frequencia_tipo`, `frequencia_parametro`, `prioridade`, `complexidade`, `cadastro_em`, `ultima_realizacao`, `proxima_realizacao`, `entra_na_fila_em` (guardado), `nota`, `pasta_id` (nullable).
- `rotina_passo`: `rotina_id`, `numero`, `texto`, `ordem`, `feito_neste_agendamento`, `arquivado`.
- `rotina_fechamento`: `rotina_id`, `fechado_em`, `agendamento` (a próxima realização que foi fechada), `status`, `passos_feitos` (JSON com número e texto no momento), `observacao`, `oferta_aceita`.
- `registro_andamento`: `item_id`, `data` (dia local do usuário), `texto` (nullable), `tipo` (`texto` | `vi_hoje` | `pomodoro`), `acao_pomodoro_id` (nullable; usado pelo Pomodoro), `origem_registro`. Única (`item_id`, `data`) quando `tipo` = `vi_hoje`.
- `tag`: `nome` (sem vírgula, único na conta), `descricao`, `cor`, `criada_em`, `arquivada`. `item_tag`: `item_id`, `tag_id`, `marcada_em`.
- `adiamento`: `conta_id`, `entidade_tipo` (`tarefa` | `rotina`), `entidade_id`, `ate` (fim do dia local, em UTC). Tabela nova, não está no Modelo de dados -v3: é o "adiar" do modo foco.
- `config_prioridade` (uma por conta): `perfil` (`equilibrio` | `comecar_leve` | `nada_para_tras` | `so_o_que_importa` | `personalizado`), `sentido_complexidade_itens` e `sentido_complexidade_rotinas` (`mais_complexo` | `mais_simples` | `ignorar`), `expoente_prioridade` (1 | 2 | 3), `divisor_idade` (730 | 365 | 180 | null), `divisor_parada` (180 | 90 | 30 | null), `fator_vinculo_ligado`. `config_prioridade_historico`: configuração anterior completa (JSON) e data.

**Transversais**
- `codigo_unico`, `sequencia_conta`, `contador_numero`, `codigo_historico` (seção "Códigos").
- `auditoria`: `conta_id`, `entidade_tipo`, `entidade_id`, `acao`, `antes` (JSON), `depois` (JSON), `origem_registro`, `autor_id`, `em`, `desfeita_em`, `desfaz_auditoria_id`. Siga o padrão de auditoria do Midgard, se ele servir.
- `idempotencia`: `conta_id`, `chave`, `rota`, hash do corpo, resposta guardada, `criado_em` (limpeza periódica, ex.: 24 horas).
- Limites de uso por token e por minuto: tabela ou mecanismo que funcione na hospedagem do Midgard (diga no plano).

**Não crie aqui** as tabelas de anotações, Pomodoro, nuvem (`conexao_nuvem`, `pasta_nuvem`, `arquivo_conhecido`, `operacao_nuvem`), Bragi, Ting, Ratatosk nem métricas. Os campos `pasta_id` ficam nullable e **sem chave estrangeira** até o módulo do Drive criar a tabela de pastas.

## Regras de negócio da esteira

### Áreas (Mundos)
1. Nome, peso (1–3; mostrado como 1 = normal, 2 = importante, 3 = essencial; **padrão 1**), ordem, arquivada.
2. **Áreas sugeridas** para o primeiro acesso: Trabalho, Estudo, Casa e finanças, Saúde e bem-estar, Relações, Criatividade e lazer. São só textos de tradução; ao aceitar, viram áreas normais com peso 1. O núcleo oferece a operação; o caminho de primeiro acesso é das telas (AR006-PRJ012).

### Itens: ACs, projetos e agrupadores
3. Criação: nome, área, status, prioridade, complexidade (e peso da AC, nas ACs). **Padrão 1** para prioridade, complexidade e peso da AC que não forem informados; a resposta diz quais ficaram com o padrão. `data_criacao` e `data_referencia` = hoje (fuso do usuário).
4. **Agrupador:** só reúne outros projetos. Não tem tarefas, nota, anotações nem pasta do item; não recebe prioridade, complexidade nem peso. Um projeto pode pertencer a um agrupador (`agrupador_id`).
5. **AC vinculada** (só projeto, opcional): define o fator de vínculo da nota.
6. `peso_ac` só em AC; `agrupador_id` e `ac_vinculada_id` só em projeto. Erros com código neutro (ex.: `agrupador_nao_tem_tarefas`).
6a. **O agrupador e a AC vinculada podem ser de qualquer área da conta** (os fios se cruzam entre os mundos). A AC vinculada precisa ser uma AC; o agrupador, um agrupador.
6b. **O tipo do item não muda** depois de criado (`tipo_nao_muda`). Quem errou o tipo encerra o item e cria outro.
7. **Mudar status:**
   - Ativar um item pausado ou ideia: `data_referencia` = hoje; aplica o padrão 1 ao que faltar e informa.
   - Pausar, encerrar, descartar: muda só o status.
   - **Encerrar ou descartar com tarefas abertas** ("a fazer" ou "em andamento"): a operação exige a decisão `cancelar` ou `manter` para essas tarefas. Sem a decisão, responde com o código `decisao_tarefas_abertas` e a lista das tarefas, sem gravar nada.
8. **Mover item:** para outra área (novo número na área de destino, histórico do código, filhos juntos) ou para outro agrupador (o código fragmentado não muda).

### Tarefas e passos
9. Toda tarefa tem item dono: AC ou projeto, **nunca agrupador** (`tarefa_sem_item_dono`, `agrupador_nao_tem_tarefas`).
10. **Qualquer mudança na tarefa grava `atualizada_em`** (texto, prazo, energia, status, passos; e, quando o módulo existir, anotações). Ao mudar para `feita`, grava também `concluida_em`. Isso movimenta o item dono.
11. **Energia** (`baixa` | `media` | `alta`): a tarefa nasce sem energia. A energia nunca entra na nota.
12. **Passos da tarefa:** criar, editar, marcar e desmarcar, reordenar, arquivar. Marcar ou desmarcar é mudança na tarefa (regra 10). A resposta da tarefa traz o andamento (ex.: 2 de 5, sem contar arquivados).
13. **Mover tarefa** para outro item: novo número no item de destino e histórico do código.

### Registro de andamento e "vi hoje"
14. `registrar_andamento`: linha com texto curto num AC ou PRJ, no dia local do usuário. Movimenta o item.
15. **"Vi hoje":** em ACs, PRJs e tarefas (na tarefa, grava no item dono); **não existe em rotinas**. Grava uma linha `vi_hoje` com o texto padrão traduzível, **uma por item por dia**: o segundo toque não é erro; a resposta diz, com gentileza, "você já registrou hoje". Pode ser **desfeito**.
16. O tipo `pomodoro` é gravado pelo módulo Pomodoro, pelo serviço interno do núcleo (ver "Ganchos").

### Tags (Runas)
17. Nome sem vírgula e único na conta; descrição, cor, arquivada. Cada conta tem sua lista; um item pode ter várias.
18. `marcar_tags` **substitui** o conjunto de tags do item. Marcar ou desmarcar **não movimenta** o item.

### Movimentação
19. `item.ultima_movimentacao` = a data mais recente entre: a referência; as linhas do registro de andamento do item (inclusive "vi hoje" e Pomodoro); `criada_em`, `atualizada_em` e `concluida_em` das tarefas do item; e, quando o módulo de anotações existir, a criação de anotações e respostas no item e nas suas tarefas.
20. É recalculada no evento que a afeta (não por varredura). Não movimentam: marcar tags, editar o item, adiar.
21. Rotinas não usam movimentação.

## Prioridade: a nota

Base: "Fórmula de prioridade configurável -v3.md" e Especificação seção 3.

**Nota de AC e PRJ = peso da área × fator × prioridade^E × C × idade × parada**

| Termo | Valor |
|---|---|
| fator | AC: `peso_ac`. Projeto: peso da AC vinculada; 1 se não houver vínculo ou se `fator_vinculo_ligado` = false |
| E | `expoente_prioridade`: 1 suave, **2 forte (padrão)**, 3 muito forte |
| C | `mais_complexo`: complexidade (**padrão**) · `mais_simples`: 6 − complexidade · `ignorar`: 1 |
| idade | `divisor_idade` null: 1 · senão 1 + dias desde a referência ÷ divisor (**365 padrão**) |
| parada | `divisor_parada` null: 1 · senão 1 + dias desde a última movimentação ÷ divisor (**90 padrão**) |

**Nota de rotina = peso da área × peso da AC × prioridade^E × C_rotina × espera**, com C_rotina pelo `sentido_complexidade_rotinas` (padrão `mais_simples`: 6 − complexidade).

| Termo | Valor |
|---|---|
| espera | só nas rotinas **escorregadias** que estão na fila: 1 + dias desde `entra_na_fila_em` ÷ `divisor_parada` (o mesmo ajuste do fator de parada; null = desligado, vale 1). Fora da fila e nas fixas, vale 1 |

Com os padrões (perfil Equilíbrio), as fórmulas reproduzem exatamente a planilha de hoje. **Escreva um teste que confirme isso** com números conhecidos.

Regras:
22. **Só itens ativos têm nota**; pausados, ideias, encerrados e descartados ficam com `nota` = null. **Agrupadores nunca têm nota.** Só rotinas ativas têm nota.
23. Os dias são contados no fuso do usuário. Prazo e energia não entram na nota.
24. **Perfis prontos:**

| Perfil | Itens | E | Idade | Parada | Rotinas |
|---|---|---|---|---|---|
| `equilibrio` (padrão) | mais complexo | 2 | 365 | 90 | mais simples |
| `comecar_leve` | mais simples | 2 | 365 | 90 | mais simples |
| `nada_para_tras` | mais complexo | 2 | 365 | 30 | mais simples |
| `so_o_que_importa` | ignorar | 3 | 730 | 180 | ignorar |

   Escolher um perfil preenche os ajustes. Mudar um ajuste fino transforma o perfil em `personalizado`. Dá para voltar ao padrão a qualquer momento. O fator de vínculo fica ligado em todos os perfis.
25. **Prévia:** uma operação devolve os 5 primeiros itens da fila (ACs e PRJs) com a configuração proposta, ao lado dos atuais, **sem gravar nada**.
26. **Ao confirmar uma mudança de configuração:** grava o histórico, recalcula na hora todas as notas da conta e devolve o aviso traduzível "sua fila foi reorganizada com o novo jeito de priorizar".
27. **"Por que está aqui?":** para cada item com nota, uma explicação estruturada (cada fator, o valor e o efeito) e uma frase traduzida em linguagem simples (ex.: "área essencial, prioridade alta, parado há 40 dias").
28. **Recálculo:** a cada mudança que afeta a nota (prioridade, complexidade, pesos, status, vínculo, movimentação, configuração) e **uma vez por dia, de madrugada, no fuso do usuário** (quando idade, parada e espera crescem). Use um comando agendado por cron que rode, por exemplo, de hora em hora e recalcule as contas cuja madrugada local já passou e que ainda não foram recalculadas naquele dia. O servidor tem agendamento de tarefas e, ao que tudo indica, SSH (confirme no plano). **Garantia:** se o recálculo do dia não tiver rodado para a conta, ele é feito no primeiro acesso daquele dia, antes de montar a fila.

## Orvalho: rotinas

Base: Especificação seção 4.

### Frequências
29. Os 13 tipos, com códigos neutros (proposta; ajuste no plano se preferir outros):

| Código | Tipo | Parâmetro |
|---|---|---|
| `a_cada_x_horas` | a cada X horas (escorregadia) | número de horas |
| `diaria` | diariamente a qualquer hora (escorregadia) | — |
| `semanal` | semanalmente (escorregadia) | — |
| `quinzenal` | quinzenalmente (escorregadia) | — |
| `mensal` | mensalmente (escorregadia) | — |
| `bimestral` | bimestralmente (escorregadia) | — |
| `trimestral` | trimestralmente (escorregadia) | — |
| `semestral` | semestralmente (escorregadia) | — |
| `anual` | anualmente (escorregadia) | — |
| `diaria_na_hora` | diariamente na hora X (fixa) | hora `HH:MM` |
| `diaria_antes_da_hora` | diariamente antes da hora X (fixa) | hora-limite `HH:MM` |
| `semanal_no_dia` | semanalmente no dia X (fixa) | dia da semana (código neutro, ex.: `seg`) |
| `semanal_antes_do_dia` | semanalmente antes do dia X (fixa) | dia-limite |

30. Horas e dias do parâmetro são sempre no fuso do usuário.

### Agendamento e fila
31. Cada rotina tem **um único agendamento aberto por vez** (`proxima_realizacao`). O primeiro é calculado pela regra da frequência a partir do cadastro, ou informado pelo usuário.
32. **`entra_na_fila_em`:** `a_cada_x_horas`: a própria próxima realização; `semanal_antes_do_dia`: 7 dias antes do dia-limite, à 00:00; todos os outros: à 00:00 do dia da próxima realização.
33. **Na fila** = rotina ativa, agendamento `nao_feito` e o momento atual já passou de `entra_na_fila_em`. Fica na fila até o agendamento ser fechado.

### Fechar um agendamento
34. Status `feito`, `feito_parcialmente` ou `abandonado`, com os passos feitos e uma observação opcional:
   1. grava `rotina_fechamento` (data e hora, agendamento fechado, status, passos feitos com número e texto daquele momento, observação);
   2. se `feito` ou `feito_parcialmente`: `ultima_realizacao` = agora; se `abandonado`, não muda;
   3. calcula a próxima realização:
      - **Escorregadias**, em qualquer status: a partir de agora. `a_cada_x_horas`: agora + X horas. `diaria`: amanhã à 00:00. `semanal` +7 dias, `quinzenal` +14, `mensal` +1 mês, `bimestral` +2, `trimestral` +3, `semestral` +6, `anual` +12, sempre à 00:00 do dia resultante. **"Mensalmente" não é "a cada 30 dias"**: é o mesmo dia no mês de destino; quando esse dia não existe (31/01 + 1 mês), vale o **último dia do mês** (28/02, ou 29 no ano bissexto). Vale para todos os tipos medidos em meses.
      - **Fixas:** o próximo ponto do calendário **depois do agendamento fechado e depois de agora**. `diaria_na_hora` e `diaria_antes_da_hora`: o próximo dia, na hora X. `semanal_no_dia` e `semanal_antes_do_dia`: o próximo dia X da semana, à 00:00.
   4. volta o agendamento a `nao_feito` e desmarca os passos;
   5. recalcula `entra_na_fila_em`;
   6. a resposta traz a próxima data, para a tela confirmar com celebração discreta.

### Agendamento que passou sem ser fechado
35. **Escorregadias: fluem com a pessoa.** Enquanto o agendamento não é fechado, **não existe próxima execução**: a rotina fica pendente na fila pelo tempo que for, e a próxima só é calculada no fechamento (regra 34). **Não há oferta de abandono.** A nota sobe com o fator de espera e a resposta traz um sinal gentil, sem vermelho, com a data em que a rotina entrou na fila (texto traduzível, ex.: "na fila desde 08/12, quer fazer agora?"). O usuário fecha como feito, feito parcialmente ou abandonado quando quiser.
35a. **Fixas: a oferta.** Quando chega a hora em que o agendamento **seguinte** entraria na fila e o anterior ainda está aberto, a rotina passa a trazer a **oferta** "fechar como abandonado e seguir" (um campo na resposta, com texto gentil). Aceitando, o anterior é fechado como `abandonado`, com a data do agendamento original e `oferta_aceita` = true, e o próximo é calculado pela regra 34. O usuário continua podendo fechar como feito ou feito parcialmente. **O sistema nunca fecha sozinho.**

### Pausar, retomar, encerrar
36. Mudam só o status da rotina. **Ao retomar**, se a próxima realização já passou, a operação exige a decisão de recalcular a partir de agora ou manter (`decisao_recalcular`).

### Checklist
37. Passos com número próprio dentro da rotina (`AR4-AC1-R2-P3`), texto, ordem, "feito neste agendamento", arquivado. Uma rotina pode não ter passos.

## Filas e modo foco

Base: Especificação seção 5.

38. **Fila de ACs:** ACs ativas, da maior nota para a menor; cada linha com os dois códigos, nome, tags, nota.
39. **Fila de PRJs:** projetos ativos (nunca agrupadores), da maior nota para a menor; com projeto-mãe (agrupador), tags e nota. **As filas de ACs e de PRJs nunca se misturam.**
40. **Fila de tarefas**, em duas partes, nesta ordem:
   1. **Rotinas na fila**, pela nota da rotina, com AC, próxima realização, passos do checklist e a oferta da regra 35, se houver.
   2. **Tarefas** `a_fazer` ou `em_andamento` **de itens ativos**: pela nota do item dono, da maior para a menor; dentro do mesmo item, primeiro as com prazo (da data mais próxima para a mais distante), depois as sem prazo (das mais antigas para as mais novas, por `criada_em`).
   Cada tarefa traz: os dois códigos, texto, status, item dono (códigos e nome), prioridade e complexidade do item, nota do item, prazo, tags do item, energia e andamento dos passos.
41. Tarefas de itens pausados ou em ideia ficam fora da fila e voltam sozinhas quando o item volta a ser ativo.
42. **Filtros:** energia (um nível mostra as daquele nível **e as sem energia**), área, tag.
43. **Fila curta:** a resposta respeita `fila_curta_qtd` (padrão 5) e informa quantas há além disso; um parâmetro pede a lista toda.
44. **Modo foco (`proximo_item`):** o primeiro da fila de tarefas (rotinas primeiro), respeitando os filtros e os adiamentos.
45. **Adiar:** a tarefa ou rotina sai do modo foco **até o fim do dia** no fuso do usuário. Não muda a nota nem grava movimento.

## Contas, acesso e separação entre usuários

Base: Especificação seção 7.

46. **A v1 começa só com Guilherme e convidados.** Cadastro aberto desligado (uma chave no `.env`, desligada).
47. **Primeiro administrador:** criado por um comando de linha. Se a hospedagem não tiver acesso a comandos, proponha no plano uma alternativa segura (ex.: rotina de instalação protegida por uma chave do `.env`, que se desliga depois do primeiro uso).
48. **Convites:** o administrador gera convites (por e-mail ou link), com validade. Só quem tem convite cria conta. O convite é de uso único.
49. **Entrar com código por e-mail (jeito principal):**
   - A tela de entrada pede primeiro o e-mail e então oferece **receber código**, **entrar com senha** (só se a conta tiver senha) e **esqueci a senha**. Para não revelar se a conta tem senha, a opção pode aparecer sempre e, sem senha, levar ao código.
   - Código de **6 dígitos**, válido por **10 minutos**, de **uso único**, guardado só como hash.
   - Pedir um código novo **anula o anterior**. **5 tentativas erradas** anulam o código. Limite de pedidos por e-mail e por hora (e por endereço de origem, contra abuso).
   - O código só vale no **navegador que o pediu**: ao pedir, a Urdi grava um identificador aleatório num cookie essencial daquele navegador e o hash dele no código. **Não use o IP** para isso (muda muito no celular e no Wi-Fi).
   - A resposta ao pedido é **sempre a mesma**, exista o e-mail ou não. E-mail sem conta (e sem convite) não recebe código; o cadastro aberto está desligado.
   - O e-mail do código diz que ele foi pedido para entrar na Urdi, quando expira e o que fazer se não foi a pessoa.
   - Entrar com código **confirma o e-mail**.
   - Só e-mail por enquanto; o campo `canal` deixa WhatsApp e SMS para depois.
50. **Conta sem senha:** a conta nasce **sem senha** (o convite pede só nome e e-mail). Quem quiser cria uma senha depois. Com senha: só como hash seguro (`password_hash` com Argon2id ou bcrypt); **recuperação de senha** por link de validade curta e uso único; a resposta a "esqueci a senha" é a mesma exista ou não o e-mail. **Limite de tentativas** de login para senha e para código.
50a. **Sessões:**
   - **"Lembrar este aparelho"** (caixa na entrada): a sessão dura **7 dias e se renova a cada uso**, com teto de **30 dias** desde a entrada. Sem marcar, a sessão termina ao fechar o navegador. Os três prazos no `.env`.
   - Sessões guardadas na tabela `sessao` (o cookie leva só um token aleatório; guarda-se o hash). Nome automático pelo navegador e pelo sistema (ex.: "Chrome no Windows"), que o usuário pode trocar; data de entrada e de último uso. **Não guarde nem mostre localização.**
   - O usuário vê as suas sessões, **desconecta qualquer uma** ou **todas as outras** de uma vez. Criar ou trocar a senha oferece desconectar as outras.
   - **Aviso de novo acesso:** e-mail curto e gentil quando um aparelho novo entra, com o link para ver e desconectar as sessões.
   - Sessão encerrada ou vencida deixa de valer na hora, em qualquer requisição.
50b. **E-mails** pelo PHPMailer, com SMTP no `.env`, textos traduzíveis, linguagem gentil.
51. **Papéis (RBAC):** `usuario` (a própria esteira), `atendente` (vai trabalhar na Ratatosk, outro módulo), `administrador` (contas e convites). **Nenhum papel lê a esteira de outra conta**, nem o administrador.
52. **Separação total:** toda consulta e gravação filtra por `conta_id`, garantida numa camada comum (não confie em cada consulta escrita à mão). Pedido para um código de outra conta responde como "não encontrado", sem revelar que existe.
53. **Sessão** própria da Urdi (nome de cookie configurável no `.env`, separado do Midgard), renovada no login.
54. **A nuvem é opcional:** nada no núcleo depende de uma nuvem conectada; os campos `pasta_id` ficam vazios e a esteira funciona inteira sem eles.
55. Não implemente agora: Entrar com Google (módulo do Drive), código por WhatsApp ou SMS, 2FA, exportar dados e excluir conta (módulo de LGPD), cobrança.

## API `/api/v1`

Base: "API e MCP -v3.md". **Um cardápio só:** as telas e as integrações chamam as mesmas operações, pelo mesmo serviço, com as mesmas regras. Nada acessa o banco por fora dos serviços.

### Portas
- **API das telas:** sessão + CSRF. Grava `origem_registro` = `tela`.
- **API de integração:** token Bearer (`token_api`). Grava `origem_registro` = `api`. **Não aceita o cookie de sessão.** Permissão `so_ver` só lê; `ver_e_mudar` lê e grava. Na v1, os tokens são criados por comando de linha (a tela de tokens e o limite por área são da v2).
- `mcp` e `ia` ficam reservados para a v2 e a v3.

### Convenções
- JSON em tudo; datas e horas em ISO 8601 com fuso; datas "do dia" no fuso do usuário.
- Itens identificados pelo **código único**; toda entrada que aceita código aceita também o fragmentado, com ou sem zeros (leitura tolerante). **As respostas trazem os dois códigos.**
- Códigos neutros nos dados; mensagens para pessoas na língua do usuário.
- **Erros** com código neutro estável e mensagem traduzida (ex.: `tarefa_sem_item_dono`, `agrupador_nao_tem_tarefas`, `decisao_tarefas_abertas`, `decisao_recalcular`, `codigo_nao_encontrado`, `nome_de_tag_com_virgula`).
- **Listas paginadas**, com filtros e ordenação explícitos.
- **`Idempotency-Key`** em toda operação que cria algo: o mesmo pedido repetido devolve a mesma resposta, sem criar nada de novo.
- **Limites de uso** por token e por minuto, com resposta clara.
- Toda operação que grava devolve o **identificador da alteração na auditoria**.
- Nomes e descrições claros: estas operações vão virar ferramentas de IA (MCP, v2).
- Mantenha um documento curto das rotas (`docs/api.md` ou equivalente) atualizado a cada fase; a documentação completa é a AR006-PRJ010-T007.

### Operações deste prompt (do catálogo da T008)
| Grupo | Operações |
|---|---|
| Fila e consulta | `fila_tarefas`, `fila_acs`, `fila_prjs`, `proximo_item`, `por_que_esta_aqui`, `buscar` (por nome e por código inteiro; a busca em anotações entra com o módulo de anotações) |
| Áreas, ACs e projetos | `listar_areas`, `criar_area`, `editar_area`, `areas_sugeridas`, `listar_itens`, `ver_item`, `criar_item`, `editar_item`, `mudar_status_item`, `mover_item`, `registrar_andamento`, `vi_hoje`, `marcar_tags`, `adiar` |
| Tags | `listar_tags`, `criar_tag`, `editar_tag`, `arquivar_tag` |
| Tarefas e passos | `criar_tarefa`, `editar_tarefa`, `mudar_status_tarefa`, `mover_tarefa`, `criar_passo`, `editar_passo`, `marcar_passo`, `reordenar_passos`, `arquivar_passo` |
| Rotinas | `listar_rotinas`, `ver_rotina`, `criar_rotina`, `editar_rotina` (inclusive frequência e passos do checklist), `fechar_agendamento`, `aceitar_oferta_abandono`, `mudar_status_rotina` |
| Prioridade | `ver_config_prioridade`, `previa_config_prioridade`, `editar_config_prioridade` |
| Geral | `desfazer`, `historico_item` (Muninn: as mudanças do item na auditoria, inclusive mudanças de código), `ver_preferencias`, `editar_preferencias` |
| Só administrador | `criar_convite`, `listar_convites` |

**Só pelas telas, nunca por token:** conta e segurança (pedir e usar código de acesso, senha, sessões, convites, tokens), assinatura, exportar e excluir, privacidade.

## Auditoria, origem do registro e desfazer

56. Toda gravação de dados do usuário gera uma linha de `auditoria` com antes, depois, origem e autor.
57. **Desfazer** grava uma operação nova que aponta a desfeita (`desfaz_auditoria_id`) e marca `desfeita_em`; nada é apagado. No núcleo, só o **"vi hoje"** pode ser desfeito. Construa o mecanismo de forma que outros módulos registrem as suas operações desfazíveis (o Pomodoro e o ROE vão usá-lo); para as demais, `desfazer` responde `desfazer_nao_permitido`.
58. **Muninn · Histórico do item** é montado a partir da auditoria e do histórico de códigos.

## Segurança: proteção CSRF obrigatória

O Midgard tem hoje uma falha: os formulários não têm proteção CSRF (correção em andamento no AR004-PRJ007). **A Urdi não pode nascer com essa falha.**

1. Toda rota que altera dados (POST, PUT, PATCH, DELETE) exige token CSRF válido, em formulários e em chamadas por JavaScript (cabeçalho `X-CSRF-Token`). Isso inclui as telas de acesso (pedir código, entrar com código ou senha, convite, recuperar senha, sair) e a gestão das sessões.
2. No Slim 4, use `slim/csrf`, ou a solução escolhida na AR004-PRJ007-T001, se já existir.
3. Token por sessão, renovado no login, validado no servidor. Sem token ou com token inválido: 403, nada gravado.
4. Cookies de sessão com `HttpOnly`, `Secure` e `SameSite=Lax` (ou `Strict`). **Só cookies essenciais** (sessão, CSRF e o identificador do navegador para o código de acesso); nenhum script ou fonte de terceiros.
5. Rotas GET nunca alteram estado.
6. A API de integração autentica por token Bearer, não por cookie. Nessas rotas o CSRF não se aplica, mas elas recusam o cookie de sessão.
7. HTTPS em todo o sistema.
8. Testes automatizados confirmam que **cada** rota que altera dados recusa requisições sem token válido, e que nenhuma conta lê ou altera dados de outra.

## Telas deste prompt (só acesso)

Bootstrap 5, JavaScript simples, visual calmo (modo escuro manual ou seguindo o sistema, letra legível, pouca poluição visual, respeito a "reduzir animações"), responsivas, todos os textos traduzíveis, linguagem gentil, acessíveis (contraste, teclado, rótulos).

1. **Entrar:** e-mail primeiro; depois **receber código** (campo para os 6 dígitos, com "pedir outro código"), **entrar com senha** e **esqueci a senha**; caixa **"lembrar este aparelho"**. No rodapé, o texto curto "Cookies e privacidade" (só cookies essenciais).
2. **Aceitar convite:** nome e e-mail (preenchido, se o convite tiver); **sem senha**. A pessoa entra em seguida com o código por e-mail.
3. **Recuperar senha:** pedir o link e definir a nova senha (só para quem tem senha).
4. **Página inicial provisória:** boas-vindas com o nome da pessoa; uma demonstração do componente de títulos (as três Nornas no modo escolhido, com troca de modo, língua e fuso ali mesmo, gravando nas preferências); **"Seus acessos"**: as sessões conectadas, com renomear, desconectar e "desconectar todas as outras"; **criar ou trocar a senha** (opcional); o aviso de que as telas da esteira estão a caminho; sair. Para o administrador, um formulário simples para **gerar convite** e a lista dos convites.

Nenhuma outra tela. As telas da esteira, o primeiro acesso, Huginn, Bragi e as preferências completas são do AR006-PRJ012 e dos módulos seguintes.

## Ganchos para os módulos seguintes

Deixe pontos de encaixe simples, sem implementar o módulo:
- **Pomodoro (AR006-PRJ010-T008):** um serviço interno para registrar um movimento do item (`registro_andamento` com `tipo` = `pomodoro` e `acao_pomodoro_id`), para consultar a fila e para resolver um código; o Pomodoro usa esses serviços diretamente, sem passar pela rede. Também os fechamentos de rotina pelo código único (o planejamento do Pomodoro fecha as rotinas de planejamento que o usuário indicar).
- **Anotações:** a movimentação aceita novas fontes de data (criação de anotações e respostas) sem mudar o núcleo; a busca aceita novas fontes de texto.
- **Google Drive:** eventos de domínio ao criar, ativar, renomear, mover, encerrar e descartar áreas, itens, tarefas e rotinas, para o módulo do Drive criar, renomear e mover as pastas em segundo plano. No núcleo, os eventos não fazem nada.
- **Métricas:** um ponto único onde o módulo de métricas vai se pendurar; no núcleo, nada é registrado.
- **Migração da planilha (AR006-PRJ013):** os serviços aceitam `origem_registro` = `importacao` quando chamados pelo importador, e a atribuição de números e códigos únicos pode seguir uma ordem dada (na migração, os códigos únicos seguem a ordem dos códigos fragmentados).

## Fases

Pare ao fim de cada fase e mostre o que foi feito e como testar.

1. **Esqueleto e base técnica:** git ligado ao repositório e `.gitignore`; **só a pasta `public/` acessível pelo navegador** (VirtualHost ou Alias, mais `.htaccess` de reserva) e o teste disso; projeto Slim 4 + PHP-DI, `.env` (domínio, URL base, banco, SMTP, nome do cookie, cadastro aberto desligado), estrutura pronta para FTP, aplicação dos scripts SQL, multilíngue, CSRF e cookies, tratamento de erros com código neutro, componente de títulos, PHPUnit.
2. **Banco e acesso:** scripts das tabelas do núcleo; contas (sem senha), convites, primeiro administrador, entrar com código por e-mail, senha opcional e recuperação, sessões com nome e desconexão, aviso de novo acesso, limite de tentativas, papéis, separação entre contas, tokens Bearer por comando de linha; telas de acesso e página inicial provisória.
3. **Esteira e API:** códigos (único, fragmentado, histórico, leitura tolerante); áreas, itens, tarefas e passos, registro, "vi hoje", tags, mover; auditoria, desfazer, `Idempotency-Key`, limites de uso; operações da API.
4. **Nota, filas e rotinas:** configuração da prioridade, perfis, prévia, "por que está aqui?", recálculo (por evento e diário); filas, fila curta, modo foco, adiar; rotinas com as 13 frequências, fechamento, oferta de abandono, pausar e retomar; comando agendado.

## Pontos já decididos (12/12/2026)

Respondidos por Guilherme antes deste prompt; não pergunte de novo:
1. **Agrupador e AC vinculada de outra área:** permitido (regra 6a).
2. **Mudar o tipo de um item:** não permitido (regra 6b).
3. **Mês sem o dia:** último dia do mês (regra 34).
4. **Rotinas esquecidas:** escorregadias ficam pendentes, com fator de espera e sem oferta; a oferta fica só nas fixas (regras 35 e 35a).
5. **Servidor:** tem agendamento de tarefas e, ao que tudo indica, SSH. Confirme no plano o que você precisa (aplicar scripts, criar o primeiro administrador, criar tokens, cron).

## Orientação para as telas (AR006-PRJ012)

Não é deste prompt, mas a API deve permitir: na escolha da AC vinculada e do agrupador de um projeto, busca por nome, primeiro os da mesma área e depois "outros mundos", os usados recentemente no topo, e a opção de deixar em branco.

## Fora do escopo

- Telas da esteira, primeiro acesso, Huginn, Bragi, Ting, Ratatosk e preferências completas (AR006-PRJ012 e módulos seguintes).
- Tabelas e regras de anotações, Pomodoro, nuvem, visões, Skald, métricas (cada módulo traz as suas).
- Entrar com Google, 2FA, exportar dados, excluir conta, cobrança e planos pagos.
- Código de acesso por WhatsApp ou SMS (só e-mail por enquanto).
- Tela de tokens e limite por área (v2); servidor MCP (v2); qualquer chamada a IA (v3). **A v1 não faz nenhuma chamada a IA.**
- Notificações e lembretes (v4).
- Traduções para inglês e espanhol (só o pt-BR é entregue).
- Medir o tempo gasto em tarefas; configuração da prioridade por área.

## Critérios de aceite

1. O projeto roda a partir do `.env`, sem endereço fixo no código; os scripts SQL criam o banco do zero e registram os aplicados.
1a. **Só `public/` é acessível pelo navegador**, na máquina de desenvolvimento e no servidor: `/.env`, `/docs/`, `/vendor/`, `/database/` e `/composer.json` são recusados; o `.env` não está no repositório.
2. **Multilíngue:** nenhum texto de interface fixo no código, nem a marca, nem os títulos; uma língua de teste troca todos os textos; um teste falha se houver chave sem tradução em pt-BR; datas e números no formato e no fuso do usuário.
3. **Componente de títulos:** os três modos funcionam (padrão "os dois"), com dica da outra metade e rótulo acessível.
4. **Acesso:** só entra quem tem convite; a conta nasce sem senha e entra com código por e-mail; o código vale 10 minutos, uma vez, só no navegador que o pediu, é anulado por um novo pedido ou por 5 tentativas erradas, e a resposta ao pedido é igual exista ou não o e-mail; a senha é opcional, com recuperação; limite de tentativas; o primeiro administrador é criado pelo caminho combinado. Coberto por testes.
4a. **Sessões:** "lembrar este aparelho" dura 7 dias renovados a cada uso, com teto de 30 dias; sem marcar, termina ao fechar o navegador; o usuário vê, renomeia e desconecta as sessões (uma ou todas as outras), e a desconectada deixa de valer na hora; novo aparelho gera o e-mail de aviso; nenhuma localização é guardada.
5. **Separação:** nenhuma conta lê ou altera dados de outra, por tela ou por token; nem o administrador lê a esteira de ninguém. Coberto por testes.
6. **CSRF:** todas as rotas que alteram dados exigem token válido; a API por token Bearer não aceita cookie de sessão. Coberto por testes.
7. **Códigos:** sequência única por conta sem buracos; números nunca reaproveitados; mover um item ou uma tarefa gera o código novo e o histórico (inclusive dos filhos); a leitura tolerante aceita com e sem zeros e com `#`, acha pelo histórico com aviso, e `AR6-PRJ1` nunca acha `AR6-PRJ10`.
8. **Esteira:** agrupador sem tarefas, nota e prioridade; padrão 1 aplicado e informado; ativar grava a referência; encerrar ou descartar com tarefas abertas exige a decisão; toda mudança na tarefa (inclusive passos) grava `atualizada_em` e movimenta o item; tags não movimentam.
9. **"Vi hoje":** um por item por dia; na tarefa, grava no item dono; não existe em rotinas; pode ser desfeito, e o desfazer não apaga nada.
10. **Nota:** com o perfil Equilíbrio, as notas batem com a planilha (fora o fator de espera, que é novo); os quatro perfis e o personalizado funcionam; a prévia não grava; a mudança grava histórico e recalcula tudo; "por que está aqui?" explica cada fator; só ativos têm nota.
11. **Filas:** ACs e PRJs separadas; rotinas na fila antes de todas as tarefas; ordem das tarefas por nota do item e, dentro do item, prazo e depois criação; tarefas de itens não ativos fora; filtros de energia (nível + sem energia), área e tag; fila curta; modo foco com adiar até o fim do dia local.
12. **Rotinas:** as 13 frequências calculam a próxima realização e o "entra na fila em" pelas regras, no fuso do usuário; o fechamento grava o histórico, a última realização (exceto abandonado), volta a "não feito" e desmarca os passos; "mensalmente" cai no último dia do mês quando o dia não existe; as escorregadias ficam pendentes sem próxima execução, com o fator de espera subindo a nota e o sinal gentil; nas fixas, a oferta de abandono aparece na hora certa e nunca fecha sozinha; retomar com data passada pede a decisão. Coberto por testes com datas fixas.
13. **API:** todas as operações listadas, com os dois códigos nas respostas, erros com código neutro e mensagem traduzida, paginação, `Idempotency-Key` (pedido repetido não cria nada de novo), limites de uso e o identificador da auditoria em toda gravação.
14. **Origem do registro:** `tela` pela sessão, `api` pelo token, definida pelo servidor.
15. **Recálculo diário** roda pelo comando agendado, uma vez por dia por conta, na madrugada do fuso de cada usuário.
16. **Ganchos:** os pontos de encaixe para Pomodoro, anotações, Drive, métricas e migração existem e estão descritos no documento das rotas ou num README curto.
