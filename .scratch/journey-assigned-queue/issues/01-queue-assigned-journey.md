# Fila de jornada atribuída

- Taiga: [#184](https://tree.taiga.io/project/jotaf-dashboard/us/184)
- Taiga internal ID: `9782861`
- Status: `ready-for-human`
- Branch: `feature/taiga-184-queued-assigned-journey`

## Critérios de aceite

- Administrador/gestor com `journeys.assign` pode enfileirar jornada enquanto há uma jornada própria ativa.
- Ao concluir a jornada ativa, a atribuída vira a próxima jornada ativa obrigatória.
- Usuário não inicia uma jornada própria enquanto houver atribuída pendente ou ativa.
- Não permitir segunda atribuída pendente ou ativa.
- Se a jornada própria ativa for cancelada com uma atribuída pendente, promover a atribuída para evitar uma fila sem jornada atual.
- Cobrir permissões e transições com testes de API; atualizar o contrato OpenAPI.

## Comments

- Implementado em `DH_INICIO` nullable, com backfill único de `DH_CRIADO_EM` para jornadas existentes; registros pendentes mantêm `DH_INICIO` nulo. Scripts SQL de instalação e contrato OpenAPI também foram atualizados.
- Atribuições pendentes são promovidas quando a jornada própria anterior é finalizada ou cancelada. Início próprio e outra atribuição ficam bloqueados enquanto houver atribuída pendente/em andamento.
- Testes: PHPUnit completo passou com 460 testes/3.131 assertions; após acrescentar o caso de início próprio bloqueado somente por fila pendente, os testes afetados passaram com 26 testes/168 assertions. `composer quality` passou: Pint, PHPStan sem erros e PHPMD. `php artisan test --compact` terminou com exit 0/3.131 assertions, mas seu wrapper marcou 454 casos como warnings `file_get_contents`; PHPUnit direto passou sem warnings.
- Verificação HTTP isolada com login e CSRF real percorreu início próprio, POST de atribuição pendente, atualização de competências, finalização e promoção; em segundo fluxo, cancelamento da jornada atribuída ativa, nova jornada própria, nova atribuição e cancelamento próprio com promoção. SQLite temporário, servidor e sessões foram removidos; porta 8765 ficou sem listener.
- Nenhum push, PR ou alteração remota Taiga foi feito; aguardando revisão humana.
