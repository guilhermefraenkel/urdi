# Prompt de criação do módulo Pomodoro – Urdi Fio

> Para uso no Claude Code. Origem: AR004-PRJ004-T003 (especificação de 10/12/2026). Especificação completa do Pomodoro: "Conversa 20261210 - modelo do Pomodoro.md". Especificação funcional do sistema: "Especificação funcional -v13.md" (AR006-PRJ009-T002). Implementação: AR006-PRJ010-T008, sobre o **núcleo da Urdi já pronto** ("Prompt de criação do núcleo da Urdi -v4.md", AR006-PRJ010-T003).
> **Versão 10 (11/12/2026) – versão atual.** Versões anteriores na mesma pasta (-v2 a -v9).
> - v2: ajustada à rodada 2 de requisitos (AR006-PRJ009-T001): identidade das Nornas, desdobramento de ações, captura rápida para o ROE e recursos para neurodivergentes.
> - v3: sistema multilíngue desde a v1 e endereço configurável.
> - v4: nome do produto **Norna** (no singular), sujeito à pesquisa de marca e domínio (AR006-PRJ009-T010). Se o nome mudar, basta trocar os textos de marca.
> - v5: **nível de energia nas ações** (baixa, média, alta).
> - v6: decisões de 11/12/2026 nas tarefas T011 a T017 do AR006-PRJ009: **títulos nórdicos e alternativos** com preferência de exibição (Huginn, Skald, Muninn, Orvalho) (T015); **Bragi · Ajuda** nas telas (T014); **Ting** para falar com a equipe (T017); **métricas de produto e privacidade** separadas dos indicadores do usuário (T016); **preparação para a IA** da v3: origem do registro, desfazer, captura que cresce (T012 e T013); **roadmap revisto** (T012); **body doubling** como ideia futura (T011).
> - v7: decisões da T006 ("Integração com o Google Drive -v2.md"): itens da esteira passam a ser referenciados pelo **código único** (que nunca muda), não pelo código fragmentado; o **código fragmentado** é mostrado **sem zeros à esquerda** (ex.: `AR4-PRJ4`) e pode mudar quando o item muda de lugar; a API aceita a forma antiga com zeros na leitura. Ações do Pomodoro não têm pasta na nuvem.
> - v8: origem do registro padronizada com o modelo de dados (T007) e a API (T008): `tela` | `api` | `mcp` | `ia` | `importacao`. Operações da API do Pomodoro alinhadas ao catálogo de "API e MCP -v2.md".
> - v9: nome do produto trocado de Norna para **Urdi** (AR6-PRJ9-T10); marca definida por mercado (no Brasil: Urdi, Urdi Fio, Urdi Bifrost), sempre nos arquivos de tradução; endereço de referência urdi.com.br; especificação de referência: \"Especificação funcional -v10.md\".
> - v10: domínio de referência **urdi.app.br** (urdi.com.br já registrado por terceiro); especificação de referência: \"Especificação funcional -v11.md\".
> - v11 (14/12/2026): **o núcleo da Urdi existe** (fases 1 a 4 concluídas em 14/12/2026, no repositório `github.com/guilhermefraenkel/urdi`, pasta `C:\Apache24\htdocs\urdi`). O Pomodoro passa a ser construído **dentro do núcleo**, usando os serviços, componentes e ganchos dele (nova seção "O núcleo da Urdi: o que já existe e como usar"), e não mais como módulo autônomo falando com a esteira pela rede. `usuario_id` passa a `conta_id`. Implementação **por fases**, com commit e parada ao fim de cada uma. Especificação de referência: \"Especificação funcional -v13.md\"; modelo de dados: \"Modelo de dados -v4.md\"; API: \"API e MCP -v3.md\".

---

## Papel e objetivo

Você vai implementar o **módulo Pomodoro** da **Urdi**, sistema de organização pessoal para pessoas neurodivergentes (TDAH, superdotação e outras condições), vendido por assinatura em português, inglês e espanhol. (Nome de trabalho anterior: "Esteira de Produção"; no código e na documentação interna, "esteira" continua designando a fila de itens.) A Urdi organiza a vida em Áreas (AR), Atividades contínuas (AC), Projetos (PRJ), Tarefas (T) e Rotinas (R), com uma fila priorizada por nota.

A Urdi é vendida em dois modelos:
- **Urdi Fio (v1):** o produto-base, que inclui a esteira, anotações, visões, recursos para neurodivergentes, a ajuda (Bragi), o contato com a equipe (Ting) e **este módulo Pomodoro**, com o método descrito aqui ({MS}, UC, 3ATV, ROE).
- **Urdi Bifrost (v2, contratado à parte):** integrações (servidor MCP para várias IAs, ponte com o Midgard). Fora do escopo deste prompt, mas a API deve nascer pronta para ele.

O Pomodoro é a camada de **execução** da Urdi: organiza o dia em blocos cronometrados de ações, registra o que andou e o que fugiu da atenção, e devolve à esteira o sinal de que um item foi tocado.

Princípios do produto, que devem guiar todas as decisões:
1. **Não perder nada do que se pensou em fazer.** Toda ação tem um lugar e um histórico. Nada some sem decisão explícita.
2. **Movimento, não eficiência.** Não se mede o tempo gasto em cada ação. Importa saber se as coisas andaram ou ficaram paradas.
3. **Zero stress.** Sem limites artificiais, sem punição. O que não coube num bloco segue para o próximo e é triado.
4. **A mente que foge também é informação.** As fugas são registradas e analisadas, nunca descartadas sem rastro.
5. **Linguagem gentil.** Nada de vermelho nem de "atrasado", "falhou" ou "vazio" em tom de cobrança. Recomeçar não tem penalidade.
6. **Medir para melhorar a Urdi, nunca para vigiar a pessoa** (novo na v6; seção "Métricas de produto e privacidade").

## Identidade: a Urdi, as três Nornas e os títulos alternativos

