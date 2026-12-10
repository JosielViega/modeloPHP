# Política de documentação viva

O Executor atualiza documentos afetados no mesmo conjunto de mudanças, não todos os documentos por rotina. O Host revisa coerência e pode registrar decisões/ aprovações diretamente pelo GitHub.

| Impacto | Documento responsável |
|---|---|
| Visão e escopo do produto | project/PROJECT.md |
| Requisitos e critérios | project/REQUIREMENTS.md |
| Etapas e dependências | project/ROADMAP.md |
| Estado factual, revisão e pendências atuais | project/PROJECT_STATE.md |
| Pontos de entrada, módulos, testes | project/CODEBASE_MAP.md |
| Decisões aprovadas e justificativas | project/DECISIONS.md |
| Limitações e problemas comprovados | project/KNOWN_ISSUES.md |
| Arquitetura | ARCHITECTURE.md |
| Segurança, autenticação e dados | SECURITY.md |
| Ambiente local e comandos | LOCAL_DEVELOPMENT.md e README.md conforme necessário |
| Deploy, cron, artefatos e operação | deploy/hostgator/README.md e manifesto |
| Mudança conceitual de arquitetura, banco, fluxos, CI, integração ou deploy | PLANO_DE_ESTUDO_E_REVISAO.md |
| Alterações relevantes para versões | CHANGELOG.md |

Criar documentação específica de banco, API, rotas ou integrações somente quando o projeto tiver tais componentes e houver benefício. Adicionar links ao mapa em vez de duplicar informação.

Registrar requisitos pretendidos separadamente de funcionalidades comprovadas. Não afirmar existência de classes, rotas, testes ou comandos ainda não implementados. Não transformar plano de estudo em changelog. Não salvar secrets, dados pessoais reais ou logs sensíveis.

PROJECT_STATE permanece curto e é atualizado ao concluir tarefa relevante. ROADMAP guarda etapas, Git guarda histórico. O relatório lista documentos afetados ou justifica ausência de impacto; revisão do Host verifica conteúdo, não apenas presença de arquivos.

## Estado estruturado e verificação

PROJECT_STATE preserva o resumo humano e inclui um único bloco delimitado por `<!-- project-state:start -->` e `<!-- project-state:end -->`, com pares `campo=valor`. Campos obrigatórios: `current_stage`, `status`, `base_branch` e `manual_validation`. `work_branch` e `last_reviewed_implementation_sha` são opcionais quando não aplicáveis ou ainda indisponíveis. Estados seguem a metodologia Host-Driven; `manual_validation` aceita `PENDING`, `NOT_APPLICABLE`, `APPROVED_BY_USER` ou `FAILED`. Não registrar o SHA do próprio commit antes de ele existir.

`composer docs:check` valida existência, arquivo regular não vazio, confinamento e consistência sintática desses campos. Ele não interpreta linguagem natural nem prova coerência semântica. `composer project:status` reutiliza o mesmo estado para consulta somente leitura e não marca etapas como aprovadas. Projetos derivados mantêm identidade, roadmap e estado próprios, sem herdar fatos do template.

Contratos de tarefa ficam em `docs/workflow/tasks/` quando forem úteis e versionados. Eles complementam, mas não duplicam todo o Context Pack; cada contrato ativo deve autorizar o próprio caminho se for alterado na tarefa. Exemplos derivados precisam trocar branch, SHA e escopo, sem herdar o estado operacional do template.
