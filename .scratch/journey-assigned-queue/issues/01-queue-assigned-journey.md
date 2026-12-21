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
- Revisão da especificação apontou que uma jornada sem origem não pode ser cancelada pelo titular, mas era aceita como base para criar uma fila pendente. A fila agora só é criada atrás de uma jornada explicitamente iniciada pelo titular; foi acrescentado um teste de conflito para origem desconhecida. A regra existente de cancelamento foi preservada.
- Revalidação após a correção: `vendor/bin/phpunit` passou com 462 testes e 3.138 assertions; `composer quality` passou (Pint, PHPStan e PHPMD).
- Evidência automatizada por rota: `GET /api/users/{user}/journeys?status=pending` retorna a pendência na listagem e métricas sem contá-la como em andamento; `GET /api/journeys/{journey}` retorna `status=pending` e `started_at=null`; ambos validam o fluxo HTTP do teste e o estado persistido. `POST /api/users/{user}/journeys` valida criação pendente, resposta `201` e registro em banco; `POST /api/journeys/current/finalize` e `POST /api/journeys/{journey}/cancel` validam promoção e timestamps persistidos. O fluxo real HTTP isolado anterior também exerceu criação, atualização de competências, finalização e cancelamento com sessão/CSRF.
- Os GETs de listagem e detalhe acima foram exercitados pela suíte Feature, mas não foram repetidos manualmente via servidor HTTP: o SQLite isolado atual não tem usuário/admin ativo de teste e o projeto não disponibiliza provisionamento desses perfis por uma rota pública; preparar usuários diretamente no banco para um teste manual é vedado por `Tests.MD`. A execução HTTP manual existente cobriu os fluxos mutáveis; os GETs pendentes permanecem cobertos pelos testes Feature.
- PR [#107](https://github.com/Jornada-de-Privacidade-Seguranca/jornada-capacitacao-api/pull/107) está aberta com as labels `Needs Review` e `Blocked By Dependency`; Gabriel Cesário (`Cezari0o`) foi solicitado como revisor. A história #184 está em `Needs Review` no Taiga.
