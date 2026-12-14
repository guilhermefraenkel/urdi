# Urdi · rotas e ganchos (documento curto, atualizado a cada fase)

A documentação completa da API é a tarefa AR006-PRJ010-T007.

## Convenções já em vigor (Fase 1)

- **Erros**: código neutro estável e mensagem na língua da pessoa.
  ```json
  {"erro": {"codigo": "nao_encontrado", "mensagem": "Não encontramos o que você procurou...", "detalhes": {}}}
  ```
  Nas telas, os erros aparecem numa página gentil. Por enquanto, os códigos são: `nao_encontrado` (404), `metodo_nao_permitido` (405), `requisicao_invalida` (400), `nao_autenticado` (401), `sem_permissao` (403), `csrf_invalido` (403), `idioma_indisponivel` (404) e `erro_interno` (500, registrado em `storage/logs/erros-AAAA-MM.log`).
- **CSRF**: toda rota POST, PUT, PATCH ou DELETE exige o cabeçalho `X-CSRF-Token` (JavaScript) ou o campo `_csrf` (formulário). O token está em `<meta name="csrf-token">`. A exceção são os pedidos a `/api/...` com `Authorization: Bearer`, que não usam cookie.
- **Língua**: a da conta (Fase 2). Antes do login, vem do `Accept-Language`, com pt-BR de reserva. A resposta traz `Content-Language`.

## Rotas

| Método | Caminho | O quê | Fase |
|---|---|---|---|
| GET | `/` | página inicial (Fase 1: demonstração do esqueleto) | 1 |
| GET | `/i18n/{idioma}.json` | catálogo de traduções para o JavaScript (com o pt-BR de reserva) | 1 |
| POST | `/dev/eco` | só fora de produção: responde "ok" a um envio com token CSRF válido | 1 |

## Ganchos para os módulos seguintes

Serão preenchidos nas Fases 3 e 4 (Pomodoro, anotações, Drive, métricas e migração).
