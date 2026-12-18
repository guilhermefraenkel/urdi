# Urdi · rotas e ganchos (documento curto, atualizado a cada fase)

A documentação completa da API é a tarefa AR006-PRJ010-T007.

## Convenções em vigor

- **Erros**: código neutro estável e mensagem na língua da pessoa.
  ```json
  {"erro": {"codigo": "nao_encontrado", "mensagem": "Não encontramos o que você procurou...", "detalhes": {}}}
  ```
  Nas telas, os erros dos formulários aparecem no próprio formulário; os outros, numa página gentil.
- **CSRF**: toda rota POST, PUT, PATCH ou DELETE exige o cabeçalho `X-CSRF-Token` (JavaScript) ou o campo `_csrf` (formulário). O token está em `<meta name="csrf-token">`. Antes da entrada, ele vale para o navegador; depois, para a sessão: muda a cada entrada. A exceção são os pedidos a `/api/...` com `Authorization: Bearer`, que não usam cookie.
- **Autenticação**:
  - **Telas**: cookie de sessão (`COOKIE_SESSAO`), só com um token aleatório (o banco guarda o hash).
  - **API**: só `Authorization: Bearer urdi_...`. O cookie de sessão é ignorado na API.
  - Token `so_ver` só faz GET; nos outros métodos, a resposta é 403 `token_so_ver`.
- **Língua**: a da conta; antes da entrada, a do `Accept-Language`, com pt-BR de reserva. A resposta traz `Content-Language`.
- **Origem do registro**: `tela` pela sessão e `api` pelo token, definida pelo servidor (`Contexto::$origemRegistro`).

### Códigos de erro

| Código | Status | Quando |
|---|---|---|
| `nao_encontrado` | 404 | rota ou registro inexistente, **ou de outra conta** (não revela que existe) |
| `metodo_nao_permitido` | 405 | com o cabeçalho `Allow` |
| `requisicao_invalida` | 400/422 | dados que não dá para entender |
| `nao_autenticado` | 401 | sem sessão ou sem token válido |
| `sem_permissao` | 403 | papel sem acesso (ex.: convites sem ser administrador) |
| `csrf_invalido` | 403 | sem token CSRF válido |
| `token_so_ver` | 403 | token "só ver" tentando alterar |
| `muitas_tentativas` | 429 | limite de tentativas de acesso (`{minutos}`) |
| `email_invalido`, `nome_obrigatorio`, `fuso_invalido`, `idioma_indisponivel` | 422 | validação |
| `codigo_nao_confere`, `codigo_anulado` | 422 | código de acesso errado, vencido, de outro navegador, ou anulado após 5 tentativas |
| `senha_nao_confere`, `senha_atual_nao_confere`, `senha_curta`, `senha_longa`, `senha_confirmacao_diferente` | 422 | senha |
| `convite_invalido`, `recuperacao_invalida` | 410 | link usado ou fora do prazo |
| `convite_conta_existe` | 422 | já existe conta com o e-mail |
| `erro_interno` | 500 | registrado em `storage/logs/erros-AAAA-MM.log` |

## Rotas das telas

| Método | Caminho | O quê | Exige |
|---|---|---|---|
| GET | `/i18n/{idioma}.json` | catálogo de traduções para o JavaScript | — |
| GET | `/entrar` | entrada: pede o e-mail | — |
| POST | `/entrar` | mostra as opções (`etapa=senha` mostra o campo de senha); não consulta o banco | — |
| POST | `/entrar/codigo/pedir` | manda o código (resposta igual exista o e-mail ou não) | — |
| POST | `/entrar/codigo` | entra com o código (`email`, `codigo`, `lembrar`) | — |
| POST | `/entrar/senha` | entra com a senha (`email`, `senha`, `lembrar`) | — |
| POST | `/sair` | encerra a sessão atual | — |
| GET/POST | `/senha/esqueci` | pede o link de recuperação | — |
| GET/POST | `/senha/nova/{token}` | define a senha nova (`desconectar_outras`) | — |
| GET/POST | `/convite/{token}` | aceitar convite (nome e e-mail, sem senha); já manda o código | — |
| GET | `/` | página inicial provisória | sessão |
| POST | `/preferencias` | `modo_nomes`, `idioma`, `fuso` | sessão |
| POST | `/senha` | criar ou trocar a senha (`senha_atual` se já tiver) | sessão |
| POST | `/sessoes/{id}/nome` | renomear um acesso | sessão |
| POST | `/sessoes/{id}/encerrar` | desconectar um acesso | sessão |
| POST | `/sessoes/encerrar-outras` | desconectar todos os outros | sessão |
| POST | `/admin/convites` | gerar convite (`email` opcional, `dias`) | administrador |
| POST | `/dev/eco`, GET `/dev/esqueleto` | só fora de produção | — |

### Telas do Pomodoro (Fase 3 do módulo)

Todas pedem conta aberta e só leem; gravar é com `/app/v1/pomodoro`.

