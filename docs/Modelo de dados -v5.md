# Urdi Fio (v1) · Modelo de dados

> **Versão 5 (14/12/2026): v1.1 – frequências fixas mensais e antecedência** (decisões de Guilherme no AR6-PRJ14 – Urdi – v1.1; "Especificação funcional -v14.md", 4.1, 4.3 e 4.5). Mudanças na seção 5.4: `frequencia_tipo` passa de 13 para **15 códigos** (`mensal_no_dia` e `mensal_antes_do_dia`); `frequencia_parametro` aceita o **dia do mês** (1 a 31); campo novo **`frequencia_antecedencia_dias`** nos tipos "antes do dia X" (semanal 1 a 7, mensal 1 a 28, padrão 7). Migração: seção 13. Referência geral: "Especificação funcional -v14.md".
> **Versão 4 (12/12/2026): entrar com código por e-mail, conta sem senha e sessões com nome** (decisões de Guilherme na AR6-PRJ10-T3; "Especificação funcional -v12.md", 7.3). Mudanças na seção 4: tabelas `codigo_acesso` e `sessao`; `conta` ganha `ciclo` e `preco_travado` (já previstos na especificação 7.7); `conversa_norna_ligada` passa a `conversa_urdi_ligada`. Tabela `adiamento` na seção 5 (o "adiar" do modo foco). Referência geral: "Especificação funcional -v12.md".
> **Versão 3 (11/12/2026): nome do produto trocado de Norna para Urdi** (decisão de Guilherme na AR6-PRJ9-T10, depois da busca no INPI). Nenhuma outra mudança de conteúdo; as linhas abaixo sobre versões e aprovação se referem às versões anteriores. Referência geral: "Especificação funcional -v10.md".

Tarefa: AR006-PRJ009-T007 · Projeto: AR006-PRJ009 – Esteira – Especificação e modelo de dados
**Versão 2 (11/12/2026) – versão final, aprovada por Guilherme.** Versão anterior na mesma pasta (-v1).
Novidades da v2: os quatro pontos de revisão da seção 14 aprovados sem alterações.
Base: "Especificação funcional -v7.md", "Fórmula de prioridade configurável -v2.md" (T003), "Anotações -v2.md" (T004), "Visões da esteira -v2.md" (T005), "Integração com o Google Drive -v2.md" (T006), "Escopo da IA assistente -v3.md" (T012), "Custos e limites da IA -v3.md" (T013), "Ajuda contextual e manual -v2.md" (T014), "Títulos e títulos alternativos -v3.md" (T015), "Métricas de uso e LGPD -v2.md" (T016), "Ting e Ratatosk - comunicação com a equipe -v4.md" (T017), "Prompt de criação do módulo Pomodoro -v7.md".
Este é um **modelo lógico**: entidades, campos principais, ligações e regras. Tipos exatos, índices finos e scripts SQL ficam para a implementação (AR006-PRJ010).

---

## 1. Decisões de Guilherme (11/12/2026)
1. **Código único: uma sequência só por usuário.** Áreas, ACs, projetos (inclusive agrupadores), tarefas e rotinas compartilham a numeração. `#1234` identifica qualquer coisa na conta, sem dizer o tipo.
2. **Item que muda de lugar:** ganha o próximo número livre no novo pai; o **código fragmentado antigo fica no histórico** do item (quem citar o código antigo ainda acha o item, com o aviso de que ele mudou de lugar); **números nunca são reaproveitados**.

## 2. Convenções gerais
- **Banco:** MySQL, utf8mb4, mesma stack do Midgard; banco separado do Midgard.
- **Chave interna:** todo registro tem `id` numérico interno (nunca mostrado ao usuário). O **código único** é outro campo, por conta.
- **Dono:** toda tabela de dados do usuário tem `conta_id`. Toda consulta e gravação filtra por ele (separação total entre usuários).
- **Autoria:** `criado_em`, `atualizado_em`, `criado_por`, `alterado_por` (preparação para a colaboração, v7 a v9).
- **Origem do registro:** toda gravação de dados do usuário guarda `origem_registro` com os códigos neutros **`tela` | `api` | `mcp` | `ia` | `importacao`** (T012). Ver seção 13 sobre o Pomodoro.
- **Valores fixos** (status, tipos, frequências, marcas...) gravados como **códigos neutros** em inglês simples ou português sem acento, traduzidos só na exibição.
- **Datas e horas** gravadas em UTC; "hoje", semana e mês calculados no **fuso do usuário**.
- **Nada se apaga fisicamente** durante o uso: status, arquivamento e histórico. A exceção é a exclusão da conta (LGPD), seção 12.