A identidade do produto vem da mitologia nórdica. O nome **Urdi** vem de *urdir* (preparar os fios para tecer) e ecoa **Urd**, uma das três Nornas. A Urdi (sempre no feminino: "a Urdi") é a fiandeira que ajuda a pessoa a tecer os próprios fios. Cada ação é um fio. A marca fica só nos arquivos de tradução e é definida por mercado: no Brasil, Urdi; para o inglês, outra marca a definir.

### Títulos e títulos alternativos (novo na v6; detalhe em "Títulos e títulos alternativos -v3.md", T015)
Cada nome da identidade tem três camadas:
| Camada | Exemplo | Traduz? |
|---|---|---|
| **Título** (termo nórdico) | Verdandi | não (nome próprio; exceção: Orvalho, palavra em português, se traduz) |
| **Título alternativo** (nome funcional) | Agora | sim |
| **Descrição** (subtítulo) | o que está sendo | sim |

O usuário escolhe nas preferências **como mostrar os nomes** (código neutro na preferência do usuário):
| Modo | Código | Exemplo |
|---|---|---|
| Os dois (**padrão**) | `both` | **Verdandi** · Agora |
| Só títulos nórdicos | `titles` | **Verdandi** — o que está sendo |
| Só alternativos | `alternatives` | **Agora** |

Regras:
- Um **único componente de interface** monta o nome conforme o modo; nenhuma tela trata isso à mão. Se o componente já existir na Urdi, use-o.
- Nos modos de um nome só, o outro aparece como dica (mouse ou toque longo) e como rótulo acessível. No celular, o modo "os dois" mostra o alternativo em letra menor abaixo.
- Cada nome é uma chave de tradução com título, alternativo e descrição; nada fixo no código.
- Os termos do método ({MS}, UC, 3ATV, ROE, Fuga, Pomodoro) **não** são títulos nórdicos e não seguem o modo.

### Nomes que aparecem no Pomodoro
| Título | Alternativo | Descrição | No Pomodoro |
|---|---|---|---|
| **Skuld** | Planejar | o que será | Planejamento semanal ({MS}), Planejamento do dia (UC e 3ATV), Programação do bloco, Backlog do dia, ROE, Ações Recorrentes |
| **Verdandi** | Agora | o que está sendo | Execução do bloco (modo foco), Pausa e descanso, Fechamento do bloco |
| **Urd** | Como foi | o que foi | Fechamento do dia, Relatórios e indicadores |
| **Huginn** | Captura rápida | o pensamento que voa | o botão flutuante da captura (Fuga dentro do bloco, ROE fora dele) |
| **Skald** | Resumo do dia | a história do seu dia | o texto do Fechamento do dia, em Urd |
| **Muninn** | Histórico do item | a memória do item | o histórico de uma ação (`acao_movimento`) |
| **Orvalho** | Rotinas | o cuidado de todo dia | as rotinas da esteira que o planejamento fecha (R001 e R002) |
| **Bragi** | Ajuda | a palavra que explica | a ajuda contextual e o manual |
| **Ting** | Fale com a gente | onde a gente conversa | o contato com a equipe |

Tabelas, rotas e código seguem os nomes funcionais em português (bloco, acao, roe...). O nome da marca também fica nos arquivos de tradução e configuração, nunca fixo no código.

## Antes de escrever código

1. **O núcleo da Urdi já existe e é a base deste módulo.** Leia o repositório da Urdi (`C:\Apache24\htdocs\urdi`), em especial o `README.md`, o `docs/api.md` (rotas, convenções e a seção "Ganchos para os módulos seguintes") e os documentos em `docs/`. **Siga os padrões que o núcleo já estabeleceu**, não os do Midgard: o Midgard (`C:\Apache24\htdocs\midgard`, só leitura) era a referência só até o núcleo existir.
2. **Stack** (a mesma do núcleo): PHP >= 8.1, Slim 4, PHP-DI 7, MySQL (utf8mb4), Bootstrap 5 e JavaScript simples sem etapa de build, PHPUnit. Scripts SQL numerados em `database/migrations/` (os do núcleo vão de `0001` a `0005`; os do Pomodoro seguem a numeração) aplicados por `php bin/urdi migrar`. Avisos de tempo com a Notification API do navegador e um som **servido pela própria Urdi** (em `public/`).
3. **Só a pasta `public/` é acessível pelo navegador** (regra do núcleo): o som, o CSS e o JavaScript do Pomodoro ficam em `public/assets/`; nada novo fora dela pode ficar exposto.
4. **Componentes comuns:** use os do núcleo (títulos, tradução, CSRF, erros, auditoria, desfazer, eventos, preferências). Os que **ainda não existem** (Huginn, Bragi, registro de eventos de métricas) você cria **de forma reaproveitável pelo resto da Urdi**, como pede cada seção, e diz isso no plano.
5. **Apresente um plano curto** (tabelas, serviços, rotas, telas, componentes novos, ordem das fases) e **espere a aprovação**. Depois implemente **uma fase por vez** (seção "Fases"), faça o commit e o push ao fim de cada uma e pare, com um resumo do que foi feito e como testar.
6. Se algo desta especificação estiver ambíguo, ou parecer discordar do núcleo, pergunte. Não invente regra de negócio.

## O núcleo da Urdi: o que já existe e como usar (novo na v11)

