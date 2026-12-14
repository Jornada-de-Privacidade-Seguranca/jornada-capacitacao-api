# Redefinição de senha

Taiga: [#180 — Implementar suporte à redefinição de senha](https://tree.taiga.io/project/jotaf-dashboard/us/180) (ID interno: 9782857)
Status: ready-for-human

## Objetivo

Permitir que o titular solicite um link e redefina a senha usando um token temporário, único e de uso único.

## Critérios de aceite

- O titular consegue solicitar redefinição e definir uma nova senha com token.
- A API valida expiração e uso único antes de alterar a senha.
- Testes cobrem solicitação, token inválido/expirado, consumo único e atualização da senha.
- O contrato necessário para a interface fica documentado.

## Notas

- O fluxo de convite existente e a tabela compartilhada `password_reset_tokens` devem continuar funcionando.
- Nenhum token ou senha deve aparecer em logs ou respostas.
