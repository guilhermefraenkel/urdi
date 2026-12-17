# Urdi Fio (v1) · Especificação funcional

Tarefa: AR006-PRJ009-T002, revista e fechada na AR6-PRJ9-T9 (AR006-PRJ009-T009) · Projeto: AR006-PRJ009 – Esteira – Especificação e modelo de dados
**Versão 14 (14/12/2026) – versão atual, inclui a v1.1.** Versões anteriores na mesma pasta (-v1 a -v13).
Novidades da v14 (decisões de Guilherme em 14/12/2026, no AR6-PRJ14 – Urdi – v1.1): a **v1 está codificada e publicada**; os ajustes novos formam a **v1.1**, que entra no roadmap (1.6, 11). A v1.1 traz duas **frequências fixas mensais**, **"mensalmente no dia X"** e **"mensalmente antes do dia X"** (4.1, 4.3, 4.5), e a **antecedência configurável** (segundo parâmetro, padrão 7 dias) nas frequências "antes do dia X", inclusive na semanal, que antes entrava na fila sempre 7 dias antes (2.7, 4.1, 4.3, 5.6). O total de tipos de frequência passa de 13 para 15. Origem: a rotina "Pagar contas" de Guilherme, no dia 6 de cada mês.
**Versão 13 (12/12/2026).**
Novidades da v13 (decisões de Guilherme em 12/12/2026, na AR6-PRJ10-T3): rotinas **escorregadias** ficam pendentes na fila até serem fechadas, sem oferta de abandono, com um **fator de espera** que sobe a nota e um sinal gentil; a oferta "fechar como abandonado e seguir" fica **só nas fixas** (3.2, 4.6); "mensalmente" cai no **último dia do mês** quando o dia não existe (4.5); agrupador e AC vinculada podem ser **de qualquer área**, e o **tipo do item não muda** (2.4); recálculo diário com garantia no primeiro acesso do dia (3.4). Onde a "Fórmula de prioridade configurável -v3.md" (T003) não tem o fator de espera, vale esta especificação.
**Versão 12 (12/12/2026).**
Novidades da v12 (decisões de Guilherme em 12/12/2026, na AR6-PRJ10-T3): **entrar com código por e-mail**, sem senha, como jeito principal de entrar; a conta pode nascer **sem senha**; **sessões com nome**, que o usuário vê e desconecta; sessão "lembrar este aparelho" de **7 dias, renovada com o uso** (7.3); a **nuvem é opcional** e a Urdi funciona inteira sem ela (2.13, 7.5, 7.6). WhatsApp e SMS ficam para depois (11).
**Versão 11 (11/12/2026) – versão 1 fechada, com o nome Urdi.**
Novidades da v11: o domínio **urdi.com.br** já estava registrado por terceiro (desde 2025); o domínio de referência passa a ser **urdi.app.br** (10.1).
Novidades da v10: nome do produto trocado de Norna para **Urdi** (AR6-PRJ9-T10: um terceiro pediu "Norna" no INPI na classe 42); identidade revista (1.1 e 1.5); regra de **marca por mercado** (10.2); endereço de referência urdi.com.br (10.1). Os documentos das tarefas ganharam versões novas com o nome Urdi.
Novidades da v9: v8 aprovada sem alterações; limite de 5 MB por anexo do Ting confirmado; "Requisitos - rodada 2" atualizado na -v6 com o roadmap novo.
Novidades da v8 (revisão da T009): consolida as decisões finais das tarefas T003 a T008 e T011 a T017: roadmap revisto (a IA vira a v3); títulos nórdicos com títulos alternativos e modo de exibição; códigos (sequência única, sem zeros à esquerda, histórico); Orvalho no lugar de "rega"; fórmula configurável; anotações; visões em Yggdrasil; Google Drive com acesso restrito; Bragi (ajuda), Ting e Ratatosk (comunicação com a equipe); métricas, cookies e LGPD; planos, plano anual e preço de fundador; preparação para a API, o MCP e a IA. Inconsistências encontradas na revisão estão corrigidas e listadas no fim do documento.
Fontes: skill da esteira, "Requisitos - rodada 1.md", "Requisitos - rodada 2 -v6.md", "Prompt de criação do módulo Pomodoro -v8.md" e os documentos finais das tarefas: Fórmula de prioridade configurável -v2 (T003), Anotações -v2 (T004), Visões da esteira -v2 (T005), Integração com o Google Drive -v2 (T006), Modelo de dados -v2 (T007), API e MCP -v2 (T008), Body doubling no Pomodoro -v1 (T011), Escopo da IA assistente -v3 (T012), Custos e limites da IA -v3 (T013), Ajuda contextual e manual -v2 (T014), Títulos e títulos alternativos -v3 (T015), Métricas de uso e LGPD -v2 (T016), Ting e Ratatosk - comunicação com a equipe -v4 (T017).
**Regra de leitura:** esta especificação é o resumo de referência da v1. Onde um documento de tarefa entra em mais detalhe, ele vale para o detalhe; onde os dois parecerem discordar, vale esta especificação (que já incorpora as decisões finais) e o ponto deve ser apontado.

Sumário:
1. Visão geral
2. Entidades e códigos
3. Prioridade
4. Orvalho (rotinas)
5. Fila e visões
6. Recursos para neurodivergentes
7. Usuários, contas e planos
8. Bragi, Ting e Ratatosk
9. Métricas e privacidade
10. Requisitos transversais
11. Fora da v1 (roadmap)

---

## 1. Visão geral

### 1.1 O produto
A **Urdi** é um sistema de organização pessoal para pessoas neurodivergentes (TDAH, superdotação e outras condições) com desafios para organizar e priorizar ações e rotinas da vida em todos os níveis: profissional, pessoal, estudo, lazer.

- **Uso:** individual. A colaboração entre pessoas virá nas v7 a v9; o modelo de dados já nasce preparado.
- **Modelo de negócio:** assinatura (mensal ou anual), com plano anual com desconto e preço de fundador. A v1 começa só com Guilherme e alguns convidados, sem cobrança (seção 7.7).
- **Quem vende:** a empresa de Guilherme (ATELIE ARTEFATOS E TICS LTDA, nome fantasia astics), cujo contrato social já prevê as atividades de software.
- **Nome:** **Urdi** ("a Urdi", no feminino), escolhido por Guilherme em 11/12/2026 na AR6-PRJ9-T10. Vem de *urdir*, preparar os fios para tecer, e ecoa **Urd**, uma das três Nornas. Na busca no INPI, nenhum "Urdi" vivo nas classes 9, 41 e 42; @urdi (Instagram) livre; domínio de referência urdi.app.br (urdi.com.br já registrado por terceiro). O nome anterior foi abandonado porque um terceiro pediu essa marca na classe 42.
- **Marca por mercado:** Urdi é a marca do Brasil (e possivelmente da América Latina, porque *urdir* existe também em espanhol). Para o mercado em inglês, outra marca será definida quando houver a ida internacional. A marca fica só nos arquivos de tradução (10.2).
- **Línguas:** português, inglês e espanhol (só o português na entrega inicial; o sistema nasce preparado para as outras).
- **Ambientes:** computador e celular, pelo navegador. Apps nativos virão depois (v5 e v6).

### 1.2 O que é a Urdi Fio (v1)
A v1 substitui a planilha "Organização Pessoal - Áreas, ACs e PRJs" e acrescenta o que falta nela:
- **Tudo o que a planilha faz hoje:** áreas, atividades contínuas, projetos, tarefas, rotinas, tags, registro de andamento, nota de prioridade e filas.
- **Fórmula de prioridade configurável** por perfis prontos e ajuste fino, com prévia e "por que está aqui?" (seção 3).
- **Anotações** em árvore (comentários e respostas), com versões e busca, em ACs, PRJs, rotinas e tarefas.
- **Visões** da esteira no espaço Yggdrasil: por área, AC, projeto-mãe, nota, tag, prazos e itens parados.
- **Pomodoro**, com o método de Guilherme ({MS}, UC, 3ATV, ROE). Especificado à parte no prompt do Pomodoro (-v8).
- **Dez recursos para neurodivergentes** (seção 6).
- **Integração com o Google Drive** para as pastas e os arquivos dos itens. A Urdi não guarda arquivos da esteira no próprio servidor.
- **Bragi · Ajuda** (ajuda contextual e manual aberto) e **Ting · Fale com a gente** (comunicação com a equipe, atendida pela **Ratatosk**), com o agente vigia sem IA (seção 8).
- **Métricas de uso** próprias, sem terceiros, com a opção "Ajudar a melhorar a Urdi" (seção 9).
- **Preparação** para a Urdi Bifrost (v2) e para a Urdi que conversa (v3): API completa, origem de cada gravação, desfazer (seção 10.7).

### 1.3 O que resolve
As três dores principais levantadas na rodada 1:
1. Dificuldade de fazer anotações sobre projetos, ACs, rotinas e tarefas, e de guardar arquivos.
2. Falta de materialidade da esteira: são necessários vários pontos de vista (por área, AC, projeto-mãe, nota, tag).
3. Falta de relatórios e indicadores gráficos (os relatórios ficam para a v4; a v1 entrega as visões).

### 1.4 Princípios
1. **Não perder nada do que se pensou em fazer.** Toda ideia tem um lugar e um histórico. Nada some sem decisão explícita.
2. **Movimento, não eficiência.** Importa saber se as coisas andaram ou ficaram paradas, não quanto tempo levaram.
3. **Zero stress.** Sem punição e sem limites artificiais. Recomeçar não tem penalidade.
4. **Linguagem gentil.** Nada de vermelho nem de "atrasado" ou "falhou". Um item parado aparece como "quer retomar?".
5. **A prioridade é do usuário.** Cada pessoa define suas áreas, seus pesos e seu jeito de priorizar.
6. **Medir para melhorar a Urdi, nunca para vigiar a pessoa** (seção 9).

### 1.5 Identidade: títulos nórdicos e títulos alternativos
A identidade vem da mitologia nórdica. O nome **Urdi** vem de *urdir* (preparar os fios para tecer) e ecoa **Urd**, a Norna do que foi. A Urdi é a fiandeira que ajuda a pessoa a tecer os próprios fios, e as telas se organizam pelas três Nornas. Cada espaço tem um **título** (o termo nórdico, que não se traduz), um **título alternativo** (nome funcional, traduzível) e uma **descrição** (traduzível).