| Rota | Tela |
|---|---|
| `/pomodoro` | começo, com a sugestão de um próximo passo |
| `/pomodoro/semana`, `/pomodoro/dia` | planejamento da semana e do dia |
| `/pomodoro/programar` | programação: `?passo=` (`triagem`, `recorrentes`, `backlog`, `fila`, `roe`), `?energia=` e `?tudo=1` na fila. Com triagem pendente, só ela abre |
| `/pomodoro/backlog`, `/pomodoro/roe` | listas em árvore, com `?energia=` |
| `/pomodoro/recorrentes` | Ações Recorrentes |
| `/pomodoro/agora` | execução, fechamento ou pausa, conforme o momento |
| `/pomodoro/resumo` | Skald, com `?data=AAAA-MM-DD` |
| `/pomodoro/relatorios` | indicadores em tabelas: `?periodo=` (`bloco`, `dia`, `semana`, `mes`) e `?data=` |
| `/pomodoro/acoes/{id}` | uma ação, as partes e o Muninn |
| `/pomodoro/parametros` | tempos, língua e visual |

### Privacidade (só em `/app/v1`)

`PATCH /app/v1/preferencias/privacidade` com `ajudar_melhorar` (`true` ou `false`). Desligada, nenhum evento de uso da pessoa é gravado.

### Ajuda (Bragi; só em `/app/v1`)

| Método | Rota | O que faz |
|---|---|---|
| GET | `/app/v1/ajuda?q=` | busca nas fichas (até 10), sem ligar para acentos |
| GET | `/app/v1/ajuda/{chave}` | a ficha: `chave`, `titulo`, `resumo`, `html`, `exemplo`, `relacionadas` |
| POST | `/app/v1/ajuda/{chave}/vista` | a dica da primeira visita não volta a aparecer |

## Separação entre contas

Todo acesso a dados do usuário passa por `App\Suporte\Banco\DaConta`:
- os métodos `buscar`, `obter`, `inserir`, `atualizar` e `contar` acrescentam o `conta_id` sozinhos;
- `consultar` e `executar` recusam SQL sem `:conta_id`.

Registro de outra conta responde `nao_encontrado`. Serviços de linha de comando e tarefas agendadas usam `DaConta::daConta($id)`.

## API da esteira (Fase 3)

### Duas portas, as mesmas operações

| Porta | Quem usa | Autenticação | Origem gravada | Extras |
|---|---|---|---|---|
| `/api/v1` | integrações, scripts e o servidor MCP (`/mcp`, que grava a origem `mcp`; veja "Servidor MCP") | só `Authorization: Bearer urdi_...` | `api` | limite de uso por token |
| `/app/v1` | as telas (JavaScript) | cookie de sessão + `X-CSRF-Token` | `tela` | convites do administrador |

A origem é sempre definida pelo servidor: o cliente não manda `origem_registro`. Um token `so_ver` só faz GET.

### Formato das respostas

- **Leitura de um registro**: `{"dados": {...}, "avisos": [...]}`.
- **Listas**: `{"dados": [...], "paginacao": {"pagina": 1, "por_pagina": 25, "total": 40}}`. Use `?pagina=` e `?por_pagina=` (de 1 a 100; o padrão é 25).
- **Gravações**: `{"dados": {...}, "auditoria_id": 123, "avisos": [...]}`, com 201 quando cria. Algumas trazem mais campos, como `codigo_anterior` (mover), `tarefas_canceladas` (status) e `item` (registro e "vi hoje").
- **Avisos**: `{"codigo": "padrao_aplicado", "mensagem": "...", ...}`. São estes:
  - `padrao_aplicado`, com `campos`;
  - `nada_mudou`;
  - `codigo_mudou`, com `anterior` e `atual`;
  - `vi_hoje_ja_registrado`.
- **Códigos**: toda entidade vem com `codigo` (o único, número) e `codigo_fragmentado` (`AR1-PRJ1-T1`). Datas e horas vêm no fuso da pessoa, em ISO 8601.
- **Leitura tolerante do código** nas rotas `{codigo}`:
  - aceita `12`, `#12` (`%2312` na URL), `AR1-PRJ1`, `ar001-prj001` e espaços;
  - compara o código inteiro, então `AR1-PRJ1` nunca acha `AR1-PRJ10`;
  - um código antigo, de antes de uma mudança de lugar, ainda acha o registro e devolve o aviso `codigo_mudou`.

### Repetição segura e limite de uso

- **`Idempotency-Key`** (até 100 caracteres visíveis) em POST, PUT e PATCH, nas duas portas:
  - o mesmo pedido com a mesma chave, em até 24 horas, devolve a resposta guardada com o cabeçalho `Idempotency-Replayed: true`;
  - a chave usada com outro caminho ou outro corpo devolve 422 `chave_de_repeticao_usada`;
  - respostas 5xx não são guardadas.
- **Limite de uso** (só `/api/v1`): `API_LIMITE_POR_MINUTO` pedidos por token, por minuto (o padrão é 120).
  - Toda resposta traz `X-RateLimit-Limit` e `X-RateLimit-Remaining`.
  - Acima do limite, a resposta é 429 `limite_de_uso`, com `Retry-After`.

