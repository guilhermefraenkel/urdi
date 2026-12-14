# Urdi · Operações da API e ferramentas do MCP

> **Versão 3 (11/12/2026): nome do produto trocado de Norna para Urdi** (decisão de Guilherme na AR6-PRJ9-T10, depois da busca no INPI). Nenhuma outra mudança de conteúdo; as linhas abaixo sobre versões e aprovação se referem às versões anteriores. Referência geral: "Especificação funcional -v10.md".

Tarefa: AR006-PRJ009-T008 · Projeto: AR006-PRJ009 – Esteira – Especificação e modelo de dados
**Versão 2 (11/12/2026) – versão final, aprovada por Guilherme.** Versão anterior na mesma pasta (-v1).
Novidades da v2: as três perguntas respondidas: escopo do MCP aprovado; permissões "só ver" e "ver e mudar" com a opção "limitar a algumas áreas"; a Urdi confia na IA cliente para pedir o sim, sem proposta pendente nas telas.
Base: "Modelo de dados -v2.md" (T007), "Especificação funcional -v7.md", "Escopo da IA assistente -v3.md" (T012), "Integração com o Google Drive -v2.md" (T006), "Ting e Ratatosk - comunicação com a equipe -v4.md" (T017), "Métricas de uso e LGPD -v2.md" (T016), "Prompt de criação do módulo Pomodoro -v7.md".

---

## 1. Três portas, um cardápio
| Porta | Quem usa | Versão | Autenticação |
|---|---|---|---|
| **API das telas** | as telas da Urdi (navegador) | v1 | sessão + CSRF |
| **API de integração** | integrações, Midgard, scripts do usuário | v1 pronta; aberta ao usuário na v2 | token pessoal (Bearer) |
| **MCP** | IAs de vários fornecedores (Urdi Bifrost) | v2 | autorização do usuário pelo padrão do MCP (OAuth) |
| **A Urdi que conversa** | a IA da própria Urdi | v3 | interna, em nome do usuário |

- **Um cardápio só:** as quatro portas chamam as **mesmas operações**, com as mesmas regras, a mesma separação entre usuários e o mesmo histórico (T012, princípio 2). Nada acessa o banco por fora.
- Cada porta grava a sua **origem do registro**: `tela`, `api`, `mcp`, `ia` (e `importacao` na migração).

## 2. Convenções da API
- Endereço com versão: `/api/v1/...`. Mudanças que quebram compatibilidade só numa `v2` da API.
- JSON em tudo. Datas e horas em ISO 8601 com fuso; datas "do dia" no fuso do usuário.
- **Itens identificados pelo código único** (`codigo: 1234`). Toda entrada que aceita código aceita também o **código fragmentado**, com ou sem zeros, convertido pela leitura tolerante (T007, seção 3.2). As respostas trazem os dois códigos.
- **Valores fixos como códigos neutros** (status, tipos, energia...). Mensagens para pessoas na língua do usuário (ou `Accept-Language`).
- **Erros** com código neutro estável (ex.: `tarefa_sem_item_dono`, `agrupador_nao_tem_tarefas`) e mensagem traduzida.
- **Listas paginadas**, com filtros e ordenação explícitos.
- **Chave de repetição segura** (cabeçalho `Idempotency-Key`) em toda operação que cria algo: se uma IA ou integração repetir o pedido por falha de rede, nada é criado duas vezes.
- **Limites de uso** por token e por minuto, com resposta clara quando atingidos.
- **Desfazer:** toda operação que grava devolve o identificador da alteração (auditoria), que pode ser desfeita pela operação `desfazer` quando a regra permitir.

## 3. Catálogo de operações (v1)
Nomes funcionais em português. Cada linha vira uma rota REST e, quando marcada com **M**, também uma ferramenta do MCP (v2).

### 3.1 Fila e consulta
| Operação | O que faz | M |
|---|---|---|
| `fila_tarefas` | rotinas na fila + tarefas, com filtros (energia, área, tag) e fila curta | M |
| `fila_acs`, `fila_prjs` | filas por nota | M |
| `proximo_item` | o primeiro da fila (modo foco), respeitando filtros e adiamentos | M |
| `por_que_esta_aqui` | explicação da nota de um item | M |
| `buscar` | busca por nome, código (inteiro) ou texto de anotações | M |
| `visao` | as visões de Yggdrasil: por área, AC, projeto-mãe, nota, tag, prazos, itens parados | M |
| `resumo_do_dia` | Skald: o que andou num dia | M |

