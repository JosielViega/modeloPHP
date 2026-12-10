# Política de contexto e esforço

O Host prepara o contexto; o Executor resolve detalhes técnicos necessários sem replanejar o produto.

## Contexto mínimo
- Incluir SHA-base, branch, problema, solução, contratos, caminhos de leitura, edição/criação, exclusões, testes e parada.
- Ler AGENTS.md e somente instruções locais aplicáveis. CODEBASE_MAP é índice sob demanda, não uma ordem de leitura completa.
- Consultar trechos de dependências e testes diretamente relacionados; buscar símbolos específicos, não despejar todo o repositório no contexto.
- Excluir de leitura ampla dependências, arquivos gerados, caches, logs, binários, mídias e .git. Ferramentas determinísticas podem inventariar caminhos/metadados sem carregar conteúdo na IA.
- Se precisar expandir o escopo, documentar o motivo e os arquivos; bloquear se a decisão necessária exceder a autorização.
- Host usa diff incremental como regra e revisão global quando justificada.
- `composer project:status` pode fornecer um resumo local compacto; use `--audit` apenas quando a cobertura de deploy for necessária. A saída auxilia o contexto, mas não substitui diff, testes, CI ou revisão do Host.
- Um contrato JSON pode complementar o Context Pack com branch, SHA-base, escopo e critérios objetivos. O Host deve indicar seu caminho explicitamente; não usar descoberta automática nem transformar o contrato em linguagem de comandos.
- O contrato versionado representa o escopo fornecido e revisado pelo Host. O Executor não amplia regras sem autorização. A validação confirma o conteúdo do contrato recebido, não sua correspondência com a autorização original, e não constitui sandbox de segurança.

## Configuração manual do Codex (fora do prompt)
Antes de cada tarefa, indicar executor, modelo disponível, esforço, velocidade, sessão nova/existente, risco, exploração, testes e justificativa. Não fixar nomes de modelos que podem mudar; usar o menu real do usuário e o menor modelo/esforço adequado. Velocidade padrão salvo necessidade autorizada.

| Esforço | Uso típico |
|---|---|
| Leve | documentação, ajustes visuais simples e correções mecânicas |
| Médio | implementação delimitada, CRUD, migrations simples e testes |
| Alto | segurança, concorrência, pagamentos, integrações críticas e diagnóstico difícil |
| Extra alto | casos excepcionais nos quais alternativas mais econômicas não bastam |

A classificação não é garantia de consumo. Usar esforço maior se risco/complexidade justificarem; retornar ao Host antes de ciclos improdutivos. Duas abordagens substancialmente diferentes sem progresso acionam BLOCKED com evidências, não uma contagem rígida de pequenas correções.

Sessão nova para etapa independente ou contexto acumulado irrelevante; existente para correção imediata com contexto útil. O Host recomenda, o usuário seleciona manualmente.
