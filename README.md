# Urdi · núcleo

Urdi Fio (v1): organização pessoal para pessoas neurodivergentes. Este repositório traz o **núcleo**: esqueleto, componentes transversais, contas e acesso, esteira, nota de prioridade, filas, rotinas e a API `/api/v1`. A especificação está em `docs/` (instrução principal: "Prompt de criação do núcleo da Urdi -v4.md").

Stack igual à do Midgard: PHP 8.1+ com Slim 4, PHP-DI 7, phpdotenv, PHPMailer, MySQL (utf8mb4), Bootstrap 5 e JavaScript simples, sem etapa de build. Testes com PHPUnit.

## Pastas

```
app/          código (Controllers, Middlewares, Suporte, Views, Console)
bin/urdi      linha de comando
config/       configuração, contêiner e rotas
database/     scripts SQL numerados (database/migrations/NNNN_nome.sql)
docs/         especificação e docs/api.md (rotas e ganchos)
lang/         traduções (lang/pt-BR/*.json); lang/qps = pseudo-língua de teste, gerada
public/       a ÚNICA pasta acessível pela web (index.php e arquivos estáticos)
storage/logs/ registros técnicos
tests/        Unit, Http e Integracao (PHPUnit)
```

## Só `public/` é acessível pela web

- **Desenvolvimento (Apache em `C:\Apache24`)**: o `httpd.conf` tem um VirtualHost `urdi` com raiz em `urdi/public`, nega a pasta `urdi` inteira e libera só `urdi/public`. O `hosts` tem `127.0.0.1 urdi`.
- **Reserva**: o `.htaccess` da raiz reescreve tudo para `public/`; cada pasta sensível tem um `.htaccess` com `Require all denied`.
- **Servidor**: o domínio (ou subdomínio) aponta para `public/`. Se a hospedagem não permitir, vale a reserva do `.htaccess`, como no Midgard.
- **Conferir**: `php bin/urdi verificar-publica http://urdi`. A verificação também existe no PHPUnit: defina `URDI_URL_VERIFICACAO=http://urdi`.

## Instalação na máquina de desenvolvimento

```powershell
# PHP 8.4 de C:\php e Composer do Laragon
C:\php\php-8.4.3-Win32-vs17-x64\php.exe C:\laragon\bin\composer\composer.phar install
copy .env.example .env
php bin/urdi chave:gerar --gravar
php bin/urdi migrar --criar-banco
```

## Comandos (`php bin/urdi ajuda`)

| Comando | O que faz |
|---|---|
| `migrar [--criar-banco] [--banco=nome]` | aplica os scripts SQL pendentes e registra-os em `migracao_aplicada` |
| `migrar:situacao` | lista os scripts aplicados e os pendentes; aponta script alterado depois de aplicado |
| `chave:gerar [--gravar]` | gera o `APP_SECRET` |
| `idioma:pseudo` | gera a pseudo-língua `qps` (abra a Urdi com `?idioma=qps`, fora de produção) |
| `idioma:verificar` | aponta chaves usadas no código que faltam no pt-BR |
| `verificar-publica [url]` | confere que só `public/` é servida |
| `conta:admin --email= --nome= [--promover]` | cria o primeiro administrador (sem senha) ou promove uma conta |
| `convite:criar [--email=] [--dias=7]` | gera um convite e mostra o link (uma vez só) |
| `token:criar --email= --nome= [--permissao=so_ver\|ver_e_mudar] [--dias=]` | cria um token da API (aparece uma vez só) |
| `token:listar --email=` / `token:revogar --email= --id=` | lista e revoga tokens |

## Acesso (Fase 2)

- **Só com convite**: o cadastro aberto está desligado (`CADASTRO_ABERTO=false`).
- **Primeiro administrador**: `php bin/urdi conta:admin --email=... --nome="..."`. A conta nasce sem senha; para entrar, abra `/entrar` e peça um código.
- **Código por e-mail** (o jeito principal):
  - 6 dígitos, válido por 10 minutos e uma vez só;
  - vale só no navegador que pediu, pelo cookie `urdi_nav` (nunca pelo IP);
  - um pedido novo anula o anterior, e 5 erros também.
- **Senha opcional**: guardada só como hash (Argon2id), com recuperação por link de 30 minutos e uso único.
- **Sessões**:
  - "lembrar" vale 7 dias, renovados a cada uso, com teto de 30;
  - sem "lembrar", termina ao fechar o navegador (e o servidor encerra a sessão após 12 horas sem uso).
  - Os prazos estão no `.env`.
