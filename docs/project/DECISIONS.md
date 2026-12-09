# Decisões de arquitetura

## HD-ADR-001 — Host-Driven sem orquestrador próprio
Decisão aprovada pelo usuário: ChatGPT clássico dirige e revisa pelo GitHub; Codex implementa e testa; usuário homologa. Usar Markdown, GitHub e PHP/Composer, sem serviço de agentes ou banco de tarefas. Motivo: reduzir trabalho duplicado e consumo do Codex.

## HD-ADR-002 — Contexto delimitado e esforço manual
Host recomenda menor esforço adequado, modelo disponível, velocidade e sessão antes de cada prompt. Executor consulta apenas arquivos relevantes e escalona bloqueios. Motivo: reduzir varreduras e ciclos improdutivos sem sacrificar segurança.

## HD-ADR-003 — Testes sem controle de desktop
Automação visual restrita ao navegador quando necessária. Testes de código e builds permitidos. Interface nativa, dispositivos e homologação real pelo usuário com passos reproduzíveis.

## HD-ADR-004 — Deploy fail-closed
Preservar allowlist e acrescentar classificação obrigatória, verificação de completude e integridade. Não resolver omissões copiando todos os arquivos. Implementação pendente (HD-02/03).

## HD-ADR-005 — Documentação por responsabilidade
Estado, mapa, requisitos, decisões e políticas separados; leitura sob demanda. Host pode realizar alterações puramente documentais quando autorizado. Evitar duplicação e arquivos de instrução gigantes. A estrutura será avaliada na simulação de projeto derivado.