### Rotas (prefixe com `/api/v1` ou `/app/v1`)

| Método | Caminho | O quê |
|---|---|---|
| GET | `/eu` | a conta (e, por token, o token em uso) |
| GET, POST | `/areas` | listar (`?arquivadas=1`) e criar (`nome`, `peso` 1–3, que vale 1 se não vier, com aviso) |
| GET | `/areas/sugeridas` | as seis áreas sugeridas, na língua da pessoa |
| GET, PATCH | `/areas/{codigo}` | ver e editar (`nome`, `peso`, `ordem`, `arquivada`) |
| GET | `/itens` | listar; filtros `tipo`, `status`, `area`, `tag`, `agrupador`, `ac_vinculada`, `busca`, `area_primeiro`; `ordem` = `codigo`, `nome`, `nota`, `movimentacao`, `criacao` ou `uso_recente` |
| POST | `/itens` | criar: `tipo` (`ac`, `projeto`, `agrupador`), `area`, `nome`, `status`, `prioridade`, `complexidade`, `peso_ac`, `agrupador`, `ac_vinculada` (as tags vão por `PUT /itens/{codigo}/tags`) |
| GET, PATCH | `/itens/{codigo}` | ver (com tarefas, registro e, no agrupador, os projetos) e editar (o tipo não muda) |
| POST | `/itens/{codigo}/status` | `status`; para encerrar ou descartar com tarefas abertas: `decisao_tarefas` = `cancelar` ou `manter` (sem ela, 409 `decisao_tarefas_abertas` com as tarefas em `detalhes`) |
| POST | `/itens/{codigo}/mover` | `area` (código novo, histórico do item e das tarefas) e/ou `agrupador` (`null` tira) |
| POST | `/itens/{codigo}/andamento` | registrar andamento (`texto`); movimenta o item |
| POST | `/itens/{codigo}/vi-hoje` | "vi hoje": 201, ou 200 com `ja_registrado: true` se já houve hoje |
| PUT | `/itens/{codigo}/tags` | `tags`: a lista completa (nomes ou ids); não movimenta |
| GET | `/itens/{codigo}/historico` | o Muninn do item |
| GET, POST | `/tags` | listar (`?arquivadas=1`) e criar (`nome` sem vírgula, `descricao`, `cor` `#RRGGBB`) |
| PATCH | `/tags/{id}` | editar |
| POST | `/tags/{id}/arquivar` | arquivar (`arquivada: false` desarquiva) |
| POST | `/tarefas` | criar: `item` (AC ou projeto), `texto`, `status`, `energia`, `prazo` (AAAA-MM-DD) |
| GET, PATCH | `/tarefas/{codigo}` | ver (com passos) e editar |
| POST | `/tarefas/{codigo}/status` | `a_fazer`, `em_andamento`, `feita` (grava `concluida_em`), `cancelada` |
| POST | `/tarefas/{codigo}/mover` | `item`: número novo no destino, com histórico |
| POST | `/tarefas/{codigo}/vi-hoje` | "vi hoje" no item dono |
| GET | `/tarefas/{codigo}/historico` | histórico da tarefa |
| GET, POST | `/tarefas/{codigo}/passos` | listar e criar passos (`texto`) |
| PUT | `/tarefas/{codigo}/passos/ordem` | `passos`: todos os ids, na ordem nova |
| PATCH | `/tarefas/{codigo}/passos/{passo}` | editar o texto |
| POST | `/tarefas/{codigo}/passos/{passo}/marcar` | `feito`: true ou false |
| POST | `/tarefas/{codigo}/passos/{passo}/arquivar` | arquivar o passo |
| GET | `/buscar` | `q` (nome, texto ou código inteiro) e `limite`; devolve `dados` e `por_codigo` |
| GET | `/historico/{codigo}` | histórico de qualquer código: `entidade`, `mudancas` (com `pode_desfazer`) e `codigos_anteriores` |
| POST | `/desfazer` | `auditoria_id`; vale para o "vi hoje" e para o último movimento de uma ação do Pomodoro |
| GET, PATCH | `/preferencias` | `notacao_codigo`, `modo_nomes`, `fila_curta_qtd`, `modo_escuro`, `reduzir_animacoes`, `celebracao`, `idioma`, `fuso_horario` |
| GET, POST | `/admin/convites` | **só em `/app/v1`**, só administrador: listar e gerar (`email`, `dias`) |

Toda mudança numa tarefa, inclusive nos passos, grava `atualizada_em` e movimenta o item dono. Tags, nome e prioridade não movimentam.

### Códigos de erro da esteira

