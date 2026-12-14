# Urdi Fio (v1) · Fórmula de prioridade configurável

> **Versão 4 (12/12/2026): fator de espera nas rotinas escorregadias** (decisão de Guilherme na AR6-PRJ10-T3; "Especificação funcional -v13.md", 3.2 e 4.6). Mudanças nas seções 3 (item 8), 6 e nas decisões. Referência geral: "Especificação funcional -v13.md".
> **Versão 3 (11/12/2026): nome do produto trocado de Norna para Urdi** (decisão de Guilherme na AR6-PRJ9-T10, depois da busca no INPI). Nenhuma outra mudança de conteúdo; as linhas abaixo sobre versões e aprovação se referem às versões anteriores. Referência geral: "Especificação funcional -v10.md".

Tarefa: AR006-PRJ009-T003 · Projeto: AR006-PRJ009 – Esteira – Especificação e modelo de dados
**Versão 2 (11/12/2026) – versão final, aprovada por Guilherme.** Versão anterior na mesma pasta (-v1).
Novidades da v2: as seis perguntas da v1 respondidas; todas as propostas aprovadas, com o sentido da complexidade das rotinas configurável à parte.
Base: "Especificação funcional -v7.md", seção 3 (a fórmula como funciona hoje).

## 1. Ponto de partida

Hoje a nota é:

**Nota de AC e PRJ = peso da área × fator × prioridade² × complexidade × fator de idade × fator de parada**
- fator = peso da AC (nas ACs) ou fator de vínculo (nos PRJs);
- fator de idade = 1 + dias desde a referência ÷ 365;
- fator de parada = 1 + dias sem movimento ÷ 90.

**Nota de rotina = peso da área × peso da AC × prioridade² × (6 − complexidade)**

Requisito da rodada 1: "cada cliente define suas áreas, pesos e prioridades; cada cliente define o sentido da complexidade (mais complexos primeiro ou menos complexos primeiro); fórmula de prioridade flexível". Possível diferencial do produto.

## 2. Princípio (aprovado)

**Configurável, mas sem pedir que o usuário escreva fórmulas.** Para quem tem TDAH, uma tela cheia de números e expoentes vira mais uma fonte de paralisia. Por isso, três camadas:

1. **O que já é do usuário, sem tela especial:** áreas e seus pesos, pesos das ACs, prioridade e complexidade de cada item.
2. **Perfis prontos:** um conjunto de ajustes com nome e explicação curta, escolhido com um toque.
3. **Ajuste fino (avançado, opcional):** controles simples (opções e "pouco / médio / muito"), escondidos por padrão.

A **estrutura** da fórmula (multiplicação dos fatores) é fixa. O que muda são os **ingredientes** e o **peso** de cada um. Não há campo de fórmula livre: evita erros, confusão e riscos de segurança.

## 3. O que pode ser configurado (aprovado)

| # | Elemento | Hoje | Opções |
|---|---|---|---|
| 1 | **Sentido da complexidade** (ACs e PRJs) | mais complexo primeiro (complexidade multiplica) | **mais complexo primeiro** · **mais simples primeiro** (usa 6 − complexidade) · **não considerar** (complexidade fora da nota) |
| 2 | **Força da prioridade** | prioridade² | **forte** (prioridade², padrão) · **muito forte** (prioridade³) · **suave** (prioridade¹) |
| 3 | **Fator de idade** (itens antigos sobem) | 1 + dias ÷ 365 | **desligado** · **devagar** (÷ 730) · **normal** (÷ 365, padrão) · **rápido** (÷ 180) |
| 4 | **Fator de parada** (itens parados sobem) | 1 + dias ÷ 90 | **desligado** · **devagar** (÷ 180) · **normal** (÷ 90, padrão) · **rápido** (÷ 30) |
| 5 | **Peso das áreas** | 1 a 3 | faixa fixa 1 a 3, mostrada com nomes: **1 = normal, 2 = importante, 3 = essencial** |
| 6 | **Peso das ACs** e fator de vínculo dos PRJs | 1 a 3 | faixa fixa 1 a 3, com os mesmos nomes; o usuário pode **desligar** o fator de vínculo dos PRJs |
| 7 | **Sentido da complexidade nas rotinas** | mais simples primeiro (6 − complexidade) | **configurável à parte** (decidido em 11/12/2026), com as mesmas opções do item 1; padrão: mais simples primeiro |
| 8 | **Fator de espera** (rotinas escorregadias esquecidas sobem; novo na v4) | não existia | segue o ajuste do **fator de parada** (item 4): **desligado** · **devagar** (÷ 180) · **normal** (÷ 90, padrão) · **rápido** (÷ 30); sem ajuste próprio |

Fora da configuração (fixo para todos):
- Só itens ativos têm nota; agrupadores nunca têm nota.
- Rotinas na fila ficam sempre acima das tarefas.
- Filas de ACs e PRJs sempre separadas.
- Prazo e nível de energia não entram na nota.
- Escalas de prioridade e complexidade: 1 a 5.