| Título | Título alternativo | Descrição | Onde |
|---|---|---|---|
| Skuld | Planejar | o que será | grupo de telas: planejamento, rotinas agendadas, Backlog do dia, ROE |
| Verdandi | Agora | o que está sendo | grupo de telas: fila, modo foco, execução do bloco |
| Urd | Como foi | o que foi | grupo de telas: histórico, fechamento do dia, relatórios |
| Yggdrasil | Mapa | o mapa da sua esteira | espaço das visões |
| Mundos (Mundo) | Áreas (Área) | as frentes da sua vida | entidade Área |
| Orvalho | Rotinas | o cuidado de todo dia | lista de rotinas e bloco de rotinas da fila |
| Huginn | Captura rápida | o pensamento que voa | botão flutuante e campo da captura |
| Muninn | Histórico do item | a memória do item | histórico de uma AC, PRJ, rotina ou tarefa |
| Runas | Tags | as marcas que você dá | tags de ACs e PRJs |
| Skald | Resumo do dia | a história do seu dia | texto do fechamento do dia em Urd |
| Bragi | Ajuda | a palavra que explica | ajuda contextual e manual |
| Ting | Fale com a gente | onde a gente conversa | espaço de comunicação com a equipe |
| Ratatosk | Equipe Urdi | quem leva e traz os recados | a equipe que atende no Ting |

- **Modo de exibição** (preferência "Como mostrar os nomes", só nas preferências, com prévia ao vivo): **os dois** (padrão: **Verdandi** · Agora), **só títulos** (**Verdandi** — o que está sendo) ou **só alternativos** (**Agora**).
- **Dica com a outra metade:** nos modos de um nome só, o outro aparece ao passar o mouse ou com toque longo. No celular, o modo "os dois" mostra o alternativo em letra menor abaixo.
- **Sempre os dois:** em Bragi e na tela de preferências onde o modo é escolhido.
- **Não mudam:** nomes de marca e de plano (Urdi, Urdi Fio, Urdi Bifrost) e termos do método de Guilherme (Pomodoro, {MS}, UC, 3ATV, ROE, Fuga).
- **Orvalho** é palavra em português e se traduz também como título. **Ratatosk:** na Urdi, contamos só o lado do mensageiro.
- A API e o MCP usam só os nomes funcionais técnicos. O código usa nomes funcionais em português.
- Reservados para depois: Bifrost · Integrações e Heimdall · Segurança e acessos (v2), Fylgja · Apoiador (v7).
- Detalhe: T015.

### 1.6 Versões (roadmap revisto na T012 e em 14/12/2026)
| Versão | Nome | Entrega |
|---|---|---|
| **v1** | **Urdi Fio** | **esta especificação**; codificada e publicada (14/12/2026) |
| **v1.1** | Urdi Fio | ajustes sobre a v1 publicada: frequências fixas mensais ("mensalmente no dia X" e "mensalmente antes do dia X") e antecedência configurável nas frequências "antes do dia X" (AR6-PRJ14) |
| v2 | Urdi Bifrost | servidor MCP (várias IAs), tokens pessoais, ponte com o Midgard; contratado à parte |
| v3 | — | **a Urdi conversa:** as cinco frentes da IA, por texto; áudio em seguida |
| v4 | | relatórios, indicadores gráficos e notificações |
| v5 | | app da Urdi |
| v6 | | app do Pomodoro |
| v7 a v9 | | colaboração: apoiador que acompanha (v7), delegar tarefa (v8), projeto compartilhado (v9); body doubling no Pomodoro mira esta fase (T011) |

---

## 2. Entidades e códigos

Visão geral das entidades da v1 e de como se ligam. Campos, tabelas e regras de gravação estão no modelo de dados (T007). Os valores fixos (status, tipos, frequências) são gravados como códigos neutros e traduzidos na exibição.

```
Usuário (conta)
 └─ Área (Mundo)
     ├─ Atividade contínua (AC)
     │   ├─ Tarefa ── Passos da tarefa
     │   └─ Rotina (Orvalho) ── Passos do checklist
     │       └─ Histórico de agendamentos
     └─ Projeto (PRJ)
         ├─ (Agrupador) ── só reúne outros PRJs
         └─ Tarefa ── Passos da tarefa

Ligados a ACs, PRJs, rotinas e tarefas: Anotações (árvore), Pasta em nuvem, arquivos conhecidos
Ligados a ACs e PRJs: Runas (tags), Registro de andamento
Pomodoro: entidades próprias (prompt do Pomodoro)
Fora da esteira: conversas do Ting, métricas (esquema separado), auditoria
```

Regras comuns:
- **Dono e autoria:** todo registro pertence a uma conta e guarda quem criou e quem alterou por último (preparação para a colaboração).
- **Origem do registro:** toda gravação guarda de onde veio: `tela`, `api`, `mcp`, `ia` ou `importacao` (T007, T012).
- **Nada se apaga fisicamente** durante o uso. Itens são encerrados, descartados, cancelados ou arquivados; o histórico fica. A exclusão da conta (LGPD) é a exceção (seção 9.4).