- **Limites de tentativas**, contados por e-mail e por endereço de origem (guardado só como hash):
  - pedidos de código: 5 por hora;
  - senha: 5 erros a cada 15 minutos;
  - recuperação: 3 por hora.
- **E-mails**: `MAIL_DRIVER=log` grava em `storage/logs/emails-AAAA-MM.log`, para testar sem servidor de e-mail. Em produção, use `MAIL_DRIVER=smtp`: com `log`, a Urdi recusa o envio.

## Esteira e API (Fase 3)

- **Duas portas, as mesmas operações** (detalhes em [docs/api.md](docs/api.md)):
  - `/api/v1`: só com token (`Authorization: Bearer urdi_...`); origem `api`; limite de uso por token, por minuto (`API_LIMITE_POR_MINUTO`, padrão 120);
  - `/app/v1`: para as telas, pela sessão e com CSRF; origem `tela`.
- **Códigos**: único por conta (`#12`) e fragmentado (`AR1-PRJ1-T1`), lidos com tolerância (`ar001-prj001`, `12`). Mover gera código novo e guarda o histórico.
- **Auditoria**: toda gravação registra antes, depois, origem e autor, e devolve `auditoria_id`. Por ora, só o "vi hoje" pode ser desfeito.
- **Repetição segura**: mande `Idempotency-Key` nas gravações; o mesmo pedido repetido em 24 horas devolve a mesma resposta.

## Nota, filas e rotinas (Fase 4)

- **Nota**: a fórmula da planilha (perfil Equilíbrio), com os perfis prontos e o ajuste fino em `/prioridade`. A prévia não grava; a mudança grava o histórico e recalcula tudo.
- **Filas**: ACs, PRJs e tarefas (rotinas na fila primeiro), com fila curta, modo foco (`/fila/proximo`) e "adiar" até o fim do dia.
- **Rotinas (Orvalho)**: as 15 frequências (a v1.1 trouxe "mensalmente no dia X", "mensalmente antes do dia X" e a antecedência por rotina), o fechamento com histórico, a oferta de abandono nas fixas e o fator de espera nas escorregadias.
- **Recálculo diário**: coloque no cron (ou no agendador de tarefas da hospedagem), de hora em hora:
  ```
  php bin/urdi nota:recalcular-diario
  ```
  Cada conta é recalculada uma vez por dia, depois das 03:00 do seu fuso. Se o comando não rodar, a primeira consulta do dia à fila recalcula.

## Pomodoro (completo, Fases 1 a 4 do módulo)

As regras estão em `app/Services/Pomodoro/` e a API, em `/api/v1/pomodoro` e `/app/v1/pomodoro` (veja `docs/api.md`). As telas começam em `/pomodoro`. Depois de atualizar o código, rode `php bin/urdi migrar --criar-banco`: ele aplica a migração 0007 e cria o banco de métricas.

- **Vetores**: {MS} por semana (segunda a domingo) com desfecho; UC e 3ATV por dia, com avaliação de cada elemento. O planejamento fecha as rotinas indicadas nos parâmetros, se estiverem na fila.
- **Bloco**: programando → em execução → fechando → fechado. Só um bloco ou pausa em curso por vez. O tempo só avisa; um bloco esquecido aberto aceita a hora em que a pessoa parou. O encerramento (antes, no tempo, estendido) tem um minuto de folga.
- **Triagem**: nada se programa nem se inicia com ação sem destino. No 1º bloco do dia entram também as sobras do Backlog anterior e as Ações Recorrentes.
- **Ações**: desdobramento em árvore, energia opcional com herança, captura (Fuga no bloco em execução, ROE fora dele), espurgo e promoção.
- **Esteira**: Concluída e Andou movimentam o item ligado, pelo código único; programar não movimenta.
- **Muninn e desfazer**: toda mudança gera um `acao_movimento`; desfazer grava um movimento novo e desfaz também o movimento do item. Promoção não se desfaz; desdobramento, só com as filhas intactas.
- **Telas** (`app/Views/pomodoro/`, `PomodoroController`): só leem. O que grava vai por `/app/v1/pomodoro`, enviado por `public/assets/js/formularios.js`: um `<form data-api="...">` vira pedido JSON, e o conteúdo da página é trocado no lugar. As opções do formulário estão no começo do arquivo.
- **Cronômetro**: usa a hora do servidor e avisa uma vez (som, recado e, com permissão, notificação). Nunca encerra nada.