| Código | Status | Quando |
|---|---|---|
| `codigo_nao_encontrado` | 404 | código inexistente ou de outra conta |
| `tag_nao_encontrada` | 404 | tag inexistente |
| `requisicao_invalida` | 400 | corpo que não é um objeto JSON |
| `campo_desconhecido` | 422 | campo que a operação não aceita (inclusive `origem_registro`) |
| `nome_obrigatorio`, `texto_obrigatorio`, `texto_longo`, `valor_fora_da_faixa`, `opcao_desconhecida`, `data_nao_reconhecida` | 422 | validação, com `detalhes.campo` |
| `area_obrigatoria`, `tipo_nao_muda`, `destino_obrigatorio` | 422 | item |
| `agrupador_sem_prioridade`, `agrupador_nao_tem_tarefas`, `agrupador_sem_registro`, `agrupador_so_em_projeto`, `agrupador_tipo_errado` | 422 | regras do agrupador |
| `peso_ac_so_em_ac`, `ac_vinculada_so_em_projeto`, `ac_vinculada_tipo_errado` | 422 | AC |
| `decisao_tarefas_abertas` | 409 | encerrar ou descartar com tarefas abertas sem `decisao_tarefas` |
| `tarefa_sem_item_dono`, `passo_arquivado`, `ordem_dos_passos_incompleta` | 422 | tarefas e passos |
| `vi_hoje_nao_existe_em_rotina` | 422 | "vi hoje" numa rotina |
| `tag_arquivada`, `nome_de_tag_com_virgula`, `cor_nao_reconhecida` | 422 | tags |
| `tag_ja_existe` | 409 | tag com o mesmo nome |
| `ja_desfeita` | 409 | desfazer duas vezes |
| `desfazer_nao_permitido` | 422 | ação que não pode ser desfeita |
| `chave_de_repeticao_invalida`, `chave_de_repeticao_usada` | 422 | `Idempotency-Key` |
| `limite_de_uso` | 429 | limite por minuto |
| `numero_ja_usado` | 422 | importação com número já usado |

## Nota, filas e rotinas (Fase 4)

### A nota

- **AC e PRJ** = peso da área × fator × prioridade^E × C × idade × parada.
- **Rotina** = peso da área × peso da AC × prioridade^E × C_rotina × espera. A espera vale só nas escorregadias que estão na fila.
- **Quem tem nota:** só itens ativos (nunca agrupadores) e só rotinas ativas. Os outros ficam com `nota: null`.
- **Dias:** contados em dias inteiros, no fuso da pessoa.
- **Recálculo:**
  - na hora, a cada mudança que afeta a nota: prioridade, complexidade, pesos, status, vínculo, movimentação e configuração;
  - uma vez por dia, pelo comando agendado (veja abaixo);
  - se o comando não rodou, no primeiro acesso do dia a uma fila ou ao "por que está aqui?".

### Rotas (prefixe com `/api/v1` ou `/app/v1`)

| Método | Caminho | O quê |
|---|---|---|
| GET | `/fila/acs`, `/fila/prjs` | ACs ou projetos ativos, da maior nota para a menor; filtros `area` e `tag` |
| GET | `/fila/tarefas` | primeiro as rotinas na fila (pela nota), depois as tarefas abertas de itens ativos (pela nota do item; no mesmo item, as com prazo primeiro, da data mais próxima, depois as sem prazo, pela criação); filtros `energia` (o nível e as sem energia), `area` e `tag` |
| GET | `/fila/proximo` | modo foco: o primeiro da fila de tarefas, sem os adiados (mesmos filtros) |
| POST | `/fila/adiar` | `codigo` de uma tarefa ou rotina: sai do modo foco até o fim do dia local; não muda a nota nem movimenta; devolve o `proximo` |
| GET | `/por-que/{codigo}` | "por que está aqui?" de um item ou rotina: `nota`, `fatores` (cada um com valor e efeito) e `frase` |
| GET | `/prioridade` | a configuração atual e os perfis prontos, com nome e descrição traduzidos |
| GET | `/prioridade/previa` | os 5 primeiros de cada fila com a configuração proposta (parâmetros na URL: `perfil` e/ou ajustes), ao lado dos atuais; **não grava** |
| PATCH | `/prioridade` | `perfil` e/ou ajustes; grava o histórico, recalcula todas as notas e avisa `fila_reorganizada` |
| GET, POST | `/rotinas` | listar (filtros `status`, `ac`, `area`, `na_fila`) e criar (veja abaixo) |
| GET, PATCH | `/rotinas/{codigo}` | ver e editar (`nome`, `prioridade`, `complexidade`, `frequencia_tipo`, `frequencia_parametro`, `frequencia_antecedencia_dias`, `proxima_realizacao`) |
| POST | `/rotinas/{codigo}/fechar` | `status` (`feito`, `feito_parcialmente`, `abandonado`), `passos` (ids feitos; sem a lista, valem os marcados) e `observacao` |
| POST | `/rotinas/{codigo}/aceitar-oferta` | só nas fixas com a oferta de pé: fecha como abandonado e segue |
| POST | `/rotinas/{codigo}/status` | `ativa`, `pausada`, `encerrada`; ao retomar com a data no passado, `decisao_recalcular` = `recalcular` ou `manter` |
| GET | `/rotinas/{codigo}/fechamentos` | o histórico de agendamentos fechados |
| GET | `/rotinas/{codigo}/historico` | o Muninn da rotina |
| POST | `/rotinas/{codigo}/passos` | novo passo do checklist (`texto`); o código é `AR1-AC1-R1-P1` |
| PUT | `/rotinas/{codigo}/passos/ordem` | `passos`: todos os ids, na ordem nova |
| PATCH | `/rotinas/{codigo}/passos/{passo}` | editar o texto |
| POST | `/rotinas/{codigo}/passos/{passo}/marcar` | `feito` neste agendamento |
| POST | `/rotinas/{codigo}/passos/{passo}/arquivar` | arquivar |