| Precisa de | Use o núcleo |
|---|---|
| Ligar uma ação a um item da esteira | o **código único**, resolvido por `Codigos::resolver()` (leitura tolerante: `#12`, `12`, `AR4-PRJ4`, `AR004-PRJ004`; comparação do código inteiro) |
| Registrar que um item andou (regra 17) | `Registro::registrarPomodoro($codigo, $acaoPomodoroId)`: grava a linha `pomodoro` no registro de andamento e movimenta o item |
| Consultar a fila da esteira (passo 4 da programação) | `Filas::tarefas()` e `Filas::proximo()`, com os mesmos filtros (energia: o nível e as sem energia; área; tag) |
| Fechar as rotinas de planejamento (regra 4) | `Rotinas::fechar('#12', [...])`, pelo código único guardado nos parâmetros |
| Promover do ROE (regra 20) | os serviços `Tarefas::criar` (exige item dono: AC ou projeto) e `Itens::criar` (exige área), com as mesmas validações e erros da esteira |
| Desfazer (regra 23) | `Auditoria::registrarDesfazivel('acao', fn)`: ensine o núcleo a desfazer as ações do Pomodoro; o desfazer nunca apaga |
| Avisar outros módulos | `Eventos` (eventos de domínio), se o Pomodoro precisar publicar algo |
| Origem do registro | o `Contexto` do núcleo já sabe a porta de entrada (`tela` ou `api`); não aceite o campo vindo do cliente |
| Separação entre contas | a camada comum do núcleo (`conta_id` em toda tabela e toda consulta); pedido de outra conta responde "não encontrado" |
| Dia, semana e fuso | o relógio da conta do núcleo: "hoje" e a semana (segunda a domingo) no fuso da pessoa |
| Textos e nomes | o `Tradutor` (JSON em `lang/pt-BR/`, um arquivo novo `pomodoro.json`) e o componente de **títulos** (PHP e `public/assets/js/titulos.js`) |
| Preferências | a tabela `preferencia` do núcleo já tem `modo_nomes`, `reduzir_animacoes`, `celebracao` e `ajudar_melhorar` |
| API | as duas portas do núcleo: **`/api/v1`** (token Bearer, origem `api`) e **`/app/v1`** (telas: sessão + CSRF, origem `tela`), com os middlewares de idempotência, limite de uso e erros já prontos |
| Navegação | o núcleo só tem a página inicial provisória: ponha nela um link para o Pomodoro. A navegação completa da Urdi é do AR006-PRJ012 |

## Multilíngue (obrigatório desde a v1)

Línguas do produto: **português do Brasil, inglês e espanhol**; outras entram com novos arquivos de tradução. Só o **pt-BR** precisa estar traduzido agora.

1. **Nenhum texto de interface fixo no código** (PHP, templates, JavaScript, e-mails, erros, validação, avisos de tempo, títulos e alternativos, fichas de ajuda). Chaves estáveis (ex.: `pomodoro.bloco.encerrar_antes`).
2. **pt-BR é a língua padrão** e a de reserva.
3. **Cada usuário escolhe sua língua** (campo `idioma`, ex.: `pt-BR`).
4. **Valores fixos gravados como códigos neutros** e traduzidos só na exibição: lugar da ação, origem, origem do registro, marca de fechamento, encerramento, desfecho da {MS}, avaliação de UC e 3ATV, tipo de pausa, nível de energia, modo de exibição dos nomes, nomes de eventos de métricas.
5. **O que o usuário escreve não se traduz:** textos de ações, {MS}, UC, 3ATV, Ações Recorrentes.
6. **Datas, horas e números** no formato da língua do usuário; guardadas de forma neutra e convertidas para o **fuso horário do usuário** (`fuso_horario`).
7. **A semana do método é de segunda a domingo** em qualquer língua.
8. **Avisos e sons**: o texto da notificação vem da tradução.
9. Na API, mensagens para humanos na língua do usuário; códigos e campos sempre neutros.

## Glossário

| Termo | Significado |
|---|---|
| {MS} Meta da Semana | Meta abstrata da semana (segunda a domingo). Não se mede nem se ajusta. Desfecho: Concluída, Mantida ou Abandonada |
| [UC] Única Coisa | O inegociável do dia |
| [3ATV] 3 atividades | Três atividades importantes, mas negociáveis. Podem ou não estar ligadas à UC |
| Ação | Unidade de execução. Pode ligar-se a vetores ({MS}, UC, 3ATV), a um item da esteira, aos dois ou a nada |
| Ação-mãe e ações-filhas | Uma ação pode se **desdobrar** em várias ações-filhas, formando uma árvore |
| Nível de energia | Quanta energia a ação pede: **baixa**, **média** ou **alta**. Opcional |
| Bloco | Período cronometrado de execução, com um conjunto de ações |
| Origem no bloco | **Programada** ou **Fuga** (surgiu durante a execução) |
| Marca de fechamento | **Concluída**, **Andou** ou **Não tocada** |
| Backlog do dia | Lista de ações reservadas para blocos posteriores do dia |
| ROE | Repositório de Oportunidades de Expansão: guarda ações sem prazo, para "marinar". Sem revisão obrigatória. Destino da captura fora do bloco |
| Captura rápida (Huginn) | Campo único, sempre à mão em qualquer tela, para registrar uma ideia sem classificar |
| Espurgo | Descarte seletivo de itens do ROE. O histórico é mantido |
| Promoção | Transformar uma oportunidade do ROE em tarefa (pede um item dono) ou PRJ (pede uma área) da esteira |
| Ações Recorrentes | Ações formais e leves que entram sozinhas no 1º bloco do dia. **Não** são rotinas da esteira (Orvalho) |
| Origem do registro | Quem gravou: **tela** (o usuário nas telas), **api** (integração por token), **mcp** (IA externa pela Urdi Bifrost, v2), **ia** (a Urdi que conversa, v3) ou **importacao** (migração). Novo na v6; códigos da v8 |

Os termos do glossário também passam pelos arquivos de tradução.

## Modelo de dados (proposta; ajuste aos padrões do repositório)

Todas as tabelas têm `conta_id` (convenção do núcleo) e carimbos de criação e atualização. **Preparação para colaboração:** todo registro guarda o dono (`conta_id`) e quem criou e quem alterou por último (`criado_por`, `alterado_por`). Não implemente telas nem permissões de colaboração agora.