## 3. Códigos
### 3.1 Código único
- **sequencia_conta**: `conta_id`, `proximo_codigo`. Incremento com trava de linha, sem buracos por concorrência.
- **codigo_unico**: `conta_id`, `codigo` (número), `entidade_tipo` (`area` | `item` | `tarefa` | `rotina`), `entidade_id`. Chave única (`conta_id`, `codigo`).
  - Permite achar qualquer coisa pelo `#número` sem saber o tipo. Serve ao Pomodoro, às anotações, à API, ao MCP e aos nomes das pastas.
- Passos de tarefa e de rotina **não** recebem código único (são partes de outra coisa).

### 3.2 Código fragmentado
- **Não é gravado como texto**: é montado na exibição a partir de números guardados em cada nível, **sem zeros à esquerda** (T006): `AR6`, `AR6-AC1`, `AR6-PRJ9`, `AR6-PRJ9-T15`, `AR4-AC1-R2`, `AR4-AC1-R2-P3`.
- **contador_numero**: `conta_id`, `pai_tipo` (`conta` | `area` | `item` | `rotina`), `pai_id`, `filho_tipo` (`area` | `ac` | `prj` | `tarefa` | `rotina` | `passo_rotina`), `ultimo_numero`. Só cresce; garante que **nenhum número é reaproveitado**, mesmo quando um item sai daquele pai.
- **codigo_historico**: `conta_id`, `entidade_tipo`, `entidade_id`, `codigo_fragmentado` (texto normalizado, sem zeros), `valido_ate`. Uma linha a cada mudança de lugar (inclusive dos filhos, cujo código muda junto quando o pai muda de área).
- **Leitura tolerante:** a entrada de um código (busca, API, citação) é normalizada: maiúsculas, zeros à esquerda removidos (`AR006-PRJ009` = `AR6-PRJ9`). Procura primeiro nos códigos atuais, depois no histórico. A comparação é sempre do **código inteiro**.

## 4. Conta, acesso e preferências
- **conta** (o usuário): `id`, `nome`, `email` (único), `senha_hash` (nullable), `google_sub` (nullable, Entrar com Google), `email_confirmado_em`, `idioma` (padrão `pt-BR`), `fuso_horario` (padrão `America/Sao_Paulo`), `papel` (RBAC: `usuario` | `atendente` | `administrador`), `plano`, `ciclo` (`mensal` | `anual`, nullable), `situacao_assinatura` (`convidado` | `em_teste` | `ativa` | `cancelada`), `preco_travado` (nullable), `criada_em`, `ultimo_acesso_em`. `senha_hash` nullable: **a conta pode não ter senha** (v4).
- **convite**: `id`, `email` (opcional), `token_hash`, `criado_por`, `valido_ate`, `usado_em`, `conta_criada_id`.
- **segundo_fator**: `conta_id`, `segredo` (criptografado), `ligado_em`; **codigo_recuperacao**: `conta_id`, `codigo_hash`, `usado_em`.
- **codigo_acesso** (v4): `id`, `conta_id` (nullable: e-mail sem conta não revela nada), `email`, `codigo_hash`, `navegador_hash` (identificador do navegador que pediu), `canal` (`email`; `whatsapp` e `sms` reservados), `criado_em`, `valido_ate` (10 minutos), `tentativas` (anulado em 5), `usado_em`, `anulado_em` (um pedido novo anula o anterior).
- **sessao** (v4): `id`, `conta_id`, `token_hash`, `nome` (automático, ex.: "Chrome no Windows"; o usuário pode trocar), `agente_usuario`, `jeito_entrada` (`codigo_email` | `senha` | `google`), `lembrar` (bool), `criada_em`, `ultimo_uso_em`, `expira_em` (7 dias renovados a cada uso, se `lembrar`), `expira_no_maximo_em` (teto de 30 dias), `encerrada_em`, `encerrada_por` (`usuario` | `outra_sessao` | `troca_senha` | `expiracao`). Sem localização.
- **tentativa_login**: para o limite de tentativas (senha e código).
- **preferencia** (uma linha por conta): `notacao_codigo` (`fragmentado` | `unico` | `nenhum`; padrão `nenhum`), `modo_nomes` (`both` | `titles` | `alternatives`; padrão `both`), `fila_curta_qtd` (padrão 5), `modo_escuro` (`sistema` | `claro` | `escuro`), `reduzir_animacoes`, `celebracao`, `ajudar_melhorar` (padrão ligado, T016), `conversa_urdi_ligada` (padrão desligado; v3), `ultima_visao` e `filtros_visao` (JSON, T005).
- **dica_vista**: `conta_id`, `chave_dica`, `vista_em` (dica da primeira visita, T014; apagar as linhas reativa as dicas).
- Cookies e CSRF seguem o padrão do Midgard; as sessões ficam na tabela `sessao` (v4), para que o usuário as veja e desconecte.

