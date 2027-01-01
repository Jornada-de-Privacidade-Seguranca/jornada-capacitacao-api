# Recuperação de conta com códigos offline

## Códigos de recuperação

Uma pessoa autenticada pode gerar ou regenerar um conjunto de dez códigos após confirmar a senha atual. Cada código contém 128 bits aleatórios, é mostrado somente na resposta de emissão e não pode ser consultado novamente. A regeneração invalida o conjunto anterior. O servidor persiste apenas hashes.

Os códigos devem ser guardados offline em local seguro. O uso de um código altera a senha, invalida os demais códigos e incrementa a versão de sessão da conta. Todas as sessões autenticadas com uma versão anterior são rejeitadas na próxima requisição protegida. A pessoa precisa entrar novamente com a nova senha; a recuperação não cria uma sessão.

Tentativas de recuperação são limitadas por IP e conta. E-mail desconhecido, conta inativa, código inválido e código já utilizado têm a mesma resposta. O primeiro login após recuperação retorna um aviso interno para a pessoa gerar e guardar um novo conjunto de códigos.

## Perda dos códigos e recuperação manual

Se a pessoa perder a senha e todos os códigos offline, não há recuperação self-service. Até que exista um fluxo administrativo implementado e auditável, a equipe não deve alterar a senha nem emitir acesso por solicitação apenas pelo e-mail informado.

Um futuro procedimento manual deve exigir:

1. Um chamado com identificador da conta e motivo, sem senha ou código de recuperação.
2. Verificação da identidade em uma fonte oficial independente da solicitação, mantida pela organização responsável pela conta.
3. Aprovação de duas pessoas autorizadas, com a evidência da verificação e as identidades das aprovadoras registradas no chamado.
4. Registro auditável de quem executou a ação, quando, qual conta foi afetada e quais sessões foram invalidadas. Nunca registrar senha ou código.
5. Entrega de acesso somente por um canal previamente validado e emissão de novos códigos após novo login e reautenticação.

O sistema não oferece atualmente um endpoint administrativo de recuperação; a lista acima define as salvaguardas obrigatórias antes de qualquer ferramenta desse tipo ser criada.

## Limite de garantia

Um código offline é um único método de recuperação. Esse fluxo não deve ser anunciado como equivalente a NIST AAL2: esse nível exige dois fatores distintos e uma opção resistente a phishing. O NIST recomenda códigos salvos offline com pelo menos 64 bits de entropia, armazenados em hash e sujeitos a limitação de tentativas; esta implementação usa 128 bits por código.

Referências: [NIST SP 800-63B-4, seção 4.2](https://pages.nist.gov/800-63-4/sp800-63b.html#sec4) e [OWASP Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).