### 2.0 Códigos (decididos em 10 e 11/12/2026; T006 e T007)
- **Todo item tem dois códigos, gerados pelo sistema:**
  - **Código único:** numérico (ex.: #1234), numa **sequência só por conta**, compartilhada por áreas, ACs, projetos (inclusive agrupadores), tarefas e rotinas. Identifica qualquer coisa na conta sem dizer o tipo. **Nunca muda**, nem quando o item muda de lugar. É o código usado pelas integrações, pelas IAs, pelas citações em anotações, pelo Pomodoro e pelos nomes das pastas.
  - **Código fragmentado:** mostra de onde o item vem, **sem zeros à esquerda**: `AR6`, `AR6-AC1`, `AR6-PRJ9`, `AR6-PRJ9-T15`, `AR4-AC1-R2`, `AR4-AC1-R2-P3`. Não é gravado como texto: é montado na exibição a partir dos números de cada nível. A numeração recomeça dentro de cada pai (ACs e PRJs têm numerações separadas dentro da área).
- **Números nunca são reaproveitados**, nem o único nem os do fragmentado, mesmo quando um item sai de um pai.
- **Item que muda de lugar** (tarefa para outro item, item para outra área ou agrupador): ganha o próximo número livre no novo pai; o **código fragmentado antigo fica no histórico** do item. Quem citar o código antigo ainda acha o item, com o aviso de que ele mudou de lugar. Os filhos mudam junto.
- **Leitura tolerante:** busca, API e citações aceitam o código com ou sem zeros (`AR006-PRJ009` = `AR6-PRJ9`) e procuram primeiro nos códigos atuais, depois no histórico. A comparação é sempre do **código inteiro** (`AR6-PRJ1` não acha `AR6-PRJ10`).
- **Passos** de tarefa e de rotina não têm código único (são partes de outra coisa).
- **Notação exibida** (preferência): fragmentado, único ou sem código. **Padrão para clientes novos: sem código.** Guilherme usa o fragmentado. Trocar de notação muda só a exibição.
- **Pastas na nuvem:** sempre **código único + nome** (seção 2.13), para todos, independentemente da notação.
- **Transição:** a planilha mantém os zeros até a migração; a Urdi aceita a forma antiga na leitura.

### 2.1 Usuário (conta)
A pessoa que usa a Urdi. Detalhe na seção 7.
- Língua (padrão pt-BR) e fuso horário (padrão America/Sao_Paulo).
- Preferências (seção 7.4).
- Conexão com a nuvem (na v1, uma por vez: Google Drive).

### 2.2 Área (Mundo)
Frente permanente da vida.
- Códigos, nome, peso (1 a 3; mostrado como 1 = normal, 2 = importante, 3 = essencial; padrão 1), ordem, arquivada.
- O usuário cria quantas áreas quiser. Fala-se só em "mundos", sem o número nove.
- Tem uma pasta organizadora na nuvem (2.13), mas não recebe arquivos pela Urdi.

### 2.3 Atividade contínua (AC)
Trabalho recorrente, que não termina, dentro de uma área.
- Códigos, nome, área.
- Status: ativo, pausado, ideia, encerrado, descartado. Só os ativos recebem nota.
- Prioridade (1 a 5), complexidade (1 a 5) e peso da AC (1 a 3, com os mesmos nomes do peso da área). Padrão 1 para o que não for informado.
- Datas: criação (fixa) e referência (usada no fator de idade; vira a data de reativação quando um item pausado ou ideia volta a ser ativo).
- Calculados e guardados: nota, última movimentação (seção 3).
- Runas, pasta em nuvem, arquivos conhecidos, anotações, registro de andamento.

### 2.4 Projeto (PRJ)
Algo com começo e fim, dentro de uma área. ACs, projetos e agrupadores ficam numa entidade só (item), com o tipo dizendo o que é (T007).
- Códigos, nome, área.
- **Tipo:** Projeto ou **Agrupador**. O tipo de um item (AC, projeto ou agrupador) **não muda** depois de criado (decidido em 12/12/2026); quem errar o tipo encerra o item e cria outro.
  - **O agrupador só reúne outros projetos:** não tem tarefas, nota, anotações nem arquivos (decidido em 10 e 11/12/2026). Tem só uma **pasta organizadora** na nuvem, que reúne as pastas dos seus projetos (T006).
  - Quando houver trabalho do próprio conjunto (coordenar, revisar), ele vira um subprojeto (ex.: "Série 7 – Coordenação"), que tem nota e entra na fila.
- **Projeto-mãe:** um projeto pode pertencer a um agrupador, **de qualquer área** (os fios se cruzam entre os mundos; decidido em 12/12/2026).
- **AC vinculada** (opcional): define o fator de vínculo da nota. Pode ser **de qualquer área**. Na tela, a escolha da AC e do agrupador usa busca por nome, mostra primeiro os da mesma área e depois "outros mundos", traz os usados recentemente no topo e pode ficar em branco.
- Status, prioridade, complexidade, datas, campos calculados, Runas, pasta, arquivos conhecidos e anotações como na AC.

### 2.5 Tarefa
O passo concreto de um PRJ (tipo Projeto) ou de uma AC. Nunca de agrupador.
- Códigos, texto, item dono.
- Status: a fazer, em andamento, feita, cancelada.
- Prazo (opcional).
- Datas: criada em, última atualização, concluída em. **Qualquer mudança na tarefa grava a última atualização e movimenta o item dono** (inclusive passos e anotações).
- **Nível de energia** (opcional): baixa, média ou alta. Nasce sem energia (seção 6.5).
- **Passos da tarefa:** 2.6.
- **Sem campo de observações:** as observações viram anotações. Na migração, cada observação da planilha vira uma anotação raiz "Observações (planilha)".
- Subpasta na nuvem (**sempre**, dentro da pasta do item), arquivos conhecidos e anotações.
- Boa prática que o sistema incentiva: a tarefa é uma ação concreta ("assistir ao módulo 2"), não um tema ("estudar").

### 2.6 Passo da tarefa
Divisão de uma tarefa em passos menores, dentro dela, sem criar tarefas novas.
- Texto, ordem, feito (sim ou não), arquivado.
- A interface mostra o andamento (ex.: 2 de 5).
- **Marcar ou desmarcar um passo é uma mudança na tarefa:** grava a última atualização e movimenta o item dono.

### 2.7 Rotina (Orvalho)
Algo feito de forma recorrente, sempre ligado a uma AC. Detalhe na seção 4.
- Códigos, nome, AC.
- Status da rotina: ativa, pausada, encerrada.
- Status do agendamento: não feito, feito, feito parcialmente, abandonado.
- Frequência: tipo (15 tipos), parâmetro e, nos tipos "antes do dia X", antecedência em dias (v1.1; seção 4.1).
- Prioridade e complexidade (na nota da rotina, o sentido da complexidade tem configuração própria; padrão: a mais simples ganha mais prioridade).
- Datas: cadastro, última realização, próxima realização.
- Calculados e guardados: nota, "entra na fila em"; "na fila" calculado.
- Pasta em nuvem (dentro da pasta da sua AC), arquivos conhecidos e anotações. Rotinas não têm tarefas nem "vi hoje", e não usam movimentação.
- Cada rotina tem um único agendamento aberto por vez.

### 2.8 Passo do checklist da rotina
Item do checklist de uma rotina, que se repete a cada agendamento.
- Código fragmentado (ex.: `AR4-AC1-R2-P3`), texto, ordem, "feito neste agendamento", arquivado.
- Uma rotina pode não ter passos.

### 2.9 Histórico de agendamentos da rotina
Registro de cada agendamento fechado: data e hora do fechamento, agendamento fechado, status (feito, feito parcialmente, abandonado), passos feitos (número e texto no momento), observação e se veio da oferta "fechar como abandonado e seguir".

### 2.10 Registro de andamento
Andamento de uma AC ou PRJ que não é tarefa (ex.: "atendi três clientes").
- Data (no dia local do usuário), item, texto curto (opcional no "vi hoje"), tipo (texto, vi hoje, Pomodoro), origem.
- Movimenta o item (entra na última movimentação).
- **O toque "vi hoje" grava uma linha** com o texto padrão traduzível "vi hoje", **uma por item por dia** (seção 6.7).
- Ação do Pomodoro marcada Concluída ou Andou, ligada a um item, grava uma linha do tipo Pomodoro.

### 2.11 Runas (tags)
Marcador de classificação de ACs e PRJs (ex.: "urgente", "não perder de vista").
- Nome (sem vírgula, único na conta), descrição, cor, data de cadastro, arquivada.
- Cada usuário tem sua lista. Um item pode ter várias.
- Marcar ou desmarcar uma tag **não movimenta** o item.
- Não confundir com o projeto-mãe (agrupador).
- Ícones de Runas desenhados livremente; nunca símbolos históricos apropriados por grupos extremistas (Referências).

### 2.12 Anotação (T004)
Texto sobre um item, em árvore de comentários e respostas.
- **Onde:** ACs, PRJs (tipo Projeto), rotinas e tarefas. Agrupadores não têm.
- **Raiz:** título (obrigatório), texto, data. **Resposta:** texto, data, título opcional; responde a qualquer anotação do mesmo item. Sem limite de profundidade no modelo; na tela, sem recuo extra a partir do 3º nível.
- **Ordem:** fixadas primeiro, depois as raízes da mais recente para a mais antiga; respostas em ordem cronológica.
- **Texto em HTML simples**, com editor visual: negrito, itálico, sublinhado, tachado; listas com marcadores, numeradas e de verificação; links (http, https, mailto; abrem em nova aba); dois níveis de subtítulo; citação; código em linha. Sem imagens, tabelas, cores, fontes ou anexos (arquivos vão para a pasta do item). HTML limpo no servidor por lista fechada. Até 50 mil caracteres.
- **Citar itens:** "#" abre a lista; a citação vira link pelo **código único**, que não quebra se o item mudar de lugar.
- **Editar** guarda as versões anteriores ("ver versões", restaurar cria versão nova). **Arquivar** em vez de apagar (arquiva também as respostas; pode ser restaurada).
- **Movimento:** criar ou responder movimenta o item (na tarefa, movimenta a tarefa e, por ela, o item dono). Editar, fixar e arquivar não movimentam. Anotação em rotina não movimenta nada.
- **Busca** em títulos e textos de todos os itens, ignorando as arquivadas por padrão.

### 2.13 Pasta em nuvem e arquivos (T006)
- **A nuvem é opcional** (reafirmado em 12/12/2026): a Urdi funciona inteira sem ela. Sem nuvem conectada, os itens não têm pasta nem arquivos conhecidos, e onde haveria pasta aparece um convite gentil ("conecte uma nuvem para guardar arquivos dos seus itens"). Ao conectar depois, a Urdi cria as pastas de tudo o que já existe (reorganizar pastas).
- **Nuvens integráveis:** a Urdi indica quais. **Na v1, só o Google Drive**, uma conexão por conta. Nuvens novas só depois de estudadas (permitem administrar pastas e têm identificador estável como o do Google).
- **Acesso restrito** (no Google, escopo `drive.file`): a Urdi só enxerga o que ela criou ou o que o usuário abriu ou escolheu com ela. Sem acesso ao Drive inteiro.
- **Estrutura** (espelha a Yggdrasil): pasta-mãe "Urdi" (nome traduzível) › pasta de cada área › pastas das ACs (com as subpastas das tarefas e as pastas das rotinas dentro) › pastas organizadoras dos agrupadores (com as pastas dos seus projetos) › pastas dos projetos soltos (com as subpastas das tarefas).
- **Quem tem pasta:** ACs, PRJs (tipo Projeto) e rotinas ativos ou pausados; **toda tarefa tem subpasta, sempre**. Áreas e agrupadores têm só pasta organizadora.
- **Nome das pastas:** **código único + nome** (ex.: `#1234 Recriar Instagram do Sopro Crescente`; tarefas com o texto cortado em ~60 caracteres). O prefixo `esteira-` deixa de existir.
- **Descrição da pasta:** nome do item, códigos, tipo, área, status e link para o item na Urdi. **Propriedades invisíveis:** código único do item e identificador da conta.
- **A Urdi acompanha o item:** cria a pasta ao criar ou ativar; renomeia ao renomear; move ao mover. Item encerrado ou descartado: a pasta fica onde está e a descrição mostra o status. Desconectar ou excluir a conta não mexe nas pastas. Tudo em segundo plano, com novas tentativas. Pasta apagada pelo usuário: a Urdi oferece criar de novo.
- **Dois caminhos para a Urdi conhecer arquivos:** **adicionar arquivo pela Urdi** (grava direto na pasta do item no Drive, sem cópia no servidor) e **trazer do Drive** (seletor de arquivos do Google). Na tela do item, a lista dos arquivos conhecidos (nome, tipo, data, link), com o lembrete gentil de que arquivos postos direto pelo Drive não aparecem ali.
- A Urdi guarda só metadados dos arquivos, nunca o conteúdo.
- Nas preferências: conectar ou desconectar, ver a pasta-mãe, "reorganizar pastas".

### 2.14 Entidades do Pomodoro
Meta da semana, vetores do dia (UC e 3ATV), ações (com desdobramento em árvore e nível de energia), blocos, pausas, histórico de movimentos das ações (Muninn da ação), Ações Recorrentes e parâmetros. Definidas no prompt do Pomodoro (-v8). O ROE mora no Pomodoro e recebe a captura rápida (Huginn).
- As ligações do Pomodoro com a esteira usam o **código único**: um mesmo campo aponta para AC, projeto ou tarefa.

---

## 3. Prioridade

A estrutura da fórmula (multiplicação dos fatores) é fixa. O usuário escolhe os ingredientes e o peso de cada um por **perfis prontos** e por um **ajuste fino** opcional, nunca escrevendo fórmulas (T003).

### 3.1 A nota de ACs e PRJs

**Nota = peso da área × fator × prioridade^E × C × idade × parada**

| Termo | Valor |
|---|---|
| Peso da área | 1 a 3 (normal, importante, essencial) |
| Fator | AC: peso da AC. PRJ: fator de vínculo (peso da AC vinculada, ou 1 se não houver vínculo ou se o fator de vínculo estiver desligado) |
| E (força da prioridade) | suave 1 · **forte 2 (padrão)** · muito forte 3 |
| C (sentido da complexidade) | **mais complexo primeiro: complexidade (padrão)** · mais simples primeiro: 6 − complexidade · não considerar: 1 |
| Idade | desligado: 1 · senão 1 + dias desde a referência ÷ D (devagar 730 · **normal 365** · rápido 180) |
| Parada | desligado: 1 · senão 1 + dias sem movimento ÷ D (devagar 180 · **normal 90** · rápido 30) |

Com os padrões, é a fórmula da planilha de hoje.

- **Só itens ativos têm nota.** Pausados, ideias, encerrados e descartados ficam sem nota. Agrupadores nunca têm nota.
- **ACs e PRJs têm filas separadas**, nunca misturadas numa lista só.
- **Prazo e nível de energia não entram na nota.** O prazo ganha peso na ordem das tarefas dentro do item (5.3), no aviso gentil de prazo e na visão de prazos; a energia é filtro.
- Escalas de prioridade e complexidade: 1 a 5, fixas.

### 3.2 A nota das rotinas

**Nota da rotina = peso da área × peso da AC × prioridade^E × C_rotina × espera**

- **Espera** (decidido em 12/12/2026): só nas rotinas **escorregadias** na fila: 1 + dias desde que entrou na fila ÷ D, com o mesmo ajuste do fator de parada (desligado: 1 · devagar 180 · **normal 90** · rápido 30). Fora da fila e nas rotinas fixas, vale 1. A rotina esquecida sobe entre as rotinas; continua só competindo com rotinas.
- C_rotina segue o **sentido da complexidade das rotinas**, configurado à parte (padrão: mais simples primeiro, 6 − complexidade: 1→5, 2→4, 3→3, 4→2, 5→1).
- E é o mesmo das ACs e PRJs.
- Só rotinas ativas têm nota. As rotinas só competem entre si: **rotinas na fila ficam sempre acima de todas as tarefas** (4.4).

### 3.3 Perfis prontos e ajuste fino
| Perfil | Para quem | Ajustes |
|---|---|---|
| **Equilíbrio** (padrão; a fórmula de Guilherme) | o meio-termo | mais complexo primeiro · prioridade forte · idade normal · parada normal · rotinas: mais simples primeiro |
| **Começar pelo mais leve** | quem trava diante do difícil | mais simples primeiro · forte · normal · normal · rotinas: mais simples primeiro |
| **Nada fica para trás** | quem esquece o que parou | mais complexo primeiro · forte · normal · parada rápida · rotinas: mais simples primeiro |
| **Só o que importa** | quem quer seguir a prioridade quase à risca | complexidade não considerada · muito forte · idade devagar · parada devagar · rotinas: complexidade não considerada |

- **Ajuste fino** (avançado, escondido por padrão): sentido da complexidade dos itens e das rotinas, força da prioridade, idade, parada e fator de vínculo ligado ou desligado. Mexer num ajuste transforma o perfil em **"Personalizado"**; dá para voltar ao padrão a qualquer momento.
- **Alcance:** a conta inteira (sem configuração por área na v1).
- **Prévia:** antes de confirmar, os 5 primeiros itens da fila com a configuração nova ao lado da atual.
- **Efeito imediato:** todas as notas são recalculadas e a fila se reorganiza, com o aviso gentil "sua fila foi reorganizada com o novo jeito de priorizar".
- **Histórico** de cada mudança de configuração, com data.
- **"Por que está aqui?":** em cada item, a explicação em linguagem simples de onde vem a nota (ex.: "área essencial, prioridade alta, parado há 40 dias"), com link para a ficha de Bragi "Como a nota é calculada".

### 3.4 Recálculo da nota
- A **cada mudança** que a afeta (prioridade, complexidade, pesos, status, movimentação, configuração) e **uma vez por dia, de madrugada**, no fuso do usuário (quando os fatores de idade, de parada e de espera crescem). Se o recálculo da madrugada não tiver rodado, a Urdi recalcula as notas da conta no primeiro acesso do dia.
- A fila não muda sozinha enquanto o usuário olha para ela.

### 3.5 As datas que alimentam a nota
- **Criação:** fixa, só registro.
- **Referência:** começa igual à criação. Quando um item pausado ou ideia volta a ser ativo, passa a ser o dia da reativação.
- **Última movimentação:** a data mais recente entre:
  - a referência;
  - as linhas do Registro de andamento do item (inclusive "vi hoje" e as geradas pelo Pomodoro);
  - as datas de criação, última atualização e conclusão das tarefas do item (inclusive passos e anotações nas tarefas);
  - a criação de anotações e respostas no próprio item.
- Não movimentam: marcar Runas, editar, fixar ou arquivar anotações, adiar.

---

## 4. Orvalho (rotinas)

Na identidade, as rotinas são o **Orvalho**: o orvalho que a Yggdrasil deixa cair todos os dias, algo que se repete com calma, sem cobrança. Título alternativo: Rotinas.

### 4.1 Frequências
Cada rotina tem um tipo de frequência e, quando o tipo tem X, um parâmetro. Os tipos "antes do dia X" têm também a **antecedência** (v1.1).

**Escorregadias** (a próxima conta a partir do fechamento):
| Tipo | Parâmetro |
|---|---|
| a cada X horas | número de horas |
| diariamente a qualquer hora | — |
| semanalmente | — |
| quinzenalmente | — |
| mensalmente | — |
| bimestralmente | — |
| trimestralmente | — |
| semestralmente | — |
| anualmente | — |

**Fixas** (a próxima é o próximo ponto do calendário):
| Tipo | Parâmetro | Antecedência |
|---|---|---|
| diariamente na hora X | hora (ex.: 07:00) | — |
| diariamente antes da hora X | hora-limite | — |
| semanalmente no dia X | dia da semana (ex.: segunda) | — |
| semanalmente antes do dia X | dia-limite (dia da semana) | 1 a 7 dias; padrão 7 (v1.1) |
| mensalmente no dia X (v1.1) | dia do mês (1 a 31) | — |
| mensalmente antes do dia X (v1.1) | dia-limite (dia do mês, 1 a 31) | 1 a 28 dias; padrão 7 |

**Antecedência** (v1.1, decidido em 14/12/2026): quantos dias antes do dia-limite a rotina entra na fila. É escolhida em cada rotina, mas nasce com **7 dias**, para ninguém precisar pensar nisso ao criar. Na semanal, o teto de 7 dias impede que a rotina entre na fila antes de fechado o ciclo anterior; na mensal, o teto de 28 dias faz o mesmo no mês mais curto. As rotinas "semanalmente antes do dia X" que já existem passam a ter antecedência 7, o que mantém o comportamento da v1.

**Dia do mês que não existe** (v1.1): nos tipos mensais fixos, quando o mês não tem o dia X (ex.: 31 em fevereiro ou em abril), vale o **último dia do mês**, a mesma regra das escorregadias (4.5).

### 4.2 Agendamento
- Cada rotina tem **um único agendamento aberto por vez**, com a data e hora da **próxima realização**.
- O primeiro agendamento é calculado pela regra da frequência a partir do cadastro, ou informado pelo usuário.
- Todas as datas seguem o fuso horário do usuário.

### 4.3 Quando a rotina entra na fila
- **"Entra na fila em":** a cada X horas: na própria próxima realização; semanalmente antes do dia X e mensalmente antes do dia X: a **antecedência** (padrão 7 dias) antes do dia-limite, à 00:00 (ex.: mensalmente antes do dia 10, com antecedência 7, entra na fila no dia 3); todos os outros tipos, inclusive mensalmente no dia X: à 00:00 do dia da próxima realização.
- **"Na fila"** = rotina ativa, agendamento "não feito", e o momento atual já passou do "entra na fila em".
- A rotina fica na fila até o agendamento ser fechado.

### 4.4 Precedência
- Rotinas na fila aparecem **antes de todas as tarefas**, independentemente da nota, ordenadas entre si pela nota da rotina.
- Cada rotina mostra: nome, AC, nota, próxima realização e os passos do checklist.

### 4.5 Fechar um agendamento
O usuário fecha como **feito**, **feito parcialmente** ou **abandonado**, marcando os passos que fez.
1. Grava uma linha no histórico: data e hora do fechamento, agendamento fechado, status, passos feitos e observação.
2. Se feito ou feito parcialmente: a última realização passa a ser agora. Se abandonado, não muda.
3. Calcula a próxima realização:
   - **Escorregadias**, em qualquer status: a partir de agora. A cada X horas: agora + X horas. Diariamente a qualquer hora: amanhã à 00:00. Semanalmente +7 dias, quinzenalmente +14, mensalmente +1 mês, bimestralmente +2, trimestralmente +3, semestralmente +6, anualmente +12 (sempre à 00:00). "Mensalmente" não é "a cada 30 dias": é o mesmo dia no mês seguinte; quando esse dia não existe (ex.: 31/01 + 1 mês), vale o **último dia do mês** (28/02, ou 29 no ano bissexto). O mesmo para bimestral, trimestral, semestral e anual.
   - **Fixas:** o próximo ponto do calendário depois do agendamento fechado e depois de agora. Na hora X ou antes da hora X: o próximo dia, na hora X. Semanalmente no dia X ou antes do dia X: o próximo dia X da semana, à 00:00. Mensalmente no dia X ou antes do dia X (v1.1): o próximo dia X do mês, à 00:00; se o mês não tiver esse dia, o último dia do mês (ex.: dia 31 → 28/02, ou 29 no ano bissexto; no mês seguinte volta ao 31). A próxima realização é sempre o dia X (ou o dia-limite); a antecedência só muda quando a rotina entra na fila.
4. O agendamento volta a "não feito" e os passos são desmarcados.
5. A interface confirma a rotina fechada e a próxima data, com celebração discreta.

### 4.6 Agendamento que passou sem ser fechado
**Escorregadias** (decidido em 12/12/2026): fluem com a pessoa.
- Enquanto o agendamento não é fechado, **não existe próxima execução**: a rotina fica pendente na fila pelo tempo que for, e a próxima só é calculada no fechamento.
- **Sem oferta de abandono.** A nota sobe com o fator de espera (3.2) e a rotina mostra um sinal gentil, sem vermelho (ex.: "na fila desde 08/12, quer fazer agora?").
- O usuário pode fechar como feito, feito parcialmente ou abandonado quando quiser.

**Fixas** (presas ao calendário):
- Quando chega a hora em que o agendamento **seguinte** entraria na fila e o anterior ainda está aberto, o sistema **oferece**, em tom gentil: **"fechar como abandonado e seguir"**.
- Aceitando, o anterior é fechado como abandonado (com a data do agendamento original no histórico, marcado como vindo da oferta) e o próximo é calculado pelas regras de 4.5.
- O usuário continua podendo fechar o anterior como feito ou feito parcialmente. O sistema nunca fecha sozinho.

### 4.7 Pausar, retomar e encerrar
- Mudam só o status da rotina.
- **Ao retomar**, se a próxima realização já passou, o sistema pergunta se recalcula a partir de agora.

### 4.8 Integração com o Pomodoro
- O planejamento do Pomodoro fecha as duas rotinas de planejamento indicadas nos parâmetros (prompt do Pomodoro).
- Lembretes e notificações de rotinas: v4.

---

## 5. Fila e visões

A fila responde "o que eu faço agora?" e fica em **Verdandi · Agora**. As visões respondem "como está o todo?" e ficam em **Yggdrasil · Mapa** (T005). Em todas as listas, os códigos seguem a notação escolhida pelo usuário.

### 5.1 Fila de ACs
- ACs **ativas**, da maior nota para a menor. Cada linha: posição, código, nome, Runas, nota e "por que está aqui?".

### 5.2 Fila de PRJs
- PRJs **ativos do tipo Projeto**, da maior nota para a menor. Agrupadores não entram.
- Cada linha: posição, código, nome, projeto-mãe (se houver), Runas, nota e "por que está aqui?".

### 5.3 Fila de tarefas
Duas partes, nesta ordem:

**1. Rotinas na fila** (4.3), num bloco próprio do Orvalho, pela nota da rotina, com o checklist e o botão de fechar o agendamento.

**2. Tarefas** com status "a fazer" ou "em andamento", **de itens ativos**:
- ordenadas pela **nota do item dono**, da maior para a menor;
- **dentro do mesmo item:** primeiro as **com prazo**, da data mais próxima para a mais distante; depois as **sem prazo**, pela data de criação (as mais antigas primeiro).

Cada tarefa mostra: código, tarefa, status, item dono (código e nome), prioridade e complexidade do item, nota do item, prazo (com aviso gentil, ex.: "prazo em 3 dias"), Runas do item, nível de energia e o andamento dos passos (ex.: 2 de 5).

**Filtros:** nível de energia, área, Runa.

### 5.4 Tarefas de itens não ativos
- **Tarefas de itens pausados ou em ideia ficam fora da fila.** Continuam nas visões e voltam sozinhas para a fila quando o item volta a ser ativo.
- **Ao encerrar ou descartar um item com tarefas abertas**, o sistema pergunta se o usuário quer **cancelar** essas tarefas ou **mantê-las** (fora da fila). Nenhuma tarefa fica esquecida sem decisão.

### 5.5 Fila curta e modo foco
- **Fila curta:** o usuário escolhe quantos itens a fila mostra; o resto fica em "ver mais". **Padrão: 5.**
- **Modo foco:** só o primeiro item da fila, respeitando os filtros; rotinas na fila vêm primeiro.
- **Adiar:** o item sai do modo foco **até o fim do dia** (fuso do usuário) e o modo foco mostra o próximo. Não muda a nota nem grava movimento.
- Detalhe em 6.1.

### 5.6 Lista do Orvalho
- Todas as rotinas, com: código, nome, AC, frequência (tipo, parâmetro e, nos tipos "antes do dia X", a antecedência), próxima realização e se está na fila.

### 5.7 Visões de Yggdrasil (T005)
Elementos comuns:
- **Status:** por padrão só itens ativos; um seletor mostra pausados, ideias, encerrados e descartados (identificados pelo status, sem vermelho).
- **Filtros:** área, Runa, energia (nas tarefas) e busca por nome.
- **Recolher e expandir** cada grupo; por padrão só o primeiro nível aberto.
- **Ações rápidas** sem sair da visão: abrir o item, "vi hoje" (ACs, PRJs e tarefas), mudar status, criar tarefa, abrir a pasta no Drive, ver anotações.
- **Contadores discretos** (ex.: "4 tarefas abertas").
- **Celular:** tabelas viram cartões; a árvore continua recolhível.
- **A Urdi lembra** a última visão e os filtros usados.

| Visão | O que mostra |
|---|---|
| **Por área (mundos)** | áreas pelo peso e nome; em cada uma, as ACs (nota, tarefas abertas, rotinas) e os PRJs (projetos soltos e agrupadores com seus projetos embaixo), pela nota; sem nota no fim, por nome |
| **Por AC** | tarefas abertas (na ordem da fila), rotinas (frequência, próxima realização, na fila) e PRJs vinculados (com nota) |
| **Por projeto-mãe** | cada agrupador com seus projetos (status, nota e **progresso**: "5 de 8 tarefas feitas", sem contar canceladas), expansíveis até as tarefas; grupo "sem projeto-mãe" no fim |
| **Por nota** | as filas de ACs e de PRJs (5.1 e 5.2) |
| **Por Runa** | uma ou mais Runas; ACs e PRJs em tabelas separadas, pela nota; com várias Runas, **qualquer uma** por padrão e o botão **"só os que têm todas"** (a partir de duas); quantos itens cada Runa tem |
| **Prazos** | tarefas com prazo de qualquer item: **hoje, próximos 7 dias (padrão)**, 30 dias ou período livre; prazos que já passaram no topo, como convite: "prazos que já passaram — quer rever?" (mudar prazo, concluir, cancelar) |
| **Itens parados** | 5.8 |

### 5.8 Itens parados ("quer retomar?")
- **Item parado** = item ativo sem movimento há mais de **30 dias** (mesma regra do Pomodoro).
- Lista do mais parado para o menos, com há quanto tempo, a última movimentação e as ações **"vi hoje"**, **pausar** e **abrir**.
- Ser "parado" não muda o status; o fator de parada já sobe a nota com o tempo. Tom sempre de convite.

---

## 6. Recursos para neurodivergentes

Os dez recursos aprovados na rodada 2. Todos na v1.

### 6.1 Modo foco
- Mostra só o primeiro item da fila (rotinas primeiro, depois tarefas), respeitando os filtros. Regras em 5.5.
- **Rotina:** checklist e botões **concluir** (abre o fechamento: feito, feito parcialmente, abandonado) e **adiar**. Rotinas não têm "vi hoje": o "feito parcialmente" cobre o caso de ter mexido sem terminar.
- **Tarefa:** passos (marcáveis ali), item dono e prazo. Botões **concluir** (com celebração), **adiar**, **"vi hoje"** (grava no item dono e mostra o próximo) e **quebrar em passos**.
- Interface enxuta: nada disputa a atenção com o item.

### 6.2 Huginn · Captura rápida
- **Botão flutuante em todas as telas**, no celular e no computador; no computador, também um atalho de teclado.
- Campo único: digitar e Enter. A ideia vai para o **ROE**, sem classificar; a triagem é feita depois, no ROE.
- Durante um bloco do Pomodoro, a captura registra uma **Fuga** no bloco.
- Desenhado para crescer, na v3, para **"pedir à Urdi"** no mesmo lugar, ao lado de "jogar no ROE".

### 6.3 Fila curta
- Regras em 5.5 (padrão 5, nas preferências).

### 6.4 Quebrar tarefa (passos)
- Uma tarefa pode ser dividida em passos (2.6) na criação, na edição ou pelo modo foco.
- No Pomodoro, o equivalente é o desdobramento de ações.

### 6.5 Nível de energia
- Tarefas e ações do Pomodoro podem ter energia **baixa**, **média** ou **alta**.
- A tarefa **nasce sem energia**; sem energia definida, aparece em qualquer filtro.
- A fila e o modo foco podem ser filtrados pela energia do momento ("estou com energia baixa" mostra as de energia baixa e as sem energia).
- Não entra na nota.

### 6.6 Linguagem gentil
- **Sem vermelho** para atrasos, falhas ou itens parados. Cores de alerta só em erros reais do sistema.
- **Vocabulário:**
  | Em vez de | Usar |
  |---|---|
  | "atrasado" | "prazo era dia X — quer rever?" |
  | "item parado" / "inativo" | "quer retomar?" |
  | "bloco vazio" (Pomodoro) | "bloco sem movimento" |
  | "você não fez" | resumo do que andou |
- Recomeçar não tem penalidade: reativar, retomar uma rotina ou voltar depois de dias sem usar a Urdi não gera cobrança nem culpa.
- Vale também para e-mails, mensagens automáticas do Ting (inclusive as que vão para a equipe) e, na v3, para a voz da Urdi.
- Os termos do método de Guilherme (ex.: "abandonado" no fechamento de rotinas e na {MS}) continuam: são escolhas conscientes do usuário, não julgamentos do sistema.

### 6.7 "Vi hoje"
- Um toque registra que o usuário olhou ou mexeu no item, sem medir tempo.
- Grava uma linha "vi hoje" no **Registro de andamento** do item e conta como movimentação.
- Em **ACs, PRJs e tarefas** (na tarefa, registra no item dono). **Não aparece em rotinas.**
- **Uma linha por item por dia:** os toques seguintes só confirmam "você já registrou hoje".
- Pode ser **desfeito** (10.7).

### 6.8 Visual calmo
- Modo escuro (manual ou seguindo o sistema operacional).
- Letra legível, bom contraste, espaçamento generoso, pouca poluição visual.
- Opção de **reduzir animações** (e respeito ao movimento reduzido do sistema operacional).

### 6.9 Fechamento do dia (Skald · Resumo do dia)
- Em **Urd · Como foi**: um resumo curto do que andou no dia, em tom de reconhecimento: tarefas concluídas, rotinas fechadas, itens com movimento (inclusive "vi hoje"), ações do Pomodoro concluídas ou que andaram.
- Mostra o que andou, nunca o que faltou.
- **Na v1:** disponível a qualquer momento em Urd e, ao abrir a Urdi no dia seguinte, o convite gentil **"ver como foi ontem?"** (notificações são da v4).

### 6.10 Celebração discreta
- Um sinal visual leve ao concluir uma tarefa, fechar uma rotina como feita ou concluir uma ação do Pomodoro.
- Sem som obrigatório. Pode ser desligada nas preferências; respeita "reduzir animações".

---

## 7. Usuários, contas e planos

### 7.1 Conta e papéis
- Cada pessoa tem **uma conta individual**, identificada pelo e-mail.
- **Separação total entre usuários:** ninguém vê nem altera dados de outra conta. Toda consulta e gravação é filtrada pela conta (a colaboração das v7 a v9 virá com permissões explícitas).
- **Papéis** (RBAC, padrão do Midgard):
  | Papel | Pode |
  |---|---|
  | **Usuário** (cliente) | a própria esteira |
  | **Atendente** | trabalhar na Ratatosk (seção 8.3) |
  | **Administrador** (Guilherme) | contas e convites, equipe e atendimento, painel de métricas e parâmetros |
- **Nenhum papel lê a esteira de um usuário pela interface.** A equipe vê só o que está nas conversas do Ting.

### 7.2 Acesso na v1: só por convite
- **A v1 começa só com Guilherme e alguns convidados.** O cadastro aberto fica desligado.
- O administrador gera **convites** (por e-mail ou link, com validade). Só quem tem convite cria conta.
- O cadastro aberto (com cobrança e teste grátis) será ligado quando a Urdi for vendida (7.7).

### 7.3 Cadastro e login
- **Três jeitos de entrar**, que uma conta pode ter ligados ao mesmo e-mail:
  - **Código por e-mail** (decidido em 12/12/2026): o jeito principal. Senha é um dos maiores atritos do dia a dia (regras exóticas, trocas, vazamentos) e pode fazer alguém desistir de abrir a Urdi.
  - **E-mail e senha**: opcional. **A conta pode nascer e viver sem senha**; quem quiser cria uma depois, nas preferências.
  - **Entrar com Google**: a autorização de login é independente da conexão com o Drive (7.6).
- **A tela de entrada** pede primeiro o e-mail e então oferece: **receber código**, **entrar com senha** (se a conta tiver) e **esqueci a senha**.
- **Código por e-mail:**
  - 6 dígitos, válido por **10 minutos**, de **uso único**.
  - Pedir um código novo **anula o anterior**.
  - **5 tentativas erradas** anulam o código; há limite de pedidos por e-mail e por hora.
  - O código vale só no **navegador que o pediu** (ligado a um identificador daquele navegador, não ao IP, que muda muito no celular e no Wi-Fi).
  - A resposta é sempre a mesma, exista o e-mail ou não.
  - O e-mail diz que o código foi pedido para entrar na Urdi, quando expira e o que fazer se não foi a pessoa.
  - Entrar com código também confirma o e-mail.
  - Por enquanto, **só por e-mail**. WhatsApp e SMS ficam para depois (custos e exigências em 11).
- **Com senha:** recuperação por link de validade curta e uso único; senha só como hash seguro.
- **"Lembrar este aparelho"** (decidido em 12/12/2026): a sessão dura **7 dias e se renova a cada uso**, com um **teto de 30 dias** desde a entrada; quem usa a Urdi toda semana raramente precisa de código novo, e um aparelho esquecido sai sozinho em 7 dias. Sem marcar a opção, a sessão termina ao fechar o navegador. Prazos configuráveis.
- **Sessões com nome** (decidido em 12/12/2026): cada aparelho conectado aparece com um nome automático (ex.: "Chrome no Windows"), que o usuário pode trocar, a data de entrada e a do último uso. O usuário **desconecta** qualquer uma, ou **todas as outras** de uma vez. Criar ou trocar a senha oferece desconectar as outras. A Urdi não guarda nem mostra a localização.
- **Aviso de novo acesso:** um e-mail curto e gentil quando um aparelho novo entra, com o link para ver e desconectar as sessões.
- **Verificação em duas etapas (2FA), opcional**, com aplicativo autenticador e códigos de recuperação; vale para qualquer jeito de entrar.
- **Limite de tentativas de login.**
- Sessão protegida (cookies seguros e CSRF: seção 10.3).
- E-mails traduzíveis.

### 7.4 Perfil e preferências
- **Perfil:** nome, e-mail, língua, fuso horário.
- **Exibição:** como mostrar os nomes (os dois · só títulos · só alternativos; padrão os dois), notação dos códigos (fragmentado · único · nenhum; padrão nenhum), fila curta (padrão 5), modo escuro (sistema · claro · escuro), reduzir animações, celebração discreta, reativar as dicas da primeira visita.
- **Prioridade:** perfil e ajuste fino, com prévia (seção 3.3).
- **Pomodoro:** parâmetros do método.
- **Nuvem:** conectar ou desconectar o Google Drive, ver a pasta-mãe, reorganizar pastas.
- **Privacidade:** "Ajudar a melhorar a Urdi" (**ligada por padrão**, com explicação ao lado), o texto sobre cookies e o link para a ficha completa (seção 9); exportar dados; excluir conta.
- **Segurança:** jeitos de entrar (código por e-mail, senha opcional, Google), sessões conectadas (ver, renomear, desconectar), 2FA.
- **Preparadas para depois:** conversa com a Urdi (desligada até a v3); tokens pessoais e integrações (v2).

### 7.5 Primeiro acesso
- Um caminho curto e gentil:
  1. escolher língua e fuso horário;
  2. criar os primeiros mundos (áreas), com seus pesos, **a partir das áreas sugeridas**, que o usuário mantém, renomeia, apaga ou completa;
  3. (opcional) conectar o Google Drive; pular não tira nada da esteira (2.13);
  4. criar a primeira AC ou o primeiro projeto e a primeira tarefa.
- Pode ser pulado e retomado depois, sem cobrança. Sem tour obrigatório (as dicas da primeira visita fazem esse papel: 8.1).
- **Áreas sugeridas:** Trabalho, Estudo, Casa e finanças, Saúde e bem-estar, Relações, Criatividade e lazer. Peso 1 até o usuário ajustar. Traduzíveis.

### 7.6 Conexão com o Google Drive
- O usuário autoriza a Urdi com o **acesso restrito** (2.13). A Urdi cria a pasta-mãe e as pastas dos itens.
- Desconectar a qualquer momento: as pastas continuam no Drive; a Urdi só deixa de criá-las e mexer nelas.
- Conectar é opcional, no primeiro acesso ou a qualquer momento depois (2.13).

### 7.7 Assinatura e planos (decididos em 11/12/2026; T013)
- **Na v1, não há cobrança:** só Guilherme e convidados (7.2).
- **Quando a cobrança entrar:** três planos com preço total, mensal ou **anual (cerca de 2 meses de desconto)**, e **período de teste gratuito** (duração a definir; ex.: 14 dias):
  | Plano | O que inclui | Estimativa (mensal / anual) |
  |---|---|---|
  | **Urdi Fio** | tudo da v1, sem IA | R$ 24,90 / R$ 249 |
  | **Urdi Fio + Conversa Essencial** | + 300 créditos de IA por mês (v3) | R$ 39,90 / R$ 399 |
  | **Urdi Fio + Conversa Plena** | + 1.000 créditos de IA por mês (v3) | R$ 64,90 / R$ 649 |
  | Créditos avulsos | 200 créditos, válidos 12 meses | R$ 14,90 |
  - Valores são estimativas de 11/12/2026, a rever antes da cobrança (preços de IA, câmbio, impostos e taxas).
  - A **Urdi Bifrost** (v2) é um adicional à parte; preço a definir.
- **Preço de fundador:** preço de lançamento **travado enquanto a assinatura continuar ativa** para os primeiros assinantes (ex.: as primeiras 100 contas ou os 3 primeiros meses de venda; sugestão ~30% abaixo do cheio). Quem testou como convidado pode ser o primeiro fundador. Regra de corte e valores a confirmar na etapa de cobrança.
- **Créditos de IA** (a partir da v3): o usuário vê uma barra calma ("fôlego do mês") e o número ao tocar, nunca tokens; a franquia não usada acumula por 1 mês; créditos avulsos e promocionais (cupons) valem 12 meses; ao acabar, a conversa pausa e a Urdi oferece o avulso, sem bloquear o resto e sem cobrar nada sem pedido.
- **Na v1, o modelo de dados já guarda:** plano, ciclo (mensal ou anual), situação da assinatura (convidado, em teste, ativa, cancelada) e o campo de preço travado. Saldos, cupons e consumo nascem na v3.

### 7.8 Exportar e excluir
- **Exportar dados:** o usuário baixa todos os seus dados (arquivo para planilha ou JSON), inclusive as conversas do Ting e os eventos de uso recentes ligados ao seu pseudônimo.
- **Excluir conta:** depois de uma confirmação clara, os dados são apagados de fato (a única exceção à regra "nada se apaga"). Regras de retenção em 9.4. As pastas no Drive continuam com o usuário.
- Termos de uso e política de privacidade aceitos no cadastro (revisão jurídica na T18).
- A Urdi **nunca pergunta, infere ou guarda** condição, diagnóstico ou traço de saúde. O que o usuário escrever é dele e fica protegido como qualquer outro dado.

---

## 8. Bragi, Ting e Ratatosk

### 8.1 Bragi · Ajuda (T014)
- **A unidade é a ficha:** texto curto sobre um único assunto (chave estável, título em forma de pergunta ou ação, resumo de uma frase, até ~150 palavras, um exemplo concreto, imagem opcional, "veja também", telas onde aparece, palavras de busca, seção do manual). Assunto grande vira várias fichas ligadas.
- **Um conteúdo, duas portas:** a mesma ficha aparece na ajuda contextual e no manual.
- **Ajuda contextual:** "?" no cabeçalho de cada tela (painel lateral; no celular, folha que sobe de baixo; no pé, "abrir no manual", busca e "falar com a equipe"); "i" ao lado de termos que podem gerar dúvida (mostra o resumo); telas vazias que ensinam; link no "por que está aqui?"; **dica na primeira visita** a cada espaço (1 ou 2 frases, "entendi" e "ver mais", uma vez só, reativável). A ajuda nunca cobre o item em que a pessoa trabalha sem ela pedir.
- **Manual navegável** em `/ajuda`, **aberto, sem login**, com o visual calmo, capturas com dados de exemplo; índice com dez seções (Comece aqui, Os espaços, Sua esteira, Prioridade, No dia a dia, Pomodoro e o método, Conta e preferências, Perguntas frequentes, Glossário, Falar com a equipe); sumário, trilha, "anterior" e "próxima", links estáveis por chave; cerca de 15 perguntas frequentes iniciais.
- **Busca** em títulos, resumos, textos e palavras de busca; entende os dois nomes de cada espaço, ignora acentos e maiúsculas, aceita sinônimos. Sem resultado: mensagem gentil, fichas próximas e o caminho para o Ting.
- **Textos:** segunda pessoa, frases curtas, sem culpa; nomes da identidade **sempre com os dois** (título e alternativo).
- **Onde ficam:** arquivos **Markdown** no projeto, um por ficha e língua, versionados com o código (sem banco e sem tela de edição na v1). Depois, um editor de Markdown dentro da Urdi sobre os mesmos arquivos. Ficha sem tradução aparece em pt-BR com aviso discreto.
- **Retorno:** "Isso ajudou?" (sim/não e "o que faltou?", opcional) no fim de cada ficha; o "não" oferece o Ting.

### 8.2 Ting · Fale com a gente (lado do usuário; T017)
- **Onde se aciona:** pé do painel de Bragi, busca sem resultado, "não" do "Isso ajudou?", seção "Falar com a equipe" do manual e item fixo no menu da conta.
- **Abrir uma conversa:** assunto, tipo (dúvida, algo não funcionou, sugestão, conta e acesso, outro), mensagem, **anexos** (imagens PNG, JPG, WebP e PDF) e **contexto opcional** desmarcável (tela, ficha aberta, navegador, versão da Urdi; nunca dados da esteira). Confirmação gentil: "Recebemos. A Ratatosk já está levando seu recado."
- **Visitante sem conta** (manual aberto): pode abrir conversa com nome e e-mail, com confirmação do e-mail por link, limite de envios e verificação contra robôs; acompanha por link seguro; se criar conta com o mesmo e-mail, as conversas passam para o Ting dele.
- **Lista e conversa:** da mais recente para a mais antiga; mensagens em ordem; respostas **assinadas com o nome** do atendente ("Ana · Ratatosk").
- **Situações**, em linguagem gentil: aguardando a equipe ("a Ratatosk está cuidando"), aguardando o usuário ("tem resposta para você"), resolvida (reabre ao responder). Sinal discreto no menu quando há resposta nova, sem vermelho.
- **E-mail ao usuário:** só aviso, assunto e link.

### 8.3 Ratatosk · Equipe Urdi (lado da equipe; T017)
- **Fila aberta com autonomia:** conversa nova fica visível a todos os atendentes; qualquer um **pega**; os outros veem quem pegou. O administrador **pode delegar** a qualquer momento; o atendente pode **passar adiante** ou **devolver à fila**, com nota interna.
- **Caixa de entrada** com filtros (situação, tipo, responsável, sem responsável, minhas, risco); ordem padrão: maior risco primeiro, depois as que aguardam a equipe há mais tempo.
- **Notas internas** que o usuário nunca vê; citar um colega (@nome) manda e-mail.
- **Painel do administrador:** fila aberta, por responsável, tipo e risco; tempos até pegar, até a primeira resposta e até resolver, comparados ao normal.
- **Histórico completo** de cada conversa (abertura, quem pegou, respostas, delegações, alertas, mudanças de situação), nada se apaga. **E-mail aos envolvidos** a cada novidade; o administrador pode **seguir** qualquer conversa.
- **"Virar ficha":** marca a conversa como fonte de uma ficha ou pergunta frequente de Bragi, escrita sem dados do usuário.
- **Registro de conhecimento** ao resolver (problema, solução, categoria, tela, sugestão; sem dados pessoais): preenchimento manual opcional na v1; escrito por IA (agente de fechamento) na v3.

### 8.4 Agente vigia da fila (parte sem IA na v1)
- Olha continuamente as conversas em aberto, mede o risco de cada uma sair da curva normal e avisa a equipe.
- **Tempo normal** por tipo de conversa, a partir do histórico: mediana (normal), percentil 75 (atenção), percentil 90 (intervenção), recalculados uma vez por dia numa janela móvel (ex.: 90 dias). **Enquanto não houver volume** (ex.: menos de 30 conversas do tipo), valem **limites fixos** do administrador (ex.: atenção em 1 dia útil, intervenção em 2); a troca é automática. O tempo conta em **horário de atendimento**.
- **Níveis:** tranquila (sem marca), atenção ("pede atenção"), intervenção ("precisa de cuidado agora").
- **Sinais objetivos:** sem responsável há mais que o normal, reaberta, idas e vindas acima do normal, atendente sobrecarregado.
- **Avisos:** atenção ao responsável (ou à fila); intervenção ao responsável e ao administrador, com o motivo; um por nível por conversa, com lembrete só se nada mudar. Tudo no histórico.
- **Estatísticas de atendimento** (volume, tempos com mediana e percentis, atenção e intervenção, carga por atendente, horários de pico), sempre agregadas.
- **v3 (com IA):** leitura do tom e da gravidade, sugestão de quem pega e da próxima ação, resumo no alerta.

### 8.5 Anexos do Ting
- **Exceção consciente** à regra "a Urdi não guarda arquivos no próprio servidor": os anexos pertencem à conversa com a equipe, não à esteira.
- Guardados fora da pasta pública, servidos só a quem participa da conversa, com nome interno aleatório e verificação do tipo real do arquivo. Tamanho máximo por arquivo: **5 MB** (confirmado em 11/12/2026).
- Entram na exportação; são apagados na exclusão da conta.

---

## 9. Métricas e privacidade (T016)

### 9.1 Princípios
1. Medir para melhorar a Urdi, nunca para vigiar a pessoa. Toda métrica tem uma pergunta de produto por trás.
2. Mínimo necessário: mede-se o comportamento (tocou, abriu, escolheu), **nunca o conteúdo**.
3. Agregado sempre que possível. Um número só aparece no painel quando representa **pelo menos 5 pessoas**.
4. **Sem terceiros:** nenhuma ferramenta externa de análise, nenhum rastreador, nenhuma venda ou troca de dados, nem no manual aberto. Tudo no servidor da Urdi.
5. Transparência sobre o que se mede e os cookies usados.
6. **Nada sobre saúde:** nenhuma métrica tenta adivinhar condição, humor ou produtividade.

### 9.2 "Ajudar a melhorar a Urdi"
- Com a opção ligada (**padrão**), cada uso de recurso gera um registro pequeno com data, hora e um **pseudônimo** (nunca nome, e-mail ou texto do usuário).
- **Base legal:** legítimo interesse, com **direito de oposição**: desligar a opção a qualquer momento (Preferências › Privacidade). Desligada, nenhum evento de uso é gravado; continuam só os registros técnicos (erros) e os de atendimento.

### 9.3 O que se mede e o que nunca se mede
- **Mede:** uso geral (ativos por dia, semana, mês; primeiro acesso; uso dos recursos; preferências escolhidas, inclusive o modo dos nomes); Bragi (fichas mais abertas e de onde, "Isso ajudou?", "o que faltou?" sem ligação com a pessoa por 12 meses, buscas sem resultado sem ligação com a pessoa, visitas do manual sem cookies); Ting (tempos, tipos, riscos, carga, fichas geradas); técnicas (erros, lentidão, falhas do Drive). IA a partir da v3 (pedidos por frente, créditos, custos, dúvidas por categoria).
- **Nunca mede:** conteúdo da esteira (nomes, anotações, textos do Pomodoro), texto das conversas do Ting, inferências sobre a pessoa, uso fora da Urdi.

### 9.4 Retenção
| Momento | O que é | Ligado à pessoa? | Prazo |
|---|---|---|---|
| Eventos recentes | registros com pseudônimo | sim | até 90 dias |
| Eventos anonimizados | os mesmos, com código aleatório novo a cada dia, só a data, sem eventos raros | não | sem prazo |
| Agregados | contagens e médias | não | sem prazo |

- **Enquanto a Urdi tiver menos de ~100 usuários**, os eventos são **apagados** aos 90 dias em vez de anonimizados.
- **Exclusão da conta:** apaga os dados da conta e os eventos recentes; **anonimiza as conversas do Ting** (sem nome, sem e-mail) e **apaga os anexos**; mantém eventos anônimos e agregados.
- Métricas guardadas num **esquema separado** do banco, com o pseudônimo à parte e acesso restrito.

### 9.5 Cookies
- **Só cookies essenciais** (sessão e proteção CSRF). Sem cookies de análise ou propaganda, por isso **sem banner**.
- **Mesmo sem banner**, o texto curto aparece em três lugares: Preferências › Privacidade; rodapé do manual e da tela de entrada ("Cookies e privacidade"); ficha de Bragi "O que a Urdi mede e quais cookies usa" (com a lista dos cookies, finalidade e duração). A política de privacidade aponta para a ficha.

### 9.6 Painel do administrador (v1)
- Agregados de uso, Bragi, Ting e técnicos, por período. Relatórios completos: v4.

### 9.7 Revisão jurídica
- **AR6-PRJ9-T18:** especialista em LGPD revisa a política de privacidade, os termos de uso e o contrato com o usuário (planos, créditos de IA, teste grátis, cancelamento, preço de fundador), junto com esta especificação, **antes da venda aberta**.

---

## 10. Requisitos transversais

### 10.1 Tecnologia e hospedagem
- Mesma stack do Midgard: **PHP >= 8.1, Slim 4, PHP-DI 7, MySQL (utf8mb4)**, Bootstrap 5 na interface, JavaScript simples **sem etapa de build**. Ver AR006-PRJ010-T001 e T002.
- Mesmo servidor do Midgard, publicação por FTP. Endereço segue o nome do produto (domínio de referência **urdi.app.br**, ou subdomínio), **configurável no .env**, sem endereço fixo no código.
- Banco, sessão e configuração separados do Midgard; a integração entre os dois (v2) é só pela API.
- Trabalhos em segundo plano: recálculo diário das notas, operações na nuvem com novas tentativas, agregação e anonimização das métricas, estatísticas e avisos do agente vigia.

### 10.2 Multilíngue
- Línguas do produto: **pt-BR, inglês e espanhol**; outras entram só com novos arquivos de tradução. Na v1, só o pt-BR traduzido.
- **Marca por mercado** (decidido em 11/12/2026): a marca e os nomes dos planos são definidos por mercado (língua ou domínio), como os demais textos. No Brasil: **Urdi**, **Urdi Fio**, **Urdi Bifrost**. Para o mercado em inglês, outra marca a definir (urdi.com e urdi.app estão ocupados). Nada no código depende da marca.
- Nenhum texto de interface (nem a marca, nem os títulos nórdicos) fixo no código: tudo em arquivos de tradução com chaves estáveis. pt-BR é a língua padrão e de reserva.
- Valores fixos gravados como **códigos neutros** e traduzidos só na exibição.
- Datas, horas e números no formato da língua; guardados em UTC e convertidos para o fuso do usuário. A semana do método vai de segunda a domingo.
- O que o usuário escreve não é traduzido. E-mails e avisos traduzíveis. Layout com folga para textos mais longos.

### 10.3 Segurança
- **Proteção CSRF** em todas as rotas que alteram dados (POST, PUT, PATCH, DELETE), em formulários e em chamadas por JavaScript; sem token válido, 403 e nada gravado. Mesmo padrão escolhido para o Midgard (AR004-PRJ007-T001).
- Rotas GET nunca alteram dados.
- Cookies de sessão com HttpOnly, Secure e SameSite. **HTTPS** em todo o sistema.
- Senhas só como hash seguro (a senha é opcional); códigos de acesso por e-mail com validade curta, uso único, limite de tentativas e ligados ao navegador que os pediu; sessões com nome, que o usuário desconecta; 2FA opcional; limite de tentativas de login.
- Tokens de acesso à nuvem guardados criptografados.
- HTML das anotações limpo no servidor; uploads do Ting com tipo verificado; limite de envios por minuto no Ting.
- Separação total entre usuários em toda consulta e gravação.
- **Auditoria** das mudanças e **backups criptografados**, no padrão do Midgard.
- Testes automatizados para a proteção CSRF e para a separação entre usuários.

### 10.4 Histórico e "nada se apaga"
- Nenhum item é apagado fisicamente durante o uso: encerrar, descartar, cancelar e arquivar mantêm o histórico. A exclusão da conta é a única exceção.
- Toda mudança relevante (status, movimentação, fechamento de rotina, movimentos das ações do Pomodoro, mudanças de lugar e de código, versões de anotações, configuração da prioridade) fica registrada com data, hora, autor e origem. **Muninn · Histórico do item** mostra isso em cada item.

### 10.5 Interface
- **Responsiva:** celular e computador, pelo navegador.
- Navegação pelos espaços: Skuld, Verdandi, Urd e Yggdrasil, com Orvalho, Bragi e Ting, conforme o modo dos nomes.
- **Linguagem gentil** e **visual calmo** em todas as telas.
- **Huginn** (botão flutuante) em todas as telas.
- **Acessibilidade:** contraste, navegação por teclado, textos alternativos, respeito às preferências do sistema operacional; no modo "os dois", leitores de tela leem título e alternativo juntos; nos outros, o outro nome entra como rótulo acessível.
- Um único componente monta os nomes conforme o modo.

### 10.6 Fuso horário e "dia"
- Todo cálculo de "hoje", "fim do dia", semana e mês usa o **fuso do usuário**: nota diária, adiar, "vi hoje", fechamento do dia, rotinas, indicadores do Pomodoro.

### 10.7 API e preparação para a v2 e a v3 (T008, T012)
- **API REST** (`/api/v1/...`) para tudo o que as telas fazem: **um cardápio só** de operações, usado pelas telas (v1), pela API de integração com token (pronta na v1, aberta ao usuário na v2), pelo MCP (v2) e pela Urdi que conversa (v3). Nada acessa o banco por fora.
- Convenções: JSON; itens identificados pelo código único, aceitando o fragmentado com leitura tolerante; respostas com os dois códigos; códigos neutros; erros com código estável e mensagem traduzida; listas paginadas; **chave de repetição segura** (`Idempotency-Key`) nas criações; limites de uso.
- **Origem do registro** em toda gravação (`tela`, `api`, `mcp`, `ia`, `importacao`).
- **Desfazer:** toda operação que grava devolve o identificador da alteração na auditoria; as gravações leves (ROE e "vi hoje") e as do Pomodoro podem ser desfeitas. Desfazer grava uma operação nova; nada é apagado.
- **Só pelas telas**, nunca por token, MCP ou IA: conta e segurança, assinatura e créditos, exportar e excluir, privacidade, Ting (o usuário abre e responde pelas telas), Ratatosk e painel.
- A v1 **não faz nenhuma chamada a IA** e não tem custo de tokens.

### 10.8 Migração da planilha (AR006-PRJ013)
- A v1 importa a planilha atual de Guilherme: áreas, ACs, PRJs, tarefas, rotinas, checklist, histórico, registro, tags e links das pastas.
- Os códigos com zeros viram números; os **códigos únicos são atribuídos na ordem dos códigos fragmentados**.
- As observações das tarefas viram anotações raiz "Observações (planilha)", com a data da última atualização.
- As pastas atuais (`EsteiraDeProducao/esteira-...`) são escolhidas uma vez pelo seletor do Google e **reorganizadas** na nova estrutura, com os novos nomes e descrições. **Nenhum arquivo é apagado.** Itens e tarefas sem pasta ganham pasta.
- A verificar na migração: se a escolha da pasta pelo seletor dá acesso a tudo dentro dela ou só à pasta.
- Gravações com origem `importacao`.
- **Rotinas (v1.1):** o tipo "mensalmente no dia X", já usado na planilha (AR4-AC1-R3 Pagar contas), é importado como está; as rotinas "semanalmente antes do dia X" recebem antecedência 7, que é a regra fixa da planilha.

---

## 11. Fora da v1 (roadmap)

**v1.1** (ajustes sobre a v1 publicada; AR6-PRJ14): frequências fixas "mensalmente no dia X" e "mensalmente antes do dia X"; antecedência configurável nas frequências "antes do dia X" (seção 4). As versões seguintes continuam como abaixo.

| Item | Versão | Preparado na v1? |
|---|---|---|
| Servidor MCP para várias IAs; tokens pessoais com "só ver" / "ver e mudar" e limite por área; tela "O que as integrações fizeram" (Urdi Bifrost) | v2 | API completa, código único, origem, desfazer |
| Ponte com o módulo de projetos do Midgard; webhooks (a avaliar) | v2 | integração só por API |
| A Urdi conversa: estruturar pedidos, consultar e explicar, organizar, registrar, ajudar a usar a Urdi; grava direto só o leve (ROE, "vi hoje") e propõe o resto; texto primeiro, áudio depois | v3 | API, origem, desfazer, preferência da conversa, Huginn preparado |
| Créditos de IA, cupons, compra avulsa | v3 | plano, ciclo, situação, preço travado |
| Agente de fechamento e leitura com IA do agente vigia | v3 | registro de conhecimento manual |
| Leitura de documentos do Drive pela IA | v3 | arquivos conhecidos |
| Relatórios e indicadores gráficos | v4 | dados e histórico guardados desde a v1 |
| Notificações e lembretes (rotinas, prazos) | v4 | — |
| App da Urdi | v5 | API |
| App do Pomodoro | v6 | API |
| Colaboração: apoiador que acompanha (Fylgja) | v7 | dono e autoria em todo registro |
| Colaboração: delegar tarefa | v8 | dono e autoria em todo registro |
| Colaboração: projeto compartilhado; body doubling no Pomodoro | v9 (body doubling na fase v7–v9) | dono e autoria em todo registro |
| Cobrança, teste grátis, planos e preço de fundador | quando a Urdi for vendida | plano e situação da assinatura na conta |
| Traduções para inglês e espanhol | a definir | arquivos de tradução, códigos neutros |
| Outras nuvens além do Google Drive | se houver demanda, depois de estudadas | serviço e identificador em cada pasta |
| Código de acesso por WhatsApp ou SMS (estimativas de 12/12/2026: WhatsApp de ~R$ 0,04 a ~R$ 0,19 por código; SMS ~R$ 0,06; o WhatsApp exige conta comercial e modelo de mensagem aprovados pela Meta) | a definir, depois da cobrança | código de acesso com canal |
| Editor de Markdown das fichas de Bragi; vídeos e tour opcional | depois da v1 | fichas em Markdown |
| Responder ao Ting pelo próprio e-mail | depois da v1 | — |

Também fora da v1:
- Medir o tempo gasto em cada tarefa ou ação.
- Revisão obrigatória do ROE.
- Limitar a quantidade de ações por bloco do Pomodoro.
- Visão de calendário e linha do tempo; exportar uma visão para arquivo.
- Configuração da prioridade por área.

---

## Revisão da T009: inconsistências corrigidas nesta versão
1. **Roadmap:** apps passam a v5 e v6; colaboração a v7–v9; relatórios e notificações a v4 (T012). Fylgja passa de v6 para **v7** (a T015 ainda citava v6).
2. **Agrupador:** a v7 dizia "sem pasta"; a T006 deu a ele uma pasta organizadora. Agora: sem pasta do item, com pasta organizadora (2.4, 2.13).
3. **Última movimentação:** passa a incluir a criação de anotações e respostas (T004), que a v7 não citava (3.5).
4. **Rotinas:** "a rega" vira **Orvalho** (seção 4); a nota das rotinas ganha o sentido da complexidade configurável à parte (T003).
5. **Nome das pastas:** deixa de ser `esteira-<código>`; passa a **código único + nome** (T006). O ponto em aberto da v7 sobre códigos está resolvido (2.0).
6. **Arquivos no servidor:** a regra "a Urdi não guarda arquivos" ganha a exceção consciente dos anexos do Ting (8.5).
7. **Papéis:** entra o **atendente** (7.1).
8. **Prompt do Pomodoro:** o nível de energia nas ações já está no prompt (desde a -v5) e a origem do registro já foi corrigida na -v8; a pendência da v7 está encerrada.
9. **Tamanho máximo dos anexos do Ting:** a T017 deixava para a T007, que não definiu. Definido em 5 MB por arquivo (confirmado por Guilherme).

## Decisões de 11/12/2026 (fechamento da T009)
1. Especificação **aprovada** como a versão 1 fechada (v8 sem alterações, publicada como v9).
2. Limite de **5 MB** por anexo do Ting confirmado.
3. "Requisitos - rodada 2" atualizado na **-v6** com o roadmap novo; continua como registro da rodada, e a referência da versão 1 é esta especificação.

## Decisão de 11/12/2026 (AR6-PRJ9-T10)
1. Nome do produto: **Urdi** (antes Norna), com planos **Urdi Fio** e **Urdi Bifrost**.
2. **Marca por mercado:** Urdi no Brasil (talvez também na América Latina); marca para o inglês a definir na ida internacional.
3. Próximos passos de Guilherme: registrar urdi.app.br, criar @urdi e fazer o pedido da marca no INPI (classes 42 e 9).

## Decisões de 12/12/2026 (AR6-PRJ10-T3)
1. **Entrar com código por e-mail** (6 dígitos, 10 minutos, uso único, anulado por um novo pedido ou por 5 tentativas erradas, ligado ao navegador que o pediu, resposta igual exista ou não o e-mail) como jeito principal de entrar. Senha opcional; a conta pode nascer sem senha. Só e-mail por enquanto.
2. **"Lembrar este aparelho":** 7 dias renovados a cada uso, com teto de 30 dias; sem marcar, a sessão termina ao fechar o navegador.
3. **Sessões com nome**, que o usuário vê, renomeia e desconecta (uma ou todas as outras); aviso por e-mail de novo acesso.
4. **A nuvem é opcional:** a Urdi funciona inteira sem ela (já previsto na 7.5; agora explícito em 2.13 e 7.6).

## Decisões de 12/12/2026 (AR6-PRJ10-T3, segunda rodada)
1. **Agrupador e AC vinculada de qualquer área**, com seletor por busca, mesma área primeiro, recentes no topo (2.4).
2. **O tipo do item não muda** depois de criado (2.4).
3. **"Mensalmente" no último dia do mês** quando o dia não existe; vale para bimestral, trimestral, semestral e anual (4.5).
4. **Rotinas escorregadias** ficam pendentes até serem fechadas: sem próxima execução, sem oferta de abandono, com **fator de espera** na nota (1 + dias na fila ÷ D, seguindo o ajuste do fator de parada) e sinal gentil. A oferta de abandono fica só nas fixas (3.2, 4.6).
5. **Recálculo diário** por tarefa agendada (cron) no servidor, com garantia no primeiro acesso do dia (3.4). O servidor tem agendamento de tarefas e, ao que tudo indica, SSH.

## Decisões de 14/12/2026 (AR6-PRJ14 – Urdi – v1.1)
1. **A v1 está codificada e publicada.** Os ajustes novos formam a **v1.1**, que entra no roadmap (1.6, 11).
2. **Frequência fixa "mensalmente no dia X"** (parâmetro: dia do mês). Próxima realização: o próximo dia X do mês, à 00:00; entra na fila à 00:00 desse dia. Origem: a rotina "Pagar contas", no dia 6 de cada mês.
3. **Frequência fixa "mensalmente antes do dia X"**, com o mesmo padrão de nome de "semanalmente antes do dia X"; o dia X é o prazo-limite.
4. **Antecedência configurável** nas frequências "antes do dia X": segundo parâmetro, escolhido em cada rotina, **padrão de 7 dias** (semanal: 1 a 7; mensal: 1 a 28). A "semanalmente antes do dia X", que antes entrava na fila sempre 7 dias antes, ganha o mesmo parâmetro; as rotinas existentes ficam com 7.
5. **Dia do mês que não existe** nos tipos mensais fixos: vale o último dia do mês, como nas escorregadias.
6. As duas frequências novas são **fixas**: seguem a oferta "fechar como abandonado e seguir" (4.6).
