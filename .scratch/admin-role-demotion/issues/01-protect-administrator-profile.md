# Ticket 01: Proteger o perfil de administrador contra rebaixamento

Taiga: [#182](https://tree.taiga.io/project/jotaf-dashboard/us/182)
Status: ready-for-human

## Critérios de aceite

- A API impede o rebaixamento direto do perfil Administrador.
- A API impede o caminho indireto Administrador -> Gestor -> Usuário.
- Alterações autorizadas para contas não administradoras continuam funcionando.
- A proteção é aplicada no serviço do backend que altera perfis, sem depender da interface.
- Testes cobrem rebaixamento direto, tentativa de rebaixamento em etapas e alterações de perfil permitidas.
- A documentação OpenAPI descreve o erro de conflito.

## Comments

- Implementação iniciada na branch `feature/taiga-182-admin-demotion`.
- O serviço de gestão bloqueia a alteração do perfil de um administrador ativo e preserva `LAST_ADMIN_REQUIRED` para o último administrador ativo.
- `composer check`: passou (Pint, PHPStan, PHPMD e suite completa: 452 testes, 3054 assertions). O PHPMD emitiu apenas aviso de uso de argumento posicional deprecado.
- `php artisan test --filter=UserAccessProfileManagementTest`: 7 testes e 196 assertions passaram.
- Verificação HTTP em banco SQLite temporário: registro e ativação de usuário, promoção a Administrador, tentativas Admin -> Gestor e Admin -> Usuário retornaram `409 ADMIN_PROFILE_CHANGE_FORBIDDEN`; `GET /api/users/{id}` confirmou que o perfil continuou Administrador. O banco temporário foi removido.