## 5. Esteira
### 5.1 Área (Mundo)
- **area**: `id`, `conta_id`, `codigo_unico`, `numero` (AR6), `nome`, `peso` (1–3), `ordem`, `arquivada`, `pasta_id`.
- Áreas sugeridas no primeiro acesso são só um texto de tradução; ao aceitar, viram linhas normais.

### 5.2 Item: AC, projeto e agrupador numa tabela só
- **item**: `id`, `conta_id`, `codigo_unico`, `area_id`, `tipo` (`ac` | `projeto` | `agrupador`), `numero` (AC1 ou PRJ9; a numeração de ACs e de PRJs é separada dentro da área), `nome`, `status` (`ativo` | `pausado` | `ideia` | `encerrado` | `descartado`), `prioridade` (1–5), `complexidade` (1–5), `peso_ac` (1–3, só AC), `agrupador_id` (só projeto, nullable), `ac_vinculada_id` (só projeto, nullable), `data_criacao`, `data_referencia`, `ultima_movimentacao` (calculada e guardada), `nota` (calculada e guardada, nullable), `nota_calculada_em`, `pasta_id`.
- Motivo de uma tabela só: tags, registro, anotações, pastas, filas e visões tratam ACs e PRJs do mesmo jeito.
- Regras no serviço: agrupador sem tarefas, nota, anotações nem pasta do item (tem só pasta organizadora, T006); `peso_ac` só em AC; `agrupador_id` e `ac_vinculada_id` só em projeto.

### 5.3 Tarefa e passos
- **tarefa**: `id`, `conta_id`, `codigo_unico`, `item_id` (AC ou projeto), `numero` (T15), `texto`, `status` (`a_fazer` | `em_andamento` | `feita` | `cancelada`), `prazo` (data, nullable), `energia` (`baixa` | `media` | `alta` | null), `criada_em`, `atualizada_em` (a "última atualização" do método), `concluida_em`, `pasta_id`.
- **tarefa_passo**: `id`, `tarefa_id`, `texto`, `ordem`, `feito`, `feito_em`, `arquivado`. Marcar ou desmarcar grava `tarefa.atualizada_em`.
- Sem campo de observações: vão para anotações.

