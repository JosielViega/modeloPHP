# Roadmap — evolução Host-Driven

| Etapa | Escopo | Estado inicial |
|---|---|---|
| HD-01 | Governança, contexto mínimo, esforço, documentação viva, tarefas/relatórios, testes, Definition of Done e mapa | APPROVED |
| HD-02 | Deploy Coverage Guard: inventário, classificação, auditoria e bloqueio de omissões | APPROVED |
| HD-03 | Integridade do mirror: verificação independente, inventário/hash, falhas seguras e testes de regressão | APPROVED |
| HD-04A/04A.1 | Validações direcionadas: check:quick, check:changed, cobertura do lint, escala da auditoria e robustez de arquivos/subprocessos | HOST_REVIEW — confirmação técnica, sem aprovação final |
| HD-04B | Documentação e estado técnico: docs:check, project:status | HOST_REVIEW — confirmação técnica, sem aprovação final |
| HD-04C | Critérios automatizáveis de tarefa: task:check, sem alegar validação semântica | HOST_REVIEW — confirmação técnica, sem aprovação final |
| HD-05 | CI Windows/Linux, gates de deploy e política de execução econômica | HOST_REVIEW — confirmação técnica, sem aprovação final |
| HD-05.1 | Confinamento canônico das origens em descoberta, hash e cópia | HOST_REVIEW — confirmação técnica, sem aprovação final |
| HD-06 | Simulação de projeto derivado, atualização do plano de estudo, revisão e publicação | PLANNED — após aprovação e merge de HD-04/05 |

HD-02/03 são prioridade crítica. HD-04 não substitui composer check nem os gates completos exigidos. Novas instruções por módulo só são criadas quando justificadas. Medir economia por amostras, sem telemetria obrigatória.

A implementação de cada etapa deve ser especificada pelo Host contra o SHA atual e revisada antes da próxima. Em projetos derivados, substituir este roadmap por etapas do produto, mantendo pendências do template relevantes de forma explícita.