- **Indicadores** (`Indicadores`, tela `/pomodoro/relatorios`): calculados na hora, nada é guardado. As regras de contagem estão no começo da classe. A semana conta no mês em que começa.

### Métricas de uso (valem para a Urdi inteira)

Ficam em outro banco (`METRICAS_DATABASE`, padrão `urdi_metricas`; scripts em `database/migrations_metricas/`), com um pseudônimo no lugar da conta. `RegistroDeUso` escuta os eventos e grava só os de `config/metricas.php`: nunca textos nem códigos de itens. Com "Ajudar a melhorar" desligada, só erros técnicos, sem pseudônimo. Se o banco não responder, o uso da Urdi segue normal e o aviso vai para `storage/logs`. `METRICAS_ATIVAS=false` desliga tudo. Anonimização aos 90 dias e painel são do módulo de métricas.

### Huginn e Bragi (valem para a Urdi inteira)

- **Huginn · captura rápida**: botão flutuante em toda tela com conta aberta, ou Alt+Shift+H. `Urdi.huginn.enviar` é o ponto que a v3 pode trocar por um pedido à Urdi.
- **Bragi · ajuda**: uma ficha por arquivo em `lang/{idioma}/ajuda/{chave}.md`. No cabeçalho: `chave`, `titulo`, `resumo`, `exemplo` (opcional) e `relacionadas`. O texto aceita parágrafos, listas com `- ` e `**negrito**`; `{marca}` e `{nome:huginn}` viram os nomes. **As 35 fichas atuais são provisórias, para revisão.**
  - Numa tela nova: passe `ajuda` (a chave da ficha) e, na primeira visita, `dica` ao layout; o "i" de um conceito é `$v->conceito('fuga')`.
  - "Abrir no manual" e Ting já têm lugar no painel, escondidos até existirem (`app/Views/layouts/_captura.php`).

## Servidor MCP (Urdi Bifrost, etapa 1)

Em `POST /mcp`, por token Bearer: 25 ferramentas e 3 recursos que repassam tudo à API, com a origem `mcp`. Para conectar o Claude Code, crie um token (`token:criar`) e rode `claude mcp add --transport http --scope user urdi http://urdi/mcp --header "Authorization: Bearer <token>"`. Detalhes em `docs/api.md` ("Servidor MCP") e o desenho em `docs/API e MCP -v4.md`, seção 8.

## Testes

```powershell
php vendor/bin/phpunit
```

Os testes de integração usam o banco `DB_TESTE_DATABASE` (`urdi_teste`, e `urdi_teste_migrador` para o teste do migrador) e `METRICAS_TESTE_DATABASE` (`urdi_metricas_teste`), que é **apagado e recriado** a cada execução. Sem MySQL no ar, esses testes ficam de lado.

## Decisões técnicas

- **Datas em UTC**: o PHP e a sessão do MySQL rodam em UTC. O fuso de cada pessoa entra só no cálculo de "hoje" e na exibição. O Midgard usa um fuso único da aplicação; a Urdi não.
- **Multilíngue**: nenhum texto de interface no código, nem a marca. As chaves são estáveis e ficam em JSON. As mensagens usam o formato ICU (`{nome}`, `{n, plural, ...}`), formatadas pela extensão `intl`. pt-BR é a língua padrão e a de reserva. O JavaScript recebe o catálogo por `/i18n/{idioma}.json`.
- **CSRF**: middleware próprio (aprovado em 13/12/2026), com token HMAC ligado ao navegador (antes do login) ou à sessão (depois). Ele vale para toda rota POST, PUT, PATCH e DELETE. A API com token Bearer não usa cookie e fica fora do CSRF.
- **Cookies**: só os essenciais (`urdi_nav` e, a partir da Fase 2, `urdi_sessao`), sempre com HttpOnly e SameSite=Lax, e com Secure sob HTTPS ou em produção.
- **CSP restrita**: só arquivos da própria Urdi. Nada de script embutido nem de recurso de terceiros; o Bootstrap fica em `public/assets/vendor`.
- **PHPMailer 7.4** em vez do 6.x do Midgard: a 6.x tem alertas de segurança que só foram corrigidos na 7.4.