**Filas:**
- Respeitam a fila curta (`fila_curta_qtd`, padrão 5): `{"dados": [...], "fila": {"total": 8, "mostrando": 5, "alem": 3}}`. Para a lista toda, use `?tudo=1`.
- Cada entrada traz `posicao`. Na fila de tarefas, cada entrada traz também `tipo` (`rotina` ou `tarefa`).
- As tarefas trazem o item dono com prioridade, complexidade, nota e tags.

**Criar rotina:**
- `ac`, `nome`, `frequencia_tipo` e `frequencia_parametro`.
- `frequencia_antecedencia_dias` (v1.1): só nos tipos "antes do dia"; 7 se não vier.
- `prioridade` e `complexidade`: 1 se não vierem, com o aviso `padrao_aplicado`.
- `proxima_realizacao` (opcional): `AAAA-MM-DD` (00:00 local) ou `AAAA-MM-DDTHH:MM`. Sem ela, o primeiro agendamento sai da regra da frequência, a partir de agora:
  - escorregadias: como num fechamento (diária: amanhã à 00:00);
  - fixas: o próximo ponto do calendário.
- `passos` (opcional): uma lista de textos.

**Frequências:**

| Tipo | Parâmetro |
|---|---|
| `a_cada_x_horas` | horas (1 a 8760) |
| `diaria`, `semanal`, `quinzenal`, `mensal`, `bimestral`, `trimestral`, `semestral`, `anual` | — |
| `diaria_na_hora`, `diaria_antes_da_hora` | `HH:MM` |
| `semanal_no_dia`, `semanal_antes_do_dia` | `seg`, `ter`, `qua`, `qui`, `sex`, `sab`, `dom` |
| `mensal_no_dia`, `mensal_antes_do_dia` (v1.1) | dia do mês, de 1 a 31; se o mês não tiver esse dia, vale o último |

**Antecedência** (v1.1): quantos dias antes do dia-limite a rotina entra na fila, à 00:00. Vai de 1 a 7 em `semanal_antes_do_dia` e de 1 a 28 em `mensal_antes_do_dia`; o padrão é 7. Só muda a entrada na fila: a `proxima_realizacao` continua sendo o dia-limite. Ao trocar de tipo sem informar a antecedência, a atual fica se couber no tipo novo; senão, vale 7.

**O que a rotina traz:**
- `na_fila`.
- `sinal`: nas escorregadias que estão na fila desde um dia anterior, por exemplo "Na fila desde 14/12/2026. Quer fazer agora?".
- `oferta`: nas fixas, quando o agendamento seguinte já entraria na fila.
- `frequencia.descricao`: a frequência em palavras.
- `frequencia.antecedencia_dias`: `null` nos tipos sem antecedência.
- `passos` e `andamento_passos`.

**Mudar a frequência** mantém o agendamento aberto e recalcula o "entra na fila em".

**Configuração da prioridade:**

| Campo | Valores |
|---|---|
| `perfil` | `equilibrio` (padrão), `comecar_leve`, `nada_para_tras`, `so_o_que_importa`; o resultado pode ser `personalizado` |
| `sentido_complexidade_itens`, `sentido_complexidade_rotinas` | `mais_complexo`, `mais_simples`, `ignorar` |
| `expoente_prioridade` | 1, 2 ou 3 |
| `divisor_idade` | 730, 365, 180 ou `null` (desligado) |
| `divisor_parada` | 180, 90, 30 ou `null`; vale também para a espera das rotinas |
| `fator_vinculo_ligado` | `true` ou `false` |

Mexer num ajuste vira `personalizado`. Se o resultado for igual a um perfil pronto, fica com o nome dele: escolher `equilibrio` é "voltar ao padrão".

### Comando agendado

```
php bin/urdi nota:recalcular-diario [--hora=3]
```

Rode-o pelo cron **de hora em hora**. A cada vez, ele recalcula as contas que cumprem duas condições:
- no fuso da conta, já passou da hora indicada (03:00 por padrão);
- a conta ainda não foi recalculada naquele dia (`conta.notas_recalculadas_dia`).

Assim, cada conta é recalculada uma vez por dia, na madrugada do seu fuso.

### Códigos de erro e avisos da Fase 4

