# Política de testes

- Durante implementação, rodar testes focados. No fechamento, rodar regressão, lint, build e deploy proporcionais ao risco e às regras vigentes; não reduzir gates críticos para economizar uso.
- `composer check:changed` valida diff/whitespace e PHP alterado; `composer check:quick` acrescenta Composer validate e deploy:audit. Ambos são atalhos de implementação, não inferem testes afetados e não substituem `composer check` no fechamento.
- Arquivos ignorados pelo Git ficam fora de `check:changed`. A cobertura completa do PHP usa as classificações production/development, e `deploy:audit` permanece responsável pelo filesystem relevante.
- `composer docs:check` integra o gate completo e valida estrutura documental, não semântica. `project:status` é consulta e não entra em gates automáticos; sua auditoria opcional evita repetir `deploy:audit` quando o resumo básico basta.
- Testes unitários, integração, contratos, HTTP/API, banco isolado, JS, builds e testes de código nativo são permitidos.
- Automação visual somente dentro de navegador quando necessária ao critério de aceitação. Playwright/Selenium são opções se o projeto já oferecer suporte ou se autorizado; não adicionar dependência automaticamente.
- Proibidos controle remoto de desktop, automação do mouse/teclado do sistema, interação com aplicativos nativos e capturas de desktop. Não contornar por outro mecanismo.
- Para UX, dispositivos, aplicações nativas e ambiente externo sem teste seguro automatizado, o usuário homologa manualmente.
- Preferir fixtures descartáveis, não usar credenciais/dados reais ou alterar produção. Não matar processos de terceiros.
- CI complementa os testes locais; não declarar CI aprovada até verificar resultado do SHA correto. Falhas, testes omitidos e motivos devem aparecer no relatório.
- A matriz mínima do template cobre Windows e Linux com PHP 8.2. `deploy:hostgator` concentra os gates completos e deve rodar uma vez por ambiente; `deploy:verify` é repetido deliberadamente como prova independente. Entry points leves podem ser exercitados sem duplicar suíte ou auditoria.
- Skips devem ser específicos da limitação da plataforma. Nomes com barra invertida literal e FIFO são exemplos não representáveis no Windows; testes de junction/reparse point devem executar quando a plataforma oferecer a fixture.
- Saída curta em sucesso, detalhes úteis em falha, exit code preservado. Logs completos sanitizados podem ficar em local ignorado pelo Git.

## Ficha de homologação manual

**Cenário:**  
**Pré-condições:** ambiente, conta de teste, versão e dispositivos.  
**Passos numerados:** ações reproduzíveis pelo usuário.  
**Resultado esperado:** critérios observáveis.  
**Evidências:** o que registrar se houver falha, sem segredos.  
**Status:** AGUARDANDO / APROVADO PELO USUÁRIO / REPROVADO PELO USUÁRIO.

Aprovação manual não pode ser inferida de testes unitários ou builds.