## 4. Perfis prontos (aprovados)

| Perfil | Para quem | Ajustes |
|---|---|---|
| **Equilíbrio** (padrão; é a fórmula de Guilherme) | quem quer o meio-termo | mais complexo primeiro · prioridade forte · idade normal · parada normal · rotinas: mais simples primeiro |
| **Começar pelo mais leve** | quem trava diante do difícil e precisa de embalo | mais simples primeiro · prioridade forte · idade normal · parada normal · rotinas: mais simples primeiro |
| **Nada fica para trás** | quem tende a esquecer o que parou | mais complexo primeiro · prioridade forte · idade normal · parada rápida · rotinas: mais simples primeiro |
| **Só o que importa** | quem quer seguir a prioridade quase à risca | complexidade não considerada · prioridade muito forte · idade devagar · parada devagar · rotinas: complexidade não considerada |

- Escolher um perfil preenche os ajustes. Mexer num ajuste fino transforma o perfil em **"Personalizado"**.
- O usuário pode voltar ao perfil padrão a qualquer momento.
- Os nomes e textos dos perfis são traduzíveis.

## 5. Como a mudança se comporta (aprovado)

- **Alcance:** a configuração vale para a conta inteira (todas as áreas). Não há configuração por área na v1.
- **Efeito imediato:** ao mudar o perfil ou um ajuste, todas as notas são recalculadas na hora e a fila se reorganiza. A tela mostra um aviso gentil: "sua fila foi reorganizada com o novo jeito de priorizar".
- **Prévia (entra na v1):** antes de confirmar, o usuário vê como ficariam os 5 primeiros itens da fila com a configuração nova, comparados com a atual.
- **Histórico:** cada mudança de configuração fica registrada com data (útil para entender mudanças na fila e, na v3, nos relatórios).
- **"Por que está aqui?" (entra na v1):** em cada item, uma explicação em linguagem simples de onde vem a nota (ex.: "área essencial, prioridade alta, parado há 40 dias").

## 6. Fórmula resultante (para o modelo de dados e o código)

**Nota de AC e PRJ = peso da área × fator × prioridade^E × C × idade × parada**

| Termo | Valor |
|---|---|
| fator | AC: peso da AC · PRJ: peso da AC vinculada (ou 1); se o fator de vínculo estiver desligado, 1 |
| E | 1 (suave), 2 (forte), 3 (muito forte) |
| C | mais complexo primeiro: complexidade · mais simples primeiro: 6 − complexidade · não considerar: 1 |
| idade | desligado: 1 · senão: 1 + dias desde a referência ÷ D_idade (730, 365 ou 180) |
| parada | desligado: 1 · senão: 1 + dias sem movimento ÷ D_parada (180, 90 ou 30) |

**Nota de rotina = peso da área × peso da AC × prioridade^E × C_rotina × espera**
- C_rotina segue o sentido escolhido **para as rotinas** (configuração própria; padrão: 6 − complexidade).
- **espera** (novo na v4): só nas rotinas **escorregadias** que estão na fila: 1 + dias desde que entraram na fila ÷ D\_parada (o mesmo divisor do fator de parada; desligado: 1). Fora da fila e nas rotinas fixas, vale 1. Motivo: a escorregadia não tem próxima execução enquanto não for fechada (sem oferta de abandono); esquecida, ela sobe entre as rotinas, que continuam competindo só entre si. As fixas têm a oferta "fechar como abandonado e seguir" e não usam a espera.
- A força da prioridade (E) é a mesma das ACs e PRJs.

**Configuração guardada por usuário:** perfil (equilibrio | comecar_leve | nada_para_tras | so_o_que_importa | personalizado), sentido da complexidade dos itens, sentido da complexidade das rotinas, E, D_idade (ou desligado), D_parada (ou desligado; vale também para o fator de espera das rotinas), fator de vínculo ligado ou desligado. Valores gravados como códigos neutros (multilíngue).

## Decisões de 11/12/2026
1. Camadas: perfis prontos + ajuste fino escondido, sem fórmula livre. **Aprovado.**
2. Opções de cada elemento (seção 3). **Aprovadas.**
3. Quatro perfis e seus nomes; padrão "Equilíbrio". **Aprovados.**
4. Pesos mostrados com nomes (normal, importante, essencial). **Aprovado.**
5. Sentido da complexidade das rotinas **configurável à parte.**
6. Prévia e "por que está aqui?" **entram na v1.**

## Decisão de 12/12/2026 (AR6-PRJ10-T3)
7. **Fator de espera** nas rotinas escorregadias que estão na fila, seguindo o ajuste do fator de parada, sem configuração própria. Com o perfil Equilíbrio, as notas de ACs, PRJs e rotinas fixas continuam iguais às da planilha; só as escorregadias esquecidas mudam.