| Código | Status | Quando |
|---|---|---|
| `rotina_sem_ac` | 422 | rotina sem AC, ou com um item que não é AC |
| `frequencia_parametro` | 422 | parâmetro que não combina com o tipo de frequência |
| `frequencia_antecedencia` | 422 | antecedência fora dos limites do tipo (v1.1) |
| `antecedencia_sem_uso` | 422 | antecedência num tipo que não é "antes do dia" (v1.1) |
| `rotina_nao_ativa` | 422 | fechar uma rotina pausada ou encerrada |
| `passo_nao_encontrado` | 404 | passo de outra rotina no fechamento |
| `sem_oferta_de_abandono` | 409 | aceitar uma oferta que não está de pé |
| `decisao_recalcular` | 409 | retomar com a próxima realização no passado sem `decisao_recalcular` |
| `sem_nota` | 422 | "por que está aqui?" de algo sem nota |

Avisos novos: `fila_reorganizada`, `oferta_abandono` (com `data`) e `na_fila_desde` (com `data`).

## Pomodoro (Fase 2 do módulo)

As mesmas convenções da esteira: duas portas, `auditoria_id` e `avisos` em toda gravação, `Idempotency-Key`, campos desconhecidos recusados. Ações, blocos, pausas e vetores usam o `id` (número); itens da esteira entram por qualquer forma do código e voltam com o atual.

### Rotas (prefixe com `/api/v1/pomodoro` ou `/app/v1/pomodoro`)

**O método e o relógio**

| Método | Caminho | O quê |
|---|---|---|
| GET | (vazio) | o que está acontecendo: `agora`, `hoje`, `bloco` aberto (ou `null`), `triagem`, `pausa`, `semana` e `vetores` de hoje |
| GET, PATCH | `/parametros` | `x_execucao_min` (1–180, padrão 25), `y_pausa_min` (1–60, 5), `z_descanso_min` (1–180, 15), `n_blocos_ate_descanso` (1–12, 4), `rotina_planejamento_semanal` e `rotina_planejamento_diario` (código da rotina ou `null`) |
| GET | `/semana` | a `semana` atual e a que falta avaliar (`a_avaliar`) |
| POST | `/semana` | definir a {MS}: `texto`, ou `manter: true` se a anterior foi Mantida; devolve `rotina_fechada` |
| POST | `/semana/avaliar` | `desfecho`: `concluida`, `mantida` ou `abandonada`, depois que a semana termina |
| GET | `/dia` | `vetores` de `?data=AAAA-MM-DD` (padrão: hoje) e os que esperam avaliação (`a_avaliar`) |
| POST | `/dia` | definir UC e 3ATV: `uc` e `atividades` (até 3; texto ou `{texto, ligada_a_uc}`); devolve `rotina_fechada` |
| POST | `/vetores/{id}/avaliar` | `avaliacao`: `atendi`, `parcial` ou `nao_atendi` |
| GET | `/dia/resumo` | Skald: `concluidas`, `andaram` e `itens_tocados` de `?data=` (padrão: hoje); só o que andou |
| GET | `/indicadores` | `?periodo=` `bloco`, `dia` (padrão), `semana` ou `mes`, o que contém `?data=` (padrão: hoje). Só blocos fechados contam; taxas de 0 a 1, ou `null` sem o que dividir; `itens_parados` é `null` em períodos passados |
| GET | `/indicadores/itens-parados` | itens ativos sem movimento há mais de 30 dias, com `dias_parado` |
| GET | `/blocos`, `/blocos/{id}` | os blocos de `?data=` (padrão: hoje) e um bloco |
| POST | `/bloco/programar` | abre a programação ou retoma a que está aberta (aí `auditoria_id` é `null`); devolve também a `triagem` |
| POST | `/bloco/iniciar` | começa a execução; exige a triagem feita |
| POST | `/bloco/estender` | `minutos`; depois do tempo, conta de agora |
| POST | `/bloco/encerrar` | `fim` (opcional, `AAAA-MM-DDTHH:MM` no fuso da pessoa): a hora em que parou |
| POST | `/bloco/fechar` | `marcas` (opcional): `{"12": "andou", "13": "nao_tocada"}`; toda ação programada precisa de marca |
| POST | `/pausa/iniciar`, `/pausa/estender`, `/pausa/encerrar` | a pausa depois do bloco (`curta`, ou `longa` a cada N blocos); `minutos` e `fim` como no bloco |

**Ações, Huginn, Backlog e ROE**