### 3.2 Áreas, ACs e projetos
| Operação | O que faz | M |
|---|---|---|
| `listar_areas`, `criar_area`, `editar_area` | áreas (Mundos) e pesos | M |
| `listar_itens`, `ver_item` | ACs, projetos e agrupadores, com filtros | M |
| `criar_item` | AC, projeto ou agrupador (padrões 1 para o que faltar) | M |
| `editar_item` | nome, prioridade, complexidade, peso, AC vinculada, agrupador | M |
| `mudar_status_item` | ativar (grava referência = hoje), pausar, encerrar, descartar; ao encerrar ou descartar com tarefas abertas, pede a decisão sobre elas | M |
| `mover_item` | outra área ou outro agrupador (novo código fragmentado, histórico, pasta acompanha) | M |
| `registrar_andamento` | linha no Registro | M |
| `vi_hoje` | "vi hoje" (um por item por dia) | M |
| `marcar_tags` | substitui as tags do item | M |
| `adiar` | sai do modo foco até o fim do dia | M |

### 3.3 Tarefas e passos
| Operação | O que faz | M |
|---|---|---|
| `criar_tarefa` | exige item dono (AC ou projeto; nunca agrupador) | M |
| `editar_tarefa` | texto, prazo, energia | M |
| `mudar_status_tarefa` | a fazer, em andamento, feita (grava concluída em), cancelada | M |
| `mover_tarefa` | para outro item (novo código, histórico, subpasta acompanha) | M |
| `criar_passo`, `editar_passo`, `marcar_passo`, `reordenar_passos`, `arquivar_passo` | passos da tarefa | M |

### 3.4 Rotinas (Orvalho)
| Operação | O que faz | M |
|---|---|---|
| `listar_rotinas`, `ver_rotina` | com frequência, próxima realização e "na fila" | M |
| `criar_rotina`, `editar_rotina` | inclusive frequência e passos do checklist | M |
| `fechar_agendamento` | feito, feito parcialmente ou abandonado, com passos feitos e observação; calcula a próxima | M |
| `mudar_status_rotina` | pausar, retomar (pergunta se recalcula), encerrar | M |

### 3.5 Anotações
| Operação | O que faz | M |
|---|---|---|
| `listar_anotacoes` | em árvore, de um item, tarefa ou rotina | M |
| `criar_anotacao`, `responder_anotacao` | com citações de outros itens | M |
| `editar_anotacao` | gera versão | M |
| `listar_versoes`, `restaurar_versao` | histórico da anotação | M |
| `fixar_anotacao`, `arquivar_anotacao`, `restaurar_anotacao` | arrumação | M |

### 3.6 Pastas e arquivos (T006)
| Operação | O que faz | M |
|---|---|---|
| `abrir_pasta` | link da pasta do item (cria se faltar) | M |
| `listar_arquivos` | arquivos que a Urdi conhece na pasta | M |
| `adicionar_arquivo` | grava um arquivo na pasta do item no Drive | M |
| `trazer_do_drive` | registra arquivos escolhidos pelo seletor do Google | (só tela) |
| `reorganizar_pastas` | aplica de novo nomes, estrutura e descrições | (só tela) |

### 3.7 Pomodoro
| Operação | O que faz | M |
|---|---|---|
| `definir_ms`, `avaliar_ms` | Meta da Semana | M |
| `definir_vetores_dia`, `avaliar_vetores_dia` | UC e 3ATV | M |
| `iniciar_bloco`, `encerrar_bloco`, `estender_bloco` | relógio do bloco | M |
| `iniciar_pausa`, `encerrar_pausa`, `estender_pausa` | relógio da pausa | M |
| `programar_acao`, `registrar_fuga`, `marcar_acao` | execução | M |
| `triar_acao` | destino na triagem | M |
| `desdobrar_acao`, `definir_energia_acao` | | M |
| `capturar` | Huginn: Fuga dentro do bloco, ROE fora | M |
| `listar_backlog`, `listar_roe` | em árvore, com filtro de energia | M |
| `espurgar`, `promover` | ROE | M |
| `indicadores` | por bloco, dia, semana, mês | M |
| `historico_acao` | Muninn | M |
| `acoes_recorrentes` (listar, criar, editar, ativar) | | M |

