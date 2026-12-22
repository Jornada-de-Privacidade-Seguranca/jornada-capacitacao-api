# Jornada de Capacitacao API

Backend REST em Laravel para a Jornada de Capacitacao para Privacidade e Seguranca.

## Requisitos

- Docker com Docker Compose.
- Portas locais livres: `8030` para API e `5432` para PostgreSQL.
- Porta local livre `8031` para a documentacao Swagger.

## Setup local

```bash
cd api
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

A API ficara disponivel em `http://localhost:8030`.
A documentacao Swagger ficara disponivel em `http://localhost:8031`.

## Envio de e-mails

Por padrao, os e-mails da API ficam no Mailpit, em `http://localhost:8025`. Ele so
captura as mensagens e nao entrega a ninguem.

Para enviar de verdade, o Compose sobe o servico `postfix`: um relay com fila que
recebe os e-mails da API e os repassa ao Brevo (`smtp-relay.brevo.com:587`, com
TLS e autenticacao). A porta 25 do relay fica so na rede interna do Compose.

1. No Brevo, valide o remetente que sera usado e copie o login e a chave SMTP em
   **SMTP & API > SMTP**.
2. No `.env`, configure:

   ```dotenv
   MAIL_HOST=postfix
   MAIL_PORT=25
   MAIL_FROM_ADDRESS="remetente-validado@seu-dominio"
   POSTFIX_RELAY_USER=login-smtp-do-brevo
   POSTFIX_RELAY_PASSWORD=chave-smtp-do-brevo
   ```

3. Recrie os containers: `docker compose up -d --build app postfix`.

### Limite diario e fila

O plano gratuito do Brevo permite 300 e-mails por dia, contando cada destinatario.
O relay controla essa cota (`MAIL_DAILY_LIMIT`, padrao 300, com o dia contado em
`MAIL_QUOTA_TIMEZONE`, padrao UTC):

- dentro da cota, a mensagem segue para o Brevo;
- com a cota esgotada, a API continua recebendo sucesso e a mensagem fica retida na
  fila do Postfix, sem ser perdida;
- as mensagens retidas saem automaticamente, da mais antiga para a mais nova,
  assim que houver cota de novo (por exemplo, depois da virada do dia).

Outros limites configuraveis no `.env`: `POSTFIX_RELAY_RATE_DELAY` (intervalo entre
entregas, padrao `1s`), `POSTFIX_RELAY_CONCURRENCY` (entregas simultaneas, padrao
2), `POSTFIX_MESSAGE_SIZE_LIMIT` (tamanho maximo, padrao 10 MB),
`POSTFIX_QUEUE_LIFETIME` (tempo maximo na fila quando o Brevo recusa
temporariamente, padrao `2d`) e `POSTFIX_ALLOWED_SENDER_DOMAINS` (dominios de
remetente aceitos, separados por virgula).

Para acompanhar:

```bash
docker compose exec postfix mail-quota status   # uso do dia e tamanho das filas
docker compose exec postfix postqueue -p        # mensagens na fila
docker compose logs -f postfix                  # entregas e recusas do Brevo
```

A fila e a contagem da cota ficam nos volumes `postfix-queue` e `postfix-quota` e
sobrevivem a recriacao do container.

## Teste inicial

```bash
curl http://localhost:8030/api/auth/csrf-token
```

Resposta esperada:

```json
{
  "success": true,
  "message": "Token CSRF gerado com sucesso.",
  "data": {
    "csrf_token": "..."
  }
}
```

## Testes automatizados

```bash
docker compose exec app php artisan test
```

Os testes usam SQLite em memoria por meio do `phpunit.xml`.

## Testes e qualidade de codigo

Instale as dependencias do projeto antes de executar as validacoes locais:

```bash
composer install
```

Quando estiver usando Docker, execute os comandos dentro do container da aplicacao:

```bash
docker compose exec app composer check
```

### Testes

Execute os testes automatizados com:

```bash
composer test
```

Comando equivalente:

```bash
php artisan test
```

Os testes usam `APP_ENV=testing` e SQLite em memoria conforme configurado em `phpunit.xml`.

### Formatacao

Verifique a formatacao sem modificar arquivos:

```bash
composer quality:pint
```

Comando equivalente:

```bash
vendor/bin/pint --test
```

Para corrigir a formatacao localmente, use:

```bash
composer format
```

Comando equivalente:

```bash
vendor/bin/pint
```

Esse comando modifica arquivos e nao faz parte da validacao completa automatica.

### Analise estatica

Execute PHPStan com Larastan:

```bash
composer quality:phpstan
```

Comando equivalente:

```bash
vendor/bin/phpstan analyse
```

### Code smells

Execute PHPMD:

```bash
composer quality:phpmd
```

Comando equivalente:

```bash
vendor/bin/phpmd app text phpmd.xml
```

### Qualidade

Execute todas as verificacoes de qualidade:

```bash
composer quality
```

Esse comando executa Laravel Pint, PHPStan/Larastan e PHPMD.

### Validacao completa

Antes de abrir ou atualizar um Pull Request, execute:

```bash
composer check
```

Esse comando executa Laravel Pint, PHPStan/Larastan, PHPMD e os testes automatizados. Caso qualquer etapa falhe, o comando sera finalizado com erro e o problema devera ser corrigido antes do envio do codigo.

### Integracao continua

Todos os Pull Requests destinados a branch `main` executam automaticamente as verificacoes de qualidade e os testes pelo GitHub Actions.

As mesmas verificacoes podem ser executadas localmente antes do envio utilizando:

```bash
composer check
```

Relacao entre comandos locais e CI:

| Local | CI |
| --- | --- |
| `composer quality` | `Quality` |
| `composer test` | `Tests` |
| `composer check` | `Quality` + `Tests` |

O check `Quality` executa Laravel Pint, PHPStan/Larastan e PHPMD. O check `Tests` executa PHPUnit / Laravel Tests.

Os checks `Quality` e `Tests` devem estar configurados como obrigatorios para merge na branch `main`.

## Auditoria de dependencias

O GitHub Actions executa o check `Dependency Audit` em Pull Requests para `main`, em pushes para `main`, semanalmente e quando iniciado manualmente pela aba **Actions**. A auditoria usa `composer audit` sobre o `composer.lock`; dependencias de desenvolvimento tambem sao verificadas. Vulnerabilidades conhecidas fazem o check falhar.

Para executar localmente, instale o Composer 2 e PHP 8.3 ou superior e rode:

```bash
composer audit --locked --no-interaction
```

Para corrigir uma falha, atualize as dependencias afetadas dentro das restricoes de `composer.json` e atualize o lockfile:

```bash
composer update nome/do-pacote --with-all-dependencies
composer audit --locked --no-interaction
```

Se a atualizacao de um pacote exigir mudancas incompatíveis nas restricoes atuais, avalie a menor versao corrigida compativel antes de alterar o `composer.json`. Nao ignore avisos de seguranca para fazer o check passar. Dependabot verifica alertas e propoe atualizacoes semanais para dependencias Composer e GitHub Actions.

O check `Dependency Audit` deve ser obrigatorio para merge em `main`, junto de `Quality` e `Tests`.

## Documentacao Swagger

A especificacao OpenAPI fica em `docs/openapi.yaml`.

Com os containers ativos, acesse:

```text
http://localhost:8031
```

O Swagger UI carrega a documentacao dos endpoints disponiveis da API.

## Frontend

No frontend Next, configure:

```env
NEXT_PUBLIC_API_URL=http://localhost:8030/api
```

Use os endpoints documentados no Swagger como contrato de integracao.

## Arquitetura

O projeto usa MVC com Services e Repositories:

- Controllers recebem requests, validam entrada e delegam para Services.
- Services concentram regras de negocio e orquestracao.
- Repositories encapsulam acesso a dados.
- Interfaces ficam em `app/Repositories/Contracts`.
- Implementacoes Eloquent ficam em `app/Repositories/Eloquent`.
- Bindings ficam em `app/Providers/RepositoryServiceProvider.php`.

Ao adicionar uma entidade, crie migration, model, repository interface, repository implementation, service, controller, form requests quando houver entrada de dados e testes basicos.

## Endpoints iniciais

- `POST /api/auth/register`
- `GET /api/auth/csrf-token`
- `POST /api/auth/login`
- `GET /api/me`
- `GET /api/dashboard`
- `POST /api/auth/logout`
- `GET /api/journey-profiles`
- `GET /api/journey-profiles/{id}`
- `GET /api/users/{user}/journeys`