| Método | Caminho | O quê |
|---|---|---|
| POST | `/capturar` | Huginn: só `texto`. Vira Fuga com um bloco em execução; fora dele, vai para o ROE |
| POST | `/acoes` | `texto`, `lugar` (`bloco`, que é o padrão, `backlog_dia` ou `roe`), `item`, `energia`, `vetores` (`[{"tipo": "uc", "id": 7}]`; tipos `ms`, `uc`, `atv`) |
| GET, PATCH | `/acoes/{id}` | ver, com a `arvore` de filhas, e editar (`texto`, `item`, `energia`, `vetores`) |
| POST | `/acoes/{id}/energia` | `energia`: `baixa`, `media`, `alta` ou `null` |
| POST | `/acoes/{id}/mover` | `destino`: `bloco`, `backlog_dia`, `roe` ou `descartada`; `observacao` opcional |
| POST | `/acoes/{id}/triar` | `destino`, para uma ação que está na triagem |
| POST | `/acoes/{id}/desdobrar` | `filhas`: textos ou objetos com `texto`, `item`, `energia` e `vetores`; o que não vier é herdado. Devolve a mãe com a `arvore` |
| POST | `/acoes/{id}/marcar` | `marca`: `concluida` (durante o bloco ou no fechamento), `andou` ou `nao_tocada` (só no fechamento) |
| POST | `/acoes/{id}/concluir-mae` | aceita a sugestão de concluir a ação desdobrada |
| POST | `/acoes/{id}/desfazer` | desfaz o último movimento da ação, inclusive o do item na esteira |
| GET | `/acoes/{id}/historico` | Muninn da ação, do mais novo para o mais antigo |
| POST | `/acoes/{id}/promover` | do ROE para a esteira: `tipo` `tarefa` com `item`, ou `projeto` com `area`; `nome` opcional. Devolve o `criado` |
| GET | `/backlog`, `/roe` | listas com paginação; `?energia=` mostra o nível e as sem energia. As ações desdobradas não aparecem: cada filha traz a sua `mae` |
| POST | `/roe/espurgar` | `acoes`: ids, todos ou nenhum; devolve `auditoria_ids` |
| GET, POST | `/recorrentes` | listar e criar (`texto`, `item`, `energia`) |
| PATCH | `/recorrentes/{id}` | `texto`, `item`, `energia`, `ativa` |
| PUT | `/recorrentes/ordem` | `acoes`: todos os ids, na ordem nova |

O `/desfazer` geral também aceita o `auditoria_id` de um movimento, se for o último da ação.

Aviso novo: `concluir_mae` (com `acao_id` e `texto`), quando a última filha tem desfecho. Quem decide é a pessoa.

### Códigos de erro do Pomodoro

| Código | Status | Quando |
|---|---|---|
| `triagem_pendente` | 409 | programar ou iniciar com ação sem destino |
| `acao_nao_esta_na_triagem` | 409 | triar uma ação que não espera destino |
| `bloco_em_curso`, `bloco_a_fechar`, `pausa_em_curso` | 409 | já há um bloco ou pausa aberto |
| `sem_programacao`, `sem_bloco_aberto`, `sem_bloco_em_execucao`, `sem_bloco_a_fechar` | 409 | a operação pede um bloco em outra etapa |
| `sem_bloco_para_pausa`, `pausa_ja_feita`, `sem_pausa_em_curso` | 409 | pausas |
| `marcas_pendentes` | 409 | fechar com ação programada sem marca (`detalhes.acoes`) |
| `marca_so_no_fechamento`, `acao_fora_do_bloco`, `acao_nao_programada` | 409 | marcar fora de hora, fora do bloco, ou uma Fuga não trazida para a execução |
| `hora_nao_reconhecida`, `hora_fora_do_periodo` | 422 | `fim` que não dá para ler, antes do começo ou no futuro |
| `acao_nao_aberta`, `acao_nao_desdobrada`, `filhas_em_aberto` | 409 | estado da ação |
| `desdobrar_sem_filhas` | 422 | desdobrar sem nenhuma filha |
| `nada_a_desfazer`, `bloco_ja_fechado`, `filhas_ja_mexidas`, `mae_ja_concluida`, `movimento_nao_e_o_ultimo` | 409 | desfazer |
| `promocao_nao_se_desfaz` | 422 | desfazer uma promoção |
| `so_no_roe` | 409 | espurgar ou promover o que não está no ROE |
| `nenhuma_acao_escolhida` | 422 | espurgar sem ids |
| `ms_ja_definida`, `ms_mantida`, `sem_ms_para_manter`, `semana_anterior_sem_desfecho`, `semana_em_curso`, `semana_ja_seguiu` | 409 | {MS} |
| `uc_obrigatoria`, `atividades_demais` | 422 | UC em dia de semana; mais de três atividades |
| `vetores_sem_avaliacao` | 409 | definir o dia com elementos anteriores sem avaliação (`detalhes.vetores`) |
| `vetor_nao_encontrado` | 404 | ligar a um vetor que não existe ou é de outra conta |
| `ordem_das_recorrentes_incompleta` | 422 | reordenar sem todos os ids |

## Servidor MCP · Urdi Bifrost, etapa 1 (AR006-PRJ011-T002)

O desenho está em `docs/API e MCP -v4.md`, seção 8. Resumo do que existe:

