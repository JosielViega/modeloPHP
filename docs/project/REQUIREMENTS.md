# Requisitos do ModeloPHP

## Base existente
- PHP 8.2+, Composer, PDO MySQL; estrutura simples sem framework obrigatório.
- Entrada pública, rotas explícitas, validação, sessões, CSRF, escaping, erros e logs.
- Setup local com preservação de .env e reserva persistente de portas; nunca matar processos.
- Mirror de produção com allowlist e vendor sem dependências de desenvolvimento; nenhum upload ou exclusão remota automática.
- Testes, CI e plano de estudo com base no código real.

## Evolução aprovada para implementação
- Host planeja, recomenda esforço/sessão e revisa incrementalmente pelo GitHub; Codex usa contexto delimitado.
- Documentação viva, tarefas e relatórios compactos, critérios verificáveis e aprovação separada da execução.
- Automação visual somente no navegador quando necessária; homologação nativa/desktop manual pelo usuário.
- Deploy deve falhar diante de arquivos relevantes sem classificação, arquivos de produção ausentes ou proibidos. Manter allowlist e proteger dados persistentes.
- Verificações determinísticas e compactas para reduzir investigação repetitiva; regressão proporcional ao risco sem desativar gates de segurança.

As próximas fases técnicas estão em ROADMAP.md; requisitos planejados não são prova de implementação.
