# Context Pack — modelo de tarefa

O Host fornece a configuração manual fora do prompt: modelo disponível, esforço (Leve/Médio/Alto/Extra alto), velocidade, sessão, risco, justificativa e indicação de testes de navegador/homologação.

## Prompt de execução

- ID / objetivo e contexto específico:
- Repositório / branch / SHA-base:
- Destino de commit e push (se autorizado):
- Solução/contratos aprovados:
- Arquivos obrigatórios de leitura:
- Dependências que podem ser consultadas:
- Arquivos permitidos para edição:
- Arquivos permitidos para criação:
- Fora do escopo:
- Critérios de aceitação verificáveis:
- Testes focados e gates finais (comandos existentes):
- Classificação de arquivos de produção e verificação do mirror:
- Documentos a atualizar:
- Homologação manual necessária:
- Condições de parada ou bloqueio:
- Relatório: usar EXECUTION_REPORT_TEMPLATE.md.

Não repetir regras permanentes de AGENTS.md. Não mencionar comandos planejados como se existissem. Se o SHA ou contratos não corresponderem ao projeto real, reportar divergência sem refatorar.
