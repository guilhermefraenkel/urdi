# Urdi · Guia de publicação na web (HostGator e cPanel, sem SSH)

> Versão 2 (17/12/2026). Tarefa AR006-PRJ014-T007. A versão 1 seguia o guia do Dagnott (SSH e `git pull`), mas a conta da HostGator não tem acesso ao terminal. Por isso a publicação é por **pacote .zip enviado pelo Gerenciador de Arquivos** e os comandos rodam pelo **Cron do cPanel**.

| Ambiente | Endereço | Pasta no servidor | Bancos | Situação |
|---|---|---|---|---|
| Homologação (testes, dados de teste) | `https://urdi-dev.astics.com.br` | `~/urdi-dev.astics.com.br` | `istics62_urdi_dev` e `istics62_urdi_dev_metricas` | no ar desde 17/12/2026 |
| Produção (dados de verdade) | `https://urdi.app.br` | `~/urdi.app.br` | `istics62_urdi_prod` e `istics62_urdi_prod_metricas` | a fazer |

Conta do cPanel: `istics62`, servidor `br494.hostgator.com.br` (a pasta principal é `/home1/istics62`). A HostGator põe o prefixo `istics62_` em todo banco e usuário MySQL.

## 1. O que o servidor tem

- PHP 8.4 (`/usr/local/bin/ea-php84`), com todas as extensões que a Urdi usa.
- MySQL, AutoSSL (HTTPS gratuito) e o Cron do cPanel.
- **Sem SSH**: o acesso ao terminal não está liberado na conta. (Uma chave `urdi_hostgator` ficou autorizada no cPanel; se um dia o SSH for liberado, ela já serve.)

## 2. As duas ferramentas

- **`php bin/empacotar.php`** (roda na máquina de desenvolvimento): monta em `publicacao/` um .zip com o código versionado e a pasta `vendor/`. Sem opção, é um **pacote de atualização, sem `.env`**: ele nunca apaga as senhas do servidor. Com `--env=arquivo`, inclui o arquivo como `.env` e gera a `APP_SECRET` se ela estiver vazia (só na primeira instalação). A pasta `publicacao/` fica fora do Git.
- **`bin/publicar.sh`** (roda no servidor, pelo Cron): aplica as migrações nos dois bancos, mostra a situação, cria a conta administradora (se receber um e-mail) e confere, por HTTP de verdade, que só a pasta `public/` fica visível na web. Tudo vai para `storage/logs/publicacao.log`.

## 3. Primeira instalação de um ambiente

### No cPanel

1. **Bancos de dados MySQL:** crie os dois bancos do ambiente e um usuário com senha forte, e dê a ele **todos os privilégios nos dois bancos**. (O usuário comum não cria banco por SQL na HostGator: por isso os bancos nascem aqui.)
2. **Contas de e-mail:** a conta de envio é `nao-responda@astics.com.br`. Servidor de saída `br494.hostgator.com.br`, porta 465, SSL.
3. **Domínios:** crie o domínio e **desmarque** "Compartilhar raiz do documento". Depois de enviar os arquivos, ajuste a raiz do documento para `<pasta do domínio>/public`. Para isso, clique em **Gerenciar** na linha do domínio. Confira o certificado em **Status SSL/TLS**.

### Na máquina de desenvolvimento

4. Copie `publicacao/homologacao.env` (o modelo da homologação, fora do Git) e ajuste endereço, bancos e usuário do novo ambiente. Deixe `APP_SECRET=` vazio e as senhas como `''`.
5. Rode `php bin/empacotar.php --env=publicacao/<arquivo>.env`.

### No Gerenciador de Arquivos

6. Em Configurações, ligue **Mostrar arquivos ocultos**.
7. Envie o .zip para a pasta do domínio, extraia e apague o .zip.
8. Edite o `.env` e preencha as duas senhas **entre aspas simples**: `DB_PASSWORD='...'` e `MAIL_PASSWORD='...'`. Sem as aspas, caracteres como `#`, `$` ou espaço estragam a senha. A senha não pode conter aspa simples.

### No Cron do cPanel

9. Crie um trabalho **Uma vez por minuto** com o comando:
   ```
   sh $HOME/<pasta do domínio>/bin/publicar.sh seu@email "Seu nome"
   ```
10. Espere 2 minutos e **exclua o trabalho**.
11. Leia `<pasta do domínio>/storage/logs/publicacao.log`. Ele deve mostrar as migrações aplicadas nos dois bancos, a conta criada e todos os caminhos "ok". O aviso `/urdi/.env: respondeu 406` é o firewall da HostGator bloqueando antes da Urdi, e pode ser ignorado.
12. Entre em `https://<endereço>/entrar` com o código que chega por e-mail. Se não chegar, olhe no spam.

## 4. Atualizar depois de novos commits

1. Na máquina de desenvolvimento: `php bin/empacotar.php` (sem `--env`).
2. Antes, faça uma cópia dos dois bancos: cPanel → **Backup** ou **phpMyAdmin** → Exportar.
3. Envie o .zip para a pasta do domínio e extraia **por cima**, aceitando substituir. O `.env` e o `storage/` do servidor ficam intactos.
4. Cron uma vez por minuto com `sh $HOME/<pasta do domínio>/bin/publicar.sh` (sem e-mail). Exclua depois de 2 minutos e leia o log.

Arquivos apagados no repositório continuam no servidor depois de extrair por cima. Se algum deles importar, apague-o à mão pelo Gerenciador de Arquivos.

## 5. Tarefas fixas no Cron

O recálculo diário das notas roda **de hora em hora** (Configurações comuns → Uma vez por hora):

```
/usr/local/bin/ea-php84 $HOME/<pasta do domínio>/bin/urdi nota:recalcular-diario >/dev/null 2>&1
```

## 6. Cuidados

- O `.env` fica só no servidor. Nunca vai para o Git nem para outro lugar. Os pacotes de instalação também contêm a `APP_SECRET`: apague-os de `publicacao/` depois de usar.
- A homologação usa só dados de teste. Os dados de verdade ficam só na produção.
- Só publique em produção uma versão que já passou pela homologação.
- O `astics.com.br` tem SPF, DKIM e DMARC válidos (SPF instalado em 17/12/2026 pelo cPanel → Controle do envio de e-mail). Se o remetente mudar de domínio, confira o novo domínio no mesmo lugar, para o código de entrada não cair no spam.
