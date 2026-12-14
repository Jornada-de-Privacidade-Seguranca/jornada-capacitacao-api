# Ticket 01: Completar validações do PR #86

- Taiga: [#190](https://tree.taiga.io/project/jotaf-dashboard/us/190)
- Taiga ID interno: `9785297`
- Status: ready-for-human

## Critérios de aceite

1. A jornada usada como fixture de cancelamento tem `DH_FIM` e `DH_CANCELADA_EM` preenchidos; o teste comprova que ela não aumenta `completed_journeys_count`.
2. Registrar a verificação manual por HTTP real de `GET /api/users/{user}`, `PATCH /api/users/{user}` e `PUT /api/users/{user}/access-profile`, observando resposta e persistência, ou documentar com precisão por que cada chamada não pôde ser feita com segurança.

## Comments

- Corrigi a fixture: a jornada cancelada agora também tem `DH_FIM`; o teste mantém a contagem em 2 jornadas concluídas.
- Verificação HTTP executada contra `127.0.0.1` com `APP_ENV=testing` e SQLite temporário isolado. `GET /api/users/2` retornou sucesso e perfil comum. `PATCH /api/users/2` retornou sucesso com o departamento atualizado; um `GET` posterior confirmou a persistência. `PUT /api/users/2/access-profile` retornou sucesso com perfil 2; outro `GET` confirmou o perfil persistido. As alterações ocorreram somente no banco temporário, removido após o teste.
- Teste afetado: `vendor/bin/phpunit --filter=test_users_listing_and_detail_expose_registration_number_and_completed_journeys_count --display-warnings` — passou (1 teste, 15 assertions).
- Qualidade: `composer quality` passou (Pint, PHPStan e PHPMD).
- Docker não estava disponível neste host; as verificações foram executadas localmente com variáveis de teste explícitas. Nenhum `.env` foi usado.