**Preparação multilíngue:** a conta do núcleo já tem `idioma` e `fuso_horario`, e a `preferencia` já tem `modo_nomes` e `ajudar_melhorar`: não os recrie. Códigos neutros, utf8mb4 em todo o banco.

- **parametros_pomodoro**: `x_execucao_min` (padrão 25), `y_pausa_min` (5), `z_descanso_min` (15), `n_blocos_ate_descanso` (4), `rotina_planejamento_semanal_id` e `rotina_planejamento_diario_id` (opcionais; código único das rotinas que o planejamento fecha).
- **meta_semana**: `id`, `texto`, `criada_em`.
- **semana**: `id`, `inicio` (segunda), `meta_semana_id`, `desfecho` (em_aberto | concluida | mantida | abandonada), `avaliada_em`.
- **vetor_dia**: `id`, `data`, `tipo` (uc | atv), `ordem` (1–3 para 3ATV), `texto`, `uc_id` (opcional), `avaliacao` (atendi | parcial | nao_atendi | null), `avaliada_em`.
- **acao**: `id`, `texto`, `criada_em`, `origem_inicial` (programada | fuga | recorrente | backlog | roe | captura), `acao_pai_id` (nullable), `item_esteira_id` (nullable; código único do item), `energia` (baixa | media | alta | null), `lugar` (bloco | backlog_dia | roe | concluida | descartada | promovida | desdobrada), `backlog_data`, `promovida_para_id` (nullable; código único do item criado), `espurgada` (bool), **`origem_registro` (tela | api | mcp | ia | importacao; padrão tela)**.
- **acao_vetor**: `acao_id`, `tipo` (ms | uc | atv), `vetor_id`.
- **bloco**: `id`, `data`, `sequencia_no_dia`, `inicio`, `fim_previsto`, `fim_real`, `encerramento` (antes | no_tempo | estendido), `vazio` (bool), **`origem_registro`**.
- **pausa**: `id`, `bloco_id`, `tipo` (curta | longa), `inicio`, `fim_previsto`, `fim_real`, `encerramento`.
- **bloco_acao**: `bloco_id`, `acao_id`, `origem` (programada | fuga), `nasceu_fuga` (bool), `marca` (concluida | andou | nao_tocada | null), `marcada_em`.
- **acao_movimento**: `acao_id`, `datahora`, `de`, `para`, `bloco_id` (nullable), `observacao`, **`origem_registro`**, **`desfeito_em` (nullable)**, **`desfaz_movimento_id` (nullable)**.
- **acao_recorrente**: `id`, `texto`, `ativa`, `ordem`, `item_esteira_id` (opcional; código único), `energia` (opcional).

A `data` de blocos, vetores e backlog é a data local do usuário no momento do evento.

## Códigos dos itens da esteira (novo na v7; detalhe em "Integração com o Google Drive -v2.md", T006)

- Todo item da esteira tem dois códigos (Especificação funcional, seção 2):
  - **código único**: número sequencial por usuário (ex.: `#1234`). **Nunca muda.** É o que o Pomodoro grava (`item_esteira_id`, `promovida_para_id`) e o que a API e as integrações usam.
  - **código fragmentado**: mostra de onde o item vem (ex.: `AR4-PRJ4`, `AR5-PRJ8-T1`, `AR4-AC1-R1`), **sem zeros à esquerda** (decidido em 11/12/2026). Muda quando o item muda de lugar. **Nunca é gravado** pelo Pomodoro: é montado na exibição, a partir do item.
- Na interface, o código do item aparece conforme a **notação escolhida pelo usuário** (fragmentado, único ou sem código; padrão sem código).
- **Leitura tolerante:** onde a API ou a interface receber um código fragmentado digitado (ex.: na criação de micro-ação ou na promoção), aceite também a forma antiga com zeros (`AR004-PRJ004` = `AR4-PRJ4`) e converta para o código único antes de gravar. A comparação é sempre do **código inteiro** (`AR6-PRJ1` não pode casar com `AR6-PRJ10`).
- **Pastas na nuvem:** ações do Pomodoro **não têm pasta**. A pasta pertence ao item da esteira; quando uma ação é promovida a tarefa, a própria esteira cria a subpasta da tarefa (regra da T006). O Pomodoro não chama a nuvem.

## Regras de negócio

### Vetores
1. A {MS} é definida na segunda. Na segunda seguinte, a anterior recebe o desfecho, gravado **na semana a que pertence**. Até lá, o desfecho é "em aberto".
2. UC e 3ATV são definidas a cada dia. Antes de definir os do dia, avalia-se **cada elemento** do dia anterior: atendi, parcial ou não atendi.
3. No sábado e no domingo, UC e 3ATV são opcionais. Dia sem UC **não** conta como "não atendido".
4. Integração desejável: as telas de planejamento podem fechar, pelo serviço de rotinas do núcleo (`Rotinas::fechar`), os agendamentos das rotinas (Orvalho) que o usuário indicar nos parâmetros, pelo código único. No caso de Guilherme, hoje `AR4-AC1-R1` (avaliar a {MS}, semanal na segunda) e `AR4-AC1-R2` (definir UC e 3ATV, diária antes das 09:00). Nada fixo no código.

### Relógio
5. O bloco dura X minutos e é seguido de uma pausa curta de Y minutos. A cada N blocos, a pausa é um descanso longo de Z minutos.
6. O sistema cronometra e **avisa** quando o tempo regulamentar de um bloco ou pausa acaba. O aviso não encerra nada: o usuário pode **encerrar antes ou estender**.
7. Registre `fim_real` e `encerramento` de blocos e pausas. **Não** registre tempo por ação.

