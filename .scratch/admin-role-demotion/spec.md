# Proteção do perfil de administrador

- Taiga: [#182 - Impedir rebaixamento indireto de administradores](https://tree.taiga.io/project/jotaf-dashboard/us/182)
- Status: ready-for-human

## Escopo

- Impedir que o perfil de uma conta administradora seja rebaixado por alteração direta ou por etapas na API de gestão de perfis.
- Manter permitidas as alterações de perfil para contas que não são administradoras.
- Preservar a regra que impede remover o último administrador ativo.
- Documentar a resposta de conflito no OpenAPI e cobrir os casos por testes de API.
