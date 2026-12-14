# Enfileirar jornada atribuída

- Taiga: [#184 — Enfileirar jornada atribuída enquanto o usuário conclui uma jornada própria](https://tree.taiga.io/project/jotaf-dashboard/us/184)
- Taiga internal ID: `9782861`
- Status: `ready-for-human`

## Escopo

Com uma jornada iniciada pelo usuário em andamento, um administrador ou gestor com `journeys.assign` pode atribuir uma jornada seguinte. A jornada atribuída permanece pendente até a jornada ativa ser concluída. Se o titular cancelar a jornada própria ativa, a atribuída pendente é promovida na mesma transação para não deixar a fila sem jornada atual. A fila não pode conter mais de uma jornada atribuída pendente ou em andamento e bloqueia um novo início próprio.

## Representação persistida

`DH_CRIADO_EM` registra quando a jornada foi criada/atribuída. A nova coluna nullable `DH_INICIO` registra o início efetivo; registros existentes recebem backfill de `DH_CRIADO_EM` na migration. Uma fila pendente tem `DH_INICIO`, `DH_FIM` e `DH_CANCELADA_EM` nulos. Ao finalizar a jornada ativa, `DH_INICIO` da atribuída é definido no mesmo instante de conclusão.

## Comments

- Implementação iniciada no branch `feature/taiga-184-queued-assigned-journey`.
- Validação pronta para revisão: suíte completa passou com 460 testes/3.131 assertions; após acrescentar o caso de início próprio bloqueado somente por fila pendente, os testes afetados passaram com 26 testes/168 assertions. `composer quality` passou. Checagem HTTP isolada confirmou criação pendente, promoção ao concluir e promoção ao cancelar; artefatos temporários foram removidos.
