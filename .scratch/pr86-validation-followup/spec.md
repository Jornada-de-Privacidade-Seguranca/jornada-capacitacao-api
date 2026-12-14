# Validação dos ajustes de revisão do PR #86

- Taiga: [#190 — Completar as validações dos achados da revisão do PR #86](https://tree.taiga.io/project/jotaf-dashboard/us/190) (ID interno `9785297`)
- Status: ready-for-human

## Escopo

- Corrigir a fixture da jornada cancelada em `UserAccessProfileManagementTest` para representar uma jornada com `DH_FIM` e `DH_CANCELADA_EM` preenchidos e manter a exclusão das jornadas canceladas da contagem.
- Registrar a verificação HTTP real de `GET /api/users/{user}`, `PATCH /api/users/{user}` e `PUT /api/users/{user}/access-profile`, incluindo os efeitos persistidos ou o motivo de uma verificação não ser possível.