- **Endereço:** `POST /mcp`. Uma mensagem JSON-RPC por pedido, com a resposta em JSON na hora: sem conexão aberta nem sessão (funciona na hospedagem compartilhada). Notificações recebem 202 sem corpo. Versões do protocolo: `2025-06-18`, `2025-03-26` e `2024-11-05`.
- **Autenticação (etapa 1):** só `Authorization: Bearer urdi_...`, o mesmo token da API. O cookie de sessão é ignorado, e por isso o `/mcp` não usa CSRF. Sem token, 401 `nao_autenticado`. A etapa 2 (OAuth, AR006-PRJ011-T004) parte desse 401.
- **Como funciona:** cada ferramenta vira um pedido interno a `/api/v1`, pela mesma pilha de middlewares (`App\Services\Mcp\ServidorMcp`). Valem o mesmo token, a mesma permissão (`so_ver` recebe `token_so_ver` ao gravar), o limite de uso por minuto, a `Idempotency-Key` (parâmetro `chave_repeticao`), o histórico e o desfazer. A origem gravada é **`mcp`**.
- **Métodos:** `initialize`, `ping`, `tools/list`, `tools/call`, `resources/list` e `resources/read`.
- **Ferramentas:** as 25 da seção 8.2 (`App\Services\Mcp\Catalogo`). Parâmetros: `acao` (quando há mais de uma), `codigo`, `id`, `passo`, `dados` (os campos da API: corpo nas gravações, filtros nas leituras) e `chave_repeticao`. O resultado traz, em texto, o JSON que a API devolveu; erro da API vira `isError: true` com o código neutro e a mensagem traduzida. As descrições, na língua da pessoa, ficam em `lang/<língua>/mcp.json`.
- **Recursos:** `urdi://fila-do-dia` (JSON da `/fila/tarefas`), `urdi://resumo-do-dia` (JSON da `/pomodoro/dia/resumo`) e `urdi://regras` (Markdown: o resumo do método em `mcp.regras.esteira` e as fichas `conceito.*` do Bragi).
- **Conectar o Claude Code** (só ele aceita token; o Claude no navegador e no aplicativo esperam a etapa 2):
  ```
  php bin/urdi token:criar --email=<e-mail> --nome="Claude Code" --permissao=so_ver
  claude mcp add --transport http --scope user urdi http://urdi/mcp --header "Authorization: Bearer <token>"
  ```
- **Testes:** `tests/Integracao/McpTest.php`.

## Ganchos para os módulos seguintes

Os pontos de encaixe já existem e têm testes (`tests/Integracao/Esteira/GanchosTest.php`):

- **Eventos de domínio** (`App\Suporte\Eventos\Eventos`): `ouvir('item.movido', fn)` para um evento, `ouvirTudo(fn)` para todos. Cada evento leva `conta_id`, `tipo_entidade` e a linha apresentada da entidade (com `id`, `codigo` e `codigo_fragmentado`). Servem ao Drive e às métricas (a nota é recalculada pelo próprio núcleo, dentro da gravação). São estes:
  - `area.criada`, `area.renomeada`, `area.arquivada`, `area.desarquivada`, `area.peso_mudou`;
  - `item.criado`, `item.renomeado`, `item.alterado`, `item.ativado`, `item.pausado`, `item.virou_ideia`, `item.encerrado`, `item.descartado`, `item.movido`, `item.movimentado`, `item.andamento`, `item.tags_mudaram`;
  - `tarefa.criada`, `tarefa.renomeada`, `tarefa.<status>`, `tarefa.movida`;
  - `rotina.criada`, `rotina.renomeada`, `rotina.fechada` (com `status_fechamento` e `oferta_aceita`), `rotina.ativada`, `rotina.pausada`, `rotina.encerrada`.
- **Métricas de uso**: acrescente o evento e as propriedades aceitas em `config/metricas.php` e emita-o por `Eventos`, com `conta_id`, depois da gravação. O que não está no catálogo não é gravado.
- **Movimentação** (`FonteDeMovimentacao`): uma classe que devolve a data mais recente de um item entra em `esteira.fontes_movimentacao`, em `config/container.php`. Assim as anotações podem movimentar o item sem mudar o núcleo.
- **Busca** (`FonteDeBusca`): uma fonte nova entra em `esteira.fontes_busca`; os resultados aparecem em `/buscar` com o `trecho`.
- **Pomodoro**: serviços internos, sem passar pela rede:
  - `Registro::registrarPomodoro($codigo, $acaoPomodoroId)` grava uma linha `pomodoro` no registro e movimenta o item (o código pode ser de AC, projeto, tarefa ou rotina; nos dois últimos, movimenta o item dono, sem mudar a tarefa nem fechar a rotina);
  - `Registro::desfazerPomodoro($registroId)` desfaz esse movimento e recalcula o item;
  - `Filas::tarefas()` e `Filas::proximo()` consultam a fila;
  - `Rotinas::fechar('#12', [...])` fecha as rotinas de planejamento pelo código único;
  - `Codigos::resolver()` resolve um código.
- **Desfazer**: `Auditoria::registrarDesfazivel('acao', fn)` ensina o núcleo a desfazer uma ação do módulo. O desfazer nunca apaga: grava uma linha nova (`desfazer`) e marca `desfeita_em`.
- **Migração**: com a origem `importacao` no `Contexto`, `Itens::criar`, `Tarefas::criar` e `Rotinas::criar` aceitam o `numero` vindo da planilha. As outras portas recusam o campo.