### Programação do bloco: assistente em sequência
8. A programação é um passo a passo, nesta ordem:
   1. **Triagem obrigatória** das ações vindas do bloco anterior (não concluídas e fugas). No **1º bloco do dia**, entram as sobras e fugas do último bloco do dia anterior e as sobras do Backlog do dia anterior. Destinos: **fica no bloco**, **Backlog do dia**, **ROE**, **desdobrar** (8a) ou **descartada**. Não se avança com ação sem destino.
   2. **Ações Recorrentes** (só no 1º bloco do dia): executar ou descartar no dia.
   3. **Backlog do dia**: puxar ações para o bloco.
   4. **Fila da esteira**: consultar a fila (pelo serviço `Filas` do núcleo) e criar micro-ações ligadas a um item (`item_esteira_id`).
   5. **ROE**: consulta livre; puxar ações para o bloco.
9. Os vetores do dia (UC, 3ATV) e a {MS} ficam visíveis durante toda a programação e a execução.
10. Não há limite de ações por bloco.

### Desdobramento de ações
8a. Qualquer ação aberta (no bloco, no Backlog do dia ou no ROE) pode ser **desdobrada** em ações-filhas, a qualquer momento.
   - Cada filha é uma ação completa e herda da mãe o `item_esteira_id`, os vetores e o nível de energia (o usuário pode mudar).
   - As filhas podem ser desdobradas de novo, formando uma árvore.
   - A mãe sai de circulação (`lugar` = desdobrada) e mostra o andamento das filhas (ex.: 2 de 5 concluídas).
   - Quando todas as filhas estiverem concluídas ou descartadas, o sistema **sugere** concluir a mãe; o usuário confirma.
   - O desdobramento é registrado em `acao_movimento`; cada filha nasce com movimento próprio.
   - Nos indicadores, contam as filhas.

### Nível de energia
8b. Cada ação pode ter energia **baixa**, **média** ou **alta**.
   - **A ação nasce sem energia** (null), inclusive capturas e fugas.
   - **Herança:** micro-ação de uma **tarefa** com energia herda a energia da tarefa; ação gerada de Ação Recorrente com energia herda; filha herda da mãe. O usuário pode mudar.
   - **Filtro por energia** no Backlog do dia, na fila da esteira e no ROE: um nível mostra as ações daquele nível **e as sem energia**.
   - Energia aparece de forma discreta, sem cor de alerta.
   - **A energia não entra em nenhuma regra de prioridade nem nos indicadores.**

### Execução
11. Durante a execução, o usuário marca as ações **Concluídas** (`lugar` = concluida), com **celebração discreta**.
12. Huginn registra **fugas** sem tirar o foco: a ação nasce com origem Fuga no bloco atual.
13. A programação pode ser alterada a qualquer momento. Uma fuga trazida para a execução passa a Programada no mesmo bloco, com `nasceu_fuga` = true.

### Captura rápida (Huginn) fora do bloco
13a. Fora de um bloco em execução, Huginn (botão flutuante em todas as telas, no celular e no computador, com atalho de teclado como extra) cria uma ação com `origem_inicial` = captura e `lugar` = roe. Dentro de um bloco em execução, a captura registra Fuga (regra 12).
13b. **Preparação para a v3 (novo na v6):** o campo da captura deve ser construído de forma que, na v3, possa receber também um **pedido à Urdi** (texto primeiro, áudio depois) em vez de só uma ideia. Na v1, ele só captura; não implemente IA.

### Fechamento do bloco
14. Ao encerrar o bloco, cada ação programada não concluída recebe **Andou** ou **Não tocada**.
15. Bloco sem Concluída e sem Andou recebe a marca de bloco sem movimento (`vazio` = true), com rótulo neutro ("bloco sem movimento"), nunca em vermelho.
16. Não concluídas e fugas seguem para a triagem do próximo bloco. As do último bloco do dia vão para o 1º bloco do dia seguinte.

### Movimento na esteira
17. Quando uma ação ligada a um item da esteira recebe **Concluída** ou **Andou**, o módulo registra um movimento desse item na data (`Registro::registrarPomodoro` do núcleo). Programar sem tocar **não** movimenta.

### ROE
18. O ROE não tem revisão obrigatória.
19. **Espurgo**: descartar uma ou várias oportunidades de uma vez (`lugar` = descartada, `espurgada` = true). Histórico mantido.
20. **Promoção**: transformar em tarefa (exige o item dono) ou em PRJ (exige a área), pelos serviços `Tarefas::criar` e `Itens::criar` do núcleo. `lugar` = promovida, com `promovida_para_id`. Na promoção a tarefa, a energia da ação passa para a tarefa.

### Histórico (Muninn)
21. Toda mudança de lugar ou de marca gera uma linha em `acao_movimento`. Nada é apagado fisicamente. Na interface, o histórico de uma ação aparece com o nome Muninn (seguindo o modo de exibição dos nomes).

### Origem do registro e desfazer (novo na v6; preparação para a v3, T012)
22. Toda ação, bloco e movimento guarda a **origem do registro**: `tela`, `api`, `mcp`, `ia` ou `importacao` (definida pelo servidor conforme a porta de entrada, nunca pelo cliente). Na v1, as telas gravam `tela` e a API por token grava `api`; `mcp` e `ia` ficam reservados para a v2 e a v3.
23. **Desfazer** (pelo mecanismo do núcleo, `Auditoria::registrarDesfazivel`): a API e o serviço de ações oferecem desfazer o último movimento de uma ação (registrando um novo movimento que aponta o desfeito; nada é apagado). Na v1, a interface oferece desfazer logo após a captura e após mover uma ação na triagem (um aviso discreto "desfazer" por alguns segundos). Na v3, a IA usará o mesmo mecanismo para o que gravar direto.

## Indicadores

Fórmulas:
- **Taxa de execução** = concluídas ÷ programadas
- **Taxa de fuga** = fugas ÷ programadas
- **Taxa de dispersão de atenção** = fugas ÷ (concluídas + andaram)
- **Taxa de espurgo** = espurgados no período ÷ (tamanho do ROE no início do período + entradas no ROE no período)

