# Host-Driven Development

## Papéis

| Papel | Responsabilidade |
|---|---|
| Usuário | Produto, decisões finais, autorização de publicação e homologação manual |
| ChatGPT Host | Pesquisa, investigação pelo GitHub, arquitetura, requisitos, divisão de tarefas, Context Pack, escolha de esforço e revisão incremental |
| Codex Executor | Implementação delimitada, testes, documentação impactada, publicação autorizada e relatório de evidências |
| GitHub | Código, histórico, decisões, tarefas, CI e estado recuperável do projeto |

O Host pode editar documentação de planejamento e aprovação pelo GitHub quando autorizado, sem acionar Codex. Mudanças de implementação e testes locais são destinadas ao Executor. Não existe daemon, serviço de agentes ou acompanhamento automático contínuo; o ciclo avança nas interações com o usuário.

## Ciclo

1. Host confirma repo/branch, lê PROJECT_STATE, ROADMAP, decisões e pontos pertinentes do mapa técnico.
2. Host compara o último commit revisado com HEAD; lê diff, dependências afetadas, testes e CI. Faz investigação ampla somente no início, auditoria autorizada, mudança arquitetural ou quando evidência exige.
3. Host define solução, risco, arquivos, critérios e configurações manuais do Codex; entrega Context Pack e, quando útil, contrato JSON determinístico complementar.
4. Executor verifica base/working tree, lê contexto mínimo, valida o contrato explícito quando fornecido, implementa, executa testes/gates e atualiza os documentos impactados. Publica somente no destino autorizado.
5. Host confere SHA, diff e evidências reais no GitHub; não trata relatório como prova suficiente. Se houver falha, emite prompt de correção focalizado.
6. Usuário realiza testes manuais necessários. Host registra resultado e aprovação técnica; o usuário decide avanço e produto.

## Estados e evidências

Fluxo normal: PLANNED → READY_FOR_EXECUTION → IN_PROGRESS → IMPLEMENTED → AUTOMATED_TESTS_PASSED → PUBLISHED → HOST_REVIEW → MANUAL_VALIDATION (quando necessária) → APPROVED.

Estados alternativos: BLOCKED, CORRECTION_REQUIRED, MANUAL_TEST_FAILED. Registre etapas realmente atingidas; publicação pode ocorrer com CI pendente e não equivale à aprovação. Alterações exclusivamente documentais podem marcar testes de runtime como não aplicáveis com motivo.

PROJECT_STATE é o resumo atual, não diário de atividades. ROADMAP guarda etapas. Registre SHA exato revisado/ aprovado, branch, critérios e pendências. O SHA do próprio commit não deve ser escrito nele antes de existir; use a referência do commit de implementação anterior ou PR verificável. Se aprovação for commit posterior de documentação, diferencie SHA de implementação e SHA de registro.

`task:check` confirma fatos objetivos do contrato local, não qualidade semântica, suficiência dos testes, CI, homologação manual ou aprovação final. Validações opcionais não solicitadas permanecem `NOT RUN`.

## Economia

O Host recomenda esforço e sessão conforme CONTEXT_POLICY. Não repita análise ou testes sem motivo; use comandos determinísticos e saídas curtas quando disponíveis. Acompanhe amostras de tarefas aprovadas na primeira execução, correções, escalonamentos, esforço, regressões e omissões no deploy. Consumo efetivo só é informado se medido pelo usuário/painel; não invente estimativas de tokens ou economia.
