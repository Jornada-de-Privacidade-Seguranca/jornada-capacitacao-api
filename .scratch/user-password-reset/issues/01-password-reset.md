# Ticket 01: Redefinição de senha

Taiga: [#180](https://tree.taiga.io/project/jotaf-dashboard/us/180) (ID interno: 9782857)
Status: ready-for-human

## Escopo

- Endpoint público para solicitar link de redefinição por e-mail sem revelar se a conta existe.
- Endpoint para redefinir a senha com token temporário, expirável e de uso único.
- E-mail com link do frontend; token persistido somente como hash e sem logs sensíveis.
- Testes de fluxo, expiração, token inválido/reutilizado e compatibilidade com convites.
- Atualizar OpenAPI.

## Critérios de aceite

- A senha só muda após token válido e ainda não expirado.
- Após uso, o token é removido e não pode ser reutilizado.
- O prazo usa `auth.passwords.users.expire`.
- Respostas de solicitação não permitem enumeração de contas.

## Comments

- Implementado: endpoints `POST /api/auth/password-reset/request` e `POST /api/auth/password-reset/complete`, e-mail com link, token temporário armazenado como hash, expiração configurada por `auth.passwords.users.expire`, limitação de tentativas e consumo atômico de uso único. Convites pendentes continuam usando o token compartilhado sem serem sobrescritos.
- Atualizados OpenAPI e testes de feature para solicitação, resposta sem enumeração, convite pendente, token inválido/expirado/reutilizado, alteração da senha e transporte de log.
- Validação: `php artisan test --filter=UserPasswordResetTest` (5 testes, 36 assertions) e `composer quality` (Pint, PHPStan e PHPMD passaram; PHPMD exibiu aviso de depreciação posicional).
- Checagem HTTP local com SQLite isolado: solicitação para conta inexistente retornou 200 genérico; token inválido retornou 422; reset válido retornou 200 e a verificação isolada confirmou senha atualizada e token consumido. Ambiente isolado e arquivos temporários removidos.
- Docker indisponível neste host; os testes e a checagem manual foram executados com SQLite local isolado.