Regras de contagem:
- "Programadas" conta **todas as passagens**: uma ação que atravessa 5 blocos conta 5 vezes.
- Uma fuga trazida para o bloco seguinte conta como fuga no bloco de origem e como programada no bloco seguinte.
- Ações desdobradas: contam as filhas; a mãe desdobrada não conta.
- Capturas fora do bloco contam como entradas no ROE, não como fugas.
- O nível de energia e a origem do registro não alteram nenhuma contagem. Movimentos desfeitos não contam.
- Taxas da semana e do mês pelos **totais** do período, não pela média das taxas diárias.
- Semana = **segunda a domingo**; períodos contados no fuso do usuário.
- Denominador zero: exiba "—" com o aviso discreto correspondente.
- **Item parado** = item ativo da esteira sem movimento há mais de **30 dias**. Só entra no indicador e numa lista "quer retomar?".
- Números no formato da língua do usuário.

| Conjunto | Indicadores | Bloco | Dia | Semana | Mês |
|---|---|---|---|---|---|
| Núcleo | programadas · concluídas · andaram · fugas · taxa de execução · taxa de fuga · taxa de dispersão | ✓ | ✓ | ✓ | ✓ |
| Blocos | quantidade de blocos · blocos sem movimento | marca | ✓ | ✓ | ✓ |
| Calibração | % de blocos encerrados antes / no tempo / estendidos · duração real média de execução, pausa e descanso comparada a X, Y e Z | encerramento e duração real | ✓ | ✓ | ✓ |
| Esteira | itens tocados (distintos) · itens parados (> 30 dias) | | ✓ | ✓ | ✓ |
| ROE | tamanho · entradas (incluindo capturas) · espurgos · taxa de espurgo · variação em relação ao período anterior | | ✓ | ✓ | ✓ |
| Dia | UC e 3ATV: atendida, parcial, não atendida | | ✓ | total + detalhe | total |
| Meta | {MS} | | | {MS} vigente + desfecho | concluídas · mantidas · abandonadas · semanas até concluir ou abandonar |

A semana só é considerada **fechada** depois que o desfecho da {MS} é registrado.

**Os indicadores são dados do usuário, para o usuário** (ver a seção seguinte): ficam enquanto a conta existir e entram na exportação de dados.

## Métricas de produto e privacidade (novo na v6; detalhe em "Métricas de uso e LGPD -v2.md", T016)

Não confunda duas coisas:
| | Indicadores do Pomodoro | Métricas de produto |
|---|---|---|
| Para quem | o usuário (Urd) | a equipe da Urdi (painel do administrador) |
| O que são | as taxas e contagens acima, com os textos do usuário | registros anônimos de uso ("iniciou bloco", "encerrou antes") |
| Quanto tempo | enquanto a conta existir; entram na exportação | eventos com pseudônimo por 90 dias, depois anonimizados ou apagados (regra da Urdi) |
| Pode desligar? | não (é o produto) | sim: preferência "Ajudar a melhorar a Urdi" (padrão ligada) |

Regras para o módulo:
1. Use o **registro de eventos da Urdi** (próprio, nomes de eventos como códigos neutros). **O núcleo ainda não tem** (só tem os eventos de domínio e o gancho de métricas): crie-o aqui, de forma reaproveitável, em esquema separado do banco, com o pseudônimo por conta guardado à parte (Modelo de dados -v4, seção 11: `pseudonimo`, `evento_recente`, `erro_tecnico`). A anonimização aos 90 dias e o painel do administrador ficam para o módulo de métricas.
2. Eventos do Pomodoro (sugestão): `pomodoro.bloco_iniciado`, `pomodoro.bloco_encerrado` (com `antes` | `no_tempo` | `estendido`), `pomodoro.pausa_encerrada`, `pomodoro.captura` (dentro ou fora do bloco), `pomodoro.acao_desdobrada`, `pomodoro.triagem_concluida`, `pomodoro.filtro_energia`, `pomodoro.parametros_alterados` (valores de X, Y, Z, N), `pomodoro.ms_definida`, `pomodoro.uc_definida`, `pomodoro.fechamento_dia_aberto`, `pomodoro.desfazer`.
3. **Nunca** inclua nos eventos o texto das ações, da {MS}, da UC, das 3ATV ou das Ações Recorrentes, nem o código (único ou fragmentado) do item da esteira.
4. Com "Ajudar a melhorar a Urdi" desligada, nenhum evento de uso do usuário é gravado (só os técnicos: erros).
5. **Nenhum script de terceiros** (análise, fontes externas, rastreadores) nas telas do Pomodoro. **Só cookies essenciais** (sessão e CSRF). O som de aviso é servido pela própria Urdi.
6. Nenhuma métrica tenta inferir condição, saúde, humor ou produtividade do usuário.

## Telas

Agrupadas pelas três Nornas (nomes no modo de exibição escolhido).

**Skuld · Planejar – o que será**
1. **Planejamento semanal**: avaliar a {MS} anterior e definir a nova (ou manter).
2. **Planejamento do dia**: avaliar cada UC e 3ATV do dia anterior; definir UC e 3ATV do dia; opcionalmente ligar 3ATV à UC.
3. **Programação do bloco**: assistente de 5 passos (regra 8), com desdobrar e **filtro por energia** nos passos 3 a 5.
4. **Backlog do dia** e **ROE**: listar, filtrar (inclusive por energia), mover, desdobrar, definir energia; no ROE, espurgo em lote e promoção. Ações desdobradas em árvore.
5. **Ações Recorrentes**: cadastro, ordem, energia, ativar ou desativar.

**Verdandi · Agora – o que está sendo**
6. **Execução do bloco (modo foco)**: cronômetro em destaque; vetores visíveis; Programadas (com energia discreta) com marcação de Concluída; Huginn para Fuga; mover fuga para a execução; desdobrar; encerrar antes e estender. Interface enxuta.
7. **Fechamento do bloco**: marcar Andou ou Não tocada; resumo do bloco (incluindo bloco sem movimento, em tom neutro).
8. **Pausa e descanso**: cronômetro com aviso; encerrar antes ou estender.

