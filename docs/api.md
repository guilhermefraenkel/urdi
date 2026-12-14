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

## Rotas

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
| GET | `/api/v1/eu` | a conta e o token em uso | token |
| POST | `/dev/eco`, GET `/dev/esqueleto` | só fora de produção | — |

## Separação entre contas

Todo acesso a dados do usuário passa por `App\Suporte\Banco\DaConta`:
- os métodos `buscar`, `obter`, `inserir`, `atualizar` e `contar` acrescentam o `conta_id` sozinhos;
- `consultar` e `executar` recusam SQL sem `:conta_id`.

Registro de outra conta responde `nao_encontrado`. Serviços de linha de comando e tarefas agendadas usam `DaConta::daConta($id)`.

## Ganchos para os módulos seguintes

Serão preenchidos nas Fases 3 e 4 (Pomodoro, anotações, Drive, métricas e migração).
