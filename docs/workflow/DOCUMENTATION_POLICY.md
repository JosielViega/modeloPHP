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