**Urd · Como foi – o que foi**
9. **Fechamento do dia (Skald · Resumo do dia)**: resumo curto do que andou (ações concluídas e que andaram, itens da esteira tocados), em tom de reconhecimento. Disponível a qualquer momento e oferecido ao abrir a Urdi no dia seguinte ("ver como foi ontem?").
10. **Relatórios**: bloco, dia, semana e mês, com a tabela de indicadores e a lista de itens parados ("quer retomar?"). Tabelas na v1; indicadores gráficos na versão de relatórios.
11. **Histórico de uma ação (Muninn)**: acessível a partir de qualquer ação.

**Configurações**
12. **Parâmetros**: X, Y, Z e N.
13. **Língua, fuso horário e como mostrar os nomes** (se a tela de preferências da Urdi ainda não existir, inclua aqui).

### Ajuda: Bragi (novo na v6; detalhe em "Ajuda contextual e manual -v2.md", T014)
- Toda tela do Pomodoro tem o **"?"** discreto no cabeçalho, que abre o painel lateral de Bragi (no celular, folha de baixo) com a ficha daquela tela, sem sair do que se está fazendo. No pé do painel: "abrir no manual", busca e "falar com a equipe" (Ting).
- **Dica de conceito ("i")** ao lado de: Fuga, Andou, Não tocada, Espurgo, Promoção, taxa de execução, taxa de fuga, taxa de dispersão, taxa de espurgo, bloco sem movimento, energia, Ações Recorrentes, {MS}, UC, 3ATV, ROE.
- **Telas vazias que ensinam**: ROE, Backlog do dia, Ações Recorrentes e Relatórios sem dados explicam o que vai ali, com um exemplo e o botão para criar o primeiro item.
- **Dica na primeira visita** a cada tela, uma vez só, dispensável. **Exceção: durante um bloco em execução, nenhuma dica abre sozinha**; fica só o "?".
- As fichas ficam em **arquivos Markdown** (um por ficha e língua, com chave estável no cabeçalho). O módulo precisa só referenciar as chaves; crie fichas provisórias em pt-BR para cada tela e conceito do Pomodoro, para Guilherme revisar.
- Na ajuda e no manual, os nomes aparecem **sempre nos dois**, em qualquer modo.

### Falar com a equipe: Ting (novo na v6; detalhe em "Ting e Ratatosk - comunicação com a equipe -v4.md", T017)
- O módulo não implementa o Ting (ele ainda não existe na Urdi). Deixe o ponto de entrada **preparado mas escondido** até o Ting existir; quando existir, ele aparece no painel de Bragi, passando como **contexto opcional** a tela do Pomodoro em que o usuário estava (sem nenhum dado das ações).

Requisitos de interface para todas as telas:
- Funcionar bem no celular e no computador.
- **Huginn** sempre à mão (botão flutuante; um campo e Enter): Fuga durante o bloco, ROE fora dele.
- **Visual calmo**: modo escuro, letra legível, pouca poluição visual, opção de reduzir animações.
- **Linguagem gentil**: sem vermelho para atrasos ou falhas.
- **Todos os textos traduzíveis**, com folga no layout.
- Nomes da identidade pelo componente único de títulos.

## API (mínimo)

Nas duas portas do núcleo: `/api/v1` (token) e `/app/v1` (telas).

Exponha operações REST para tudo o que as telas fazem, pensando também na **Urdi Bifrost** (v2) e na **conversa com a Urdi** (v3): iniciar, encerrar ou estender bloco; adicionar ação programada; registrar fuga; captura para o ROE; desdobrar ação; definir energia; marcar ação; triar ação; **desfazer o último movimento**; listar Backlog e ROE (com árvore e filtro por energia); espurgar; promover; definir e avaliar {MS}, UC e 3ATV; fechamento do dia; consultar indicadores por período; consultar o histórico de uma ação.

- A **origem do registro** é definida pelo servidor conforme a porta: `tela` (sessão), `api` (token), `mcp` (v2), `ia` (v3).
- Use os nomes e as convenções do catálogo de "API e MCP -v2.md" (T008), seção 3.7: `/api/v1`, código único com leitura tolerante, erros com código neutro, `Idempotency-Key` nas criações, limites de uso, `desfazer`.
- Operações com nomes e descrições claros, porque serão usadas por IAs.
- Códigos neutros nos dados; mensagens para humanos na língua do usuário (ou `Accept-Language`).

## Segurança: proteção CSRF obrigatória

O Midgard tem hoje uma falha: os formulários não têm proteção CSRF (correção em andamento no AR004-PRJ007). **A Urdi e o Pomodoro não podem nascer com essa falha.**

1. Toda rota que altera dados (POST, PUT, PATCH, DELETE) exige token CSRF válido, em formulários e em chamadas por JavaScript (cabeçalho `X-CSRF-Token`).
2. Use a proteção CSRF **do núcleo** (middleware próprio, token ligado ao navegador ou à sessão); não crie outra.
3. Token por sessão, renovado no login, validado no servidor. Sem token ou com token inválido: 403, nada gravado.
4. Cookies de sessão com `HttpOnly`, `Secure` e `SameSite=Lax` (ou `Strict`). São os únicos cookies do módulo.
5. Rotas GET nunca alteram estado.
6. A API das integrações autentica por token Bearer, não por cookie. Nessas rotas o CSRF não se aplica, mas elas não aceitam o cookie de sessão.
7. Testes automatizados confirmam que cada rota que altera dados recusa requisições sem token válido.

## Fases (novo na v11)

Pare ao fim de cada fase, faça o commit e o push, e mostre o que foi feito e como testar.