### 3.8 Geral
| Operação | O que faz | M |
|---|---|---|
| `desfazer` | desfaz uma alteração, quando a regra permitir | M |
| `historico_item` | Muninn de qualquer item | M |
| `ver_preferencias`, `editar_preferencias` | língua, fuso, notação, modo dos nomes, fila curta, visual, prioridade (perfil e ajustes, com prévia) | só leitura no MCP |

### 3.9 Só pelas telas (nunca por token nem pelo MCP)
- Conta e segurança: senha, 2FA, jeitos de entrar, convites, tokens, conexão com a nuvem.
- Assinatura e créditos (quando existirem).
- **Exportar dados** e **excluir conta**.
- "Ajudar a melhorar a Urdi" e demais escolhas de privacidade.
- **Ting**: o usuário abre e responde conversas pelas telas (a IA pode sugerir abrir uma). **Ratatosk** (lado da equipe) e painel de métricas: só telas internas, com papel de atendente ou administrador.

## 4. Tokens e permissões
- O usuário cria **tokens pessoais** nas preferências (v2), com: nome ("Midgard", "meu script"), **permissão**, validade e revogação a qualquer momento.
- **Permissão (decidido em 11/12/2026):** **"só ver"** ou **"ver e mudar"**, mais a opção **"limitar a algumas áreas"**, desligada por padrão (sem ela, o token vale para todas as áreas). Com o limite, toda operação verifica a área do item; consultas como a fila mostram só as áreas liberadas. Serve à privacidade entre áreas da vida (ex.: uma IA usada para projetos criativos não vê áreas pessoais). Tudo na v2, junto com os tokens. O token aparece uma vez só; a Urdi guarda só o hash.
- O MCP usa a autorização padrão do protocolo: o usuário entra na Urdi e aprova o acesso da IA, com a mesma escolha de permissão (inclusive o limite por área).
- Tela "**O que as integrações fizeram**": lista das gravações com origem `api`, `mcp` ou `ia`, com filtro por token e o botão desfazer.

## 5. MCP (Urdi Bifrost, v2)
- Ferramentas = as operações marcadas **M**, com nome, descrição e parâmetros claros em linguagem natural (pensadas para serem entendidas por IAs).
- Recursos de leitura do MCP: fila do dia, resumo do dia, regras da Urdi (a mesma base de skills da T012), para a IA entender o método antes de agir.
- **Confirmação:** a Urdi não pede uma segunda confirmação para o que chega pelo MCP; quem conversa com o usuário e pede o sim é a IA cliente. Proteções do lado da Urdi: permissão do token (e limite por área), histórico com origem `mcp`, desfazer, limites de uso e nenhuma operação da seção 3.9. Decidido em 11/12/2026: menos burocrático e mais fluido do que deixar tudo como proposta nas telas.
- A Urdi que conversa (v3) usa as mesmas ferramentas, mas segue a autonomia da T012: grava direto só o leve (ROE e "vi hoje") e propõe o resto.

## 6. Midgard (v2)
- O Midgard é só mais um cliente da API de integração, com token próprio. A ponte com o módulo de projetos do Midgard será desenhada na v2; a API da v1 já basta para ela.
- Avisos automáticos para outros sistemas quando algo muda (webhooks): a avaliar na v2.

## 7. Correção no prompt do Pomodoro
- A origem do registro passa a usar os códigos do modelo de dados: **`tela` | `api` | `mcp` | `ia` | `importacao`** (no prompt v7 estava `manual` | `ia` | `api`). Feito no "Prompt de criação do módulo Pomodoro -v8.md".

## Decisões de 11/12/2026
1. **MCP:** todas as operações marcadas M; nada de conta, segurança, assinatura, exportar, excluir, privacidade e atendimento interno.
2. **Permissões:** "só ver" e "ver e mudar", com a opção "limitar a algumas áreas" (desligada por padrão), na v2.
3. **Confirmação no MCP:** a Urdi confia na IA cliente para pedir o sim; protege com permissão, histórico, desfazer e limites.
