# Roadmap — evolução Host-Driven

| Etapa | Escopo | Estado inicial |
|---|---|---|
| HD-01 | Governança, contexto mínimo, esforço, documentação viva, tarefas/relatórios, testes, Definition of Done e mapa | APPROVED |
| HD-02 | Deploy Coverage Guard: inventário, classificação, auditoria e bloqueio de omissões | CORRECTION_IMPLEMENTED/PUBLISHED — HD-02.1 aguardando revisão do Host |
| HD-03 | Integridade do mirror: verificação independente, inventário/hash, falhas seguras e testes de regressão | CORRECTION_IMPLEMENTED — HD-03.1 aguardando revisão do Host |
| HD-04 | Validações determinísticas compactas: check:quick, check:changed, docs:check, project:status, task:check; sem alegar validação semântica automática | PLANNED |
| HD-05 | CI Windows/Linux, gates de deploy e política de execução econômica | PLANNED |
| HD-06 | Simulação de projeto derivado, atualização do plano de estudo, revisão e publicação | PLANNED |

HD-02/03 são prioridade crítica. HD-04 não substitui composer check nem os gates completos exigidos. Novas instruções por módulo só são criadas quando justificadas. Medir economia por amostras, sem telemetria obrigatória.

A implementação de cada etapa deve ser especificada pelo Host contra o SHA atual e revisada antes da próxima. Em projetos derivados, substituir este roadmap por etapas do produto, mantendo pendências do template relevantes de forma explícita.