1. **Banco e regras:** scripts SQL do Pomodoro; serviços de vetores, ações (com desdobramento, energia, lugar e `acao_movimento`), blocos e pausas, triagem, ROE (espurgo e promoção pelos serviços do núcleo), Ações Recorrentes, parâmetros; ligação com o núcleo (código único, movimento do item, fila, fechamento das rotinas de planejamento, desfazer). Testes das regras.
2. **API:** as operações da seção "API (mínimo)" nas duas portas, com origem, idempotência, erros neutros e CSRF nas telas. Atualize o `docs/api.md`.
3. **Telas:** Skuld, Verdandi e Urd do Pomodoro (seção "Telas"), com o componente de títulos, a **captura Huginn** (botão flutuante, reaproveitável pela Urdi inteira), a **ajuda Bragi** mínima e reaproveitável (o "?" com a ficha da tela, o "i" dos conceitos, telas vazias que ensinam, dica da primeira visita usando a tabela `dica_vista` do núcleo, fichas provisórias em Markdown) e o link na página inicial provisória.
4. **Indicadores e métricas:** os indicadores (tabelas em Urd, fechamento do dia Skald, itens parados) e o registro de eventos de métricas reaproveitável.

## Fora do escopo

- Medir o tempo gasto por ação.
- Limitar a quantidade de ações por bloco.
- Revisão obrigatória do ROE.
- Transformar Ações Recorrentes em rotinas da esteira.
- Usar a energia na prioridade ou nos indicadores.
- Telas e permissões de colaboração (o modelo só fica preparado).
- Traduções para inglês e espanhol (só o pt-BR é entregue).
- Implementar o Ting, o painel de métricas do administrador e o manual navegável (são da Urdi; o módulo só usa os pontos de entrada).
- **Roadmap revisto em 11/12/2026 (T012):**
  - **v2 (Urdi Bifrost):** servidor MCP e integração com o Midgard.
  - **v3:** a Urdi conversa com o usuário (IA): captura que vira "pedido à Urdi", operações do Pomodoro por conversa, texto e depois áudio. A v1 só prepara (origem do registro, desfazer, API clara).
  - **v4:** relatórios e indicadores gráficos; notificações além do aviso de tempo do bloco e da pausa.
  - **v5 e v6:** apps (app da Urdi e app do Pomodoro).
  - **v7 a v9:** colaboração, incluindo o **body doubling** no Pomodoro (T011): blocos em salas com presença compartilhada, marcadores de ações feitas ou tocadas (só números por padrão), vídeo ou só chat. Ver "Body doubling no Pomodoro -v1.md".

## Critérios de aceite

1. Um dia completo pode ser operado: planejamento do dia → 1º bloco (com recorrentes e sobras de ontem) → execução com fugas → fechamento → pausa → 2º bloco com triagem obrigatória → fechamento do dia.
2. Nenhuma ação desaparece: toda ação tem um lugar, e toda mudança está em `acao_movimento`.
3. A triagem não permite avançar com ação sem destino.
4. O sistema avisa no tempo regulamentar e permite encerrar antes ou estender, registrando o encerramento.
5. Ação ligada a um item da esteira, marcada Concluída ou Andou, gera o movimento do item. Ação apenas programada não gera.
6. Bloco sem Concluída e sem Andou recebe a marca de bloco sem movimento, em tom neutro.
7. Os indicadores batem com as fórmulas, com taxas pelos totais e períodos no fuso do usuário; movimentos desfeitos não contam.
8. Espurgo e promoção funcionam a partir do ROE e mantêm o histórico.
9. Uma ação pode ser desdobrada em filhas (e as filhas de novo); a mãe mostra o andamento e só é concluída com confirmação.
10. Huginn fora do bloco grava no ROE; dentro do bloco, grava Fuga.
11. **Energia:** nasce sem energia; herança correta; filtro mostra o nível e as sem energia; não altera prioridade nem indicadores.
12. **Multilíngue:** nenhum texto de interface fixo no código, nem o nome da marca, nem títulos e alternativos; uma língua de teste troca todos os textos; códigos neutros; datas e números na língua do usuário.
13. Domínio e URL base vêm do `.env`.
14. Testes automatizados cobrem as regras 8, 8a, 8b, 13–17, 13a, 22 e 23, as fórmulas dos indicadores e a ausência de textos sem tradução. **Os testes do núcleo continuam passando.**
15. Todas as rotas que alteram dados exigem token CSRF válido; a API por token Bearer não aceita cookie de sessão.
16. **Nomes (novo):** os três modos de exibição funcionam em todas as telas do Pomodoro pelo componente único; padrão "os dois"; dica com a outra metade e rótulo acessível.
17. **Bragi (novo):** toda tela tem o "?" com a ficha da tela; os conceitos listados têm "i"; telas vazias ensinam; a dica da primeira visita aparece uma vez e **nunca abre sozinha durante um bloco em execução**.
18. **Métricas (novo):** os eventos do Pomodoro são gravados pelo registro de eventos, sem nenhum texto do usuário nem código de item; com "Ajudar a melhorar a Urdi" desligada, nenhum evento de uso é gravado; não há script de terceiros nem cookie além dos essenciais.
19. **Origem e desfazer (novo):** ações, blocos e movimentos guardam a origem do registro; desfazer cria um movimento novo, não apaga nada, e o movimento desfeito sai dos indicadores.
20. **Códigos (novo na v7):** ações, Ações Recorrentes e promoções gravam o código único do item; mover um item na esteira (mudando seu código fragmentado) não quebra nenhuma ligação do Pomodoro; a API aceita códigos fragmentados com e sem zeros e os converte para o código único; a comparação é do código inteiro.
21. **Núcleo (novo na v11):** o Pomodoro usa os serviços do núcleo para código único, movimento do item, fila, rotinas, promoção e desfazer, sem chamar a própria API pela rede nem acessar as tabelas da esteira por fora dos serviços; só `public/` continua acessível pelo navegador; separação entre contas coberta por testes.