### 5.4 Rotina (Orvalho)
- **rotina**: `id`, `conta_id`, `codigo_unico`, `item_id` (a AC), `numero` (R2), `nome`, `status` (`ativa` | `pausada` | `encerrada`), `status_agendamento` (`nao_feito` | `feito` | `feito_parcialmente` | `abandonado`), `frequencia_tipo` (15 códigos; v1.1 acrescenta `mensal_no_dia` e `mensal_antes_do_dia`), `frequencia_parametro` (texto: horas, hora `HH:MM`, dia da semana ou, nos mensais fixos, dia do mês de 1 a 31), `frequencia_antecedencia_dias` (v1.1; só nos tipos "antes do dia X": semanal 1 a 7, mensal 1 a 28, padrão 7; nulo nos outros tipos), `prioridade`, `complexidade`, `cadastro_em`, `ultima_realizacao`, `proxima_realizacao`, `entra_na_fila_em` (guardado), `nota`, `pasta_id`.
- **Regras da v1.1 na rotina:** `entra_na_fila_em` = `proxima_realizacao` − `frequencia_antecedencia_dias` (à 00:00) nos tipos "antes do dia X"; nos mensais fixos, quando o mês não tem o dia do parâmetro, `proxima_realizacao` cai no último dia do mês (o parâmetro continua o dia original). Validação no servidor dos limites da antecedência.
- **rotina_passo**: `id`, `rotina_id`, `numero` (P3), `texto`, `ordem`, `feito_neste_agendamento`, `arquivado`.
- **rotina_fechamento** (histórico): `id`, `rotina_id`, `fechado_em`, `agendamento` (a próxima realização que foi fechada), `status`, `passos_feitos` (JSON com número e texto no momento), `observacao`, `oferta_aceita` (true quando veio de "fechar como abandonado e seguir").

### 5.5 Registro de andamento
- **registro_andamento**: `id`, `conta_id`, `item_id`, `data` (local do usuário), `texto` (nullable), `tipo` (`texto` | `vi_hoje` | `pomodoro`), `acao_pomodoro_id` (nullable), `origem_registro`.
- Única (`item_id`, `data`) quando `tipo` = `vi_hoje` (um por item por dia).

### 5.6 Tags (Runas)
- **tag**: `id`, `conta_id`, `nome` (sem vírgula, único na conta), `descricao`, `cor`, `criada_em`, `arquivada`.
- **item_tag**: `item_id`, `tag_id`, `marcada_em`. Não movimenta o item.
- **adiamento** (v4): `conta_id`, `entidade_tipo` (`tarefa` | `rotina`), `entidade_id`, `ate` (fim do dia local, em UTC). O "adiar" do modo foco; não movimenta nem muda a nota.

### 5.7 Movimentação e nota
- `item.ultima_movimentacao` = a mais recente entre: referência; registros de andamento; `criada_em`, `atualizada_em` e `concluida_em` das tarefas do item; criação de anotações e respostas no item e nas suas tarefas (T004). Recalculada no evento que a afeta.
- `item.nota` e `rotina.nota`: recalculadas a cada mudança que as afeta e uma vez por dia de madrugada, no fuso do usuário (especificação 3.2).
- "Por que está aqui?" é montado na hora, a partir dos mesmos fatores; não precisa de tabela.

### 5.8 Configuração da prioridade (T003)
- **config_prioridade** (uma por conta): `perfil` (`equilibrio` | `comecar_leve` | `nada_para_tras` | `so_o_que_importa` | `personalizado`), `sentido_complexidade_itens` (`mais_complexo` | `mais_simples` | `ignorar`), `sentido_complexidade_rotinas` (mesmos códigos), `expoente_prioridade` (1 | 2 | 3), `divisor_idade` (730 | 365 | 180 | null = desligado), `divisor_parada` (180 | 90 | 30 | null), `fator_vinculo_ligado`.
- **config_prioridade_historico**: a configuração anterior completa (JSON) e a data de cada mudança.

## 6. Anotações (T004)
- **anotacao**: `id`, `conta_id`, `entidade_tipo` (`item` | `tarefa` | `rotina`), `entidade_id`, `anotacao_pai_id` (nullable: resposta), `titulo` (obrigatório na raiz), `html` (limpo no servidor), `texto_busca` (texto sem marcação, para a busca), `criada_em`, `editada_em`, `fixada`, `arquivada`, `arquivada_em`, `autor_id`, `origem_registro`.
- **anotacao_versao**: `id`, `anotacao_id`, `titulo`, `html`, `salva_em`, `autor_id`, `origem_registro`. Restaurar cria versão nova.
- **anotacao_citacao**: `anotacao_id`, `codigo_unico_citado`. Mantém as ligações mesmo se o item mudar de lugar.
- Índice de texto completo em `titulo` e `texto_busca`.

## 7. Nuvem (T006)
- **conexao_nuvem**: `conta_id`, `servico` (`google_drive`), `token_acesso` e `token_renovacao` (criptografados), `conectada_em`, `desconectada_em`, `pasta_raiz_id`.
- **pasta_nuvem**: `id`, `conta_id`, `servico`, `identificador_externo` (o identificador da pasta no serviço), `link`, `nome_atual`, `entidade_tipo` (`raiz` | `area` | `item` | `tarefa` | `rotina`), `entidade_id`, `situacao` (`ok` | `pendente` | `nao_encontrada`), `verificada_em`.
- **arquivo_conhecido**: `id`, `pasta_id`, `identificador_externo`, `nome`, `tipo_mime`, `tamanho`, `link`, `como_chegou` (`enviado_pela_norna` | `trazido_do_drive`), `conhecido_em`. Só metadados: a Urdi não guarda o conteúdo.
- **operacao_nuvem** (fila de trabalho em segundo plano): `id`, `conta_id`, `tipo` (`criar` | `renomear` | `mover` | `descrever`), `pasta_id`, `dados` (JSON), `situacao`, `tentativas`, `proxima_tentativa_em`, `erro`.

## 8. Pomodoro
- As tabelas seguem o "Prompt de criação do módulo Pomodoro -v7.md": `parametros_pomodoro`, `meta_semana`, `semana`, `vetor_dia`, `acao`, `acao_vetor`, `bloco`, `pausa`, `bloco_acao`, `acao_movimento`, `acao_recorrente`.
- **Ligação com a esteira:** `acao.item_esteira_id`, `acao.promovida_para_id` e `acao_recorrente.item_esteira_id` guardam o **código único**. Graças à sequência única (decisão 1), um mesmo campo pode apontar para AC, projeto ou tarefa, e a tabela `codigo_unico` diz o que é.
- Ação Concluída ou Andou ligada a um item grava uma linha em `registro_andamento` (`tipo` = `pomodoro`).
- `parametros_pomodoro` guarda também o código único das duas rotinas que o planejamento fecha.

## 9. Bragi e métricas da ajuda (T014)
- As fichas ficam em **arquivos Markdown** (não no banco).
- **ficha_retorno**: `ficha_chave`, `ajudou` (sim/não), `o_que_faltou` (texto, nullable), `criado_em`. **Sem ligação com a conta** (T016); `o_que_faltou` guardado 12 meses.
- **busca_sem_resultado**: `termo`, `criado_em`. Sem ligação com a conta.

## 10. Ting e Ratatosk (T017)
- **conversa**: `id`, `conta_id` (nullable: visitante), `visitante_nome`, `visitante_email`, `email_confirmado_em`, `token_acesso_hash` (link seguro do visitante), `assunto`, `tipo` (`duvida` | `defeito` | `sugestao` | `conta_acesso` | `outro`), `situacao` (`aguardando_equipe` | `aguardando_usuario` | `resolvida`), `responsavel_id` (nullable), `contexto` (JSON: tela, ficha, navegador, versão), `risco` (`tranquila` | `atencao` | `intervencao`), `risco_motivo`, `criada_em`, `resolvida_em`, `anonimizada_em`.
- **conversa_mensagem**: `id`, `conversa_id`, `autor_tipo` (`usuario` | `equipe` | `sistema`), `autor_id`, `texto`, `interna` (nota interna), `criada_em`.
- **conversa_anexo**: `id`, `mensagem_id`, `nome_original`, `caminho_interno` (fora da pasta pública, nome aleatório), `tipo_mime` (verificado), `tamanho`. Exceção consciente à regra de não guardar arquivos.
- **conversa_evento**: `id`, `conversa_id`, `tipo` (`pegou` | `delegou` | `devolveu` | `mudou_situacao` | `alerta_atencao` | `alerta_intervencao` | `virou_ficha`), `de_id`, `para_id`, `detalhe`, `criado_em`.
- **conversa_seguidor**: `conversa_id`, `conta_id`.
- **registro_conhecimento**: `id`, `conversa_id`, `problema`, `solucao`, `categoria`, `tela`, `sugestao` (`ficha` | `melhoria` | `defeito` | `nenhuma`), `origem_registro` (`tela` na v1; `ia` na v3), `revisado_por`, `revisado_em`. Sem dados pessoais.
- **atendimento_config**: horário de atendimento, limites fixos de atenção e intervenção por tipo, intervalo de lembrete.
- **atendimento_estatistica**: `tipo`, `mediana`, `p75`, `p90`, `amostra`, `janela_dias`, `calculada_em` (recalculada uma vez por dia).

## 11. Métricas de produto (T016)
Guardadas **separadas** dos dados do usuário (outro esquema do banco), para que nenhuma tela de produto as misture:
- **pseudonimo**: `conta_id`, `pseudonimo` (aleatório). Tabela à parte, acesso restrito.
- **evento_recente**: `pseudonimo`, `evento` (código neutro), `propriedades` (JSON, **nunca** texto do usuário nem código de item), `ocorrido_em`. Até 90 dias.
- **evento_anonimo**: `codigo_diario` (aleatório, novo a cada dia), `evento`, `propriedades`, `data` (sem hora). Depois dos 90 dias, quando a base tiver ~100 usuários ou mais; abaixo disso, os eventos são apagados.
- **agregado**: `metrica`, `periodo` (dia, semana, mês), `inicio`, `dimensao`, `valor`, `amostra`. O painel só mostra valores com amostra de 5 pessoas ou mais.
- **erro_tecnico**: `pseudonimo` (nullable), `tipo`, `detalhe` técnico, `ocorrido_em`.
- Com `ajudar_melhorar` desligado, nada vai para `evento_recente` (só `erro_tecnico`).

## 12. Auditoria, desfazer e LGPD
- **auditoria**: `conta_id`, `entidade_tipo`, `entidade_id`, `acao`, `antes` (JSON), `depois` (JSON), `origem_registro`, `autor_id`, `em`, `desfeita_em`, `desfaz_auditoria_id`. Padrão do Midgard.
- **Desfazer** (T012): as gravações leves (ROE e "vi hoje") e as do Pomodoro podem ser desfeitas a partir da auditoria; desfazer grava uma operação nova que aponta a desfeita. Nada é apagado.
- **Exportação de dados:** reúne tudo o que tem `conta_id`, mais os eventos recentes do pseudônimo e as conversas do Ting.
- **Exclusão da conta:** apaga de fato os dados da conta e os eventos recentes do pseudônimo; **anonimiza** as conversas (sem nome, sem e-mail, `conta_id` = null, `anonimizada_em`) e **apaga os anexos**; mantém eventos anônimos e agregados. As pastas ficam no Drive do usuário.

## 13. Ajustes que seguem para outros documentos
- **Pomodoro:** o prompt v7 usa `origem_registro` = `manual` | `ia` | `api`. O modelo padroniza **`tela` | `api` | `mcp` | `ia` | `importacao`** (T012). Corrigir na próxima versão do prompt (junto com a T008).
- **T008 (API e MCP):** as operações expõem o código único; a leitura tolerante de códigos fragmentados vale para toda entrada.
- **v1.1 (AR006-PRJ014):** script de banco novo que acrescenta `frequencia_antecedencia_dias` e preenche **7** nas rotinas "semanalmente antes do dia X" que já existem (mantém o comportamento da v1). Na migração da planilha, o tipo "mensalmente no dia X" vira `mensal_no_dia`.
- **AR006-PRJ013 (migração):** a planilha mapeia direto para `area`, `item`, `tarefa`, `rotina`, `rotina_passo`, `rotina_fechamento`, `registro_andamento`, `tag`/`item_tag` e `pasta_nuvem`; os códigos com zeros viram números; os códigos únicos são atribuídos na ordem dos códigos fragmentados; as observações das tarefas viram anotações (T004).
- **T009:** atualizar a seção "Códigos" da Especificação funcional (sequência única, sem zeros, histórico de códigos).

## 14. Pontos revisados (aprovados em 11/12/2026)
1. **Passos** de tarefa e de rotina sem código único (só o número dentro da rotina, ex.: `AR4-AC1-R2-P3`).
2. **AC, projeto e agrupador na mesma tabela** (`item`), com o tipo dizendo o que é.
3. **Métricas em esquema separado** do banco, com o pseudônimo guardado à parte.
4. Uma conta com **uma nuvem conectada por vez** na v1 (só Google Drive).
