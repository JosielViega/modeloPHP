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

## Contrato determinístico opcional

O Context Pack humano pode indicar um JSON versionado e explícito para `composer task:check -- --task=<caminho>`. O comando não procura contratos automaticamente. Schema 1:

- obrigatórios: `schema_version` (inteiro `1`), `task_id`, `branch`, `base_commit` como SHA completo e `allowed_paths`;
- opcionais: `required_changes`, `required_files`, `required_production_files` e `checks`;
- `checks` aceita somente booleanos `documentation`, `deploy_audit` e `deploy_verify`;
- regra terminada em `/` autoriza descendentes por segmento; regra de arquivo autoriza somente o caminho exato;
- requisitos obrigatórios devem estar dentro de `allowed_paths`; `required_production_files` exige `deploy_audit=true`.

O contrato não aceita comandos, scripts ou URLs executáveis. Sua criação/alteração também precisa estar autorizada pelo próprio escopo e revisada pelo Host. O Executor não amplia regras sem autorização. `task:check` não prova que o contrato recebido corresponde à autorização original e não é um sandbox de segurança. Consulte [HD-04C.json](tasks/HD-04C.json) como exemplo real reutilizável, substituindo identidade, branch, base e caminhos no projeto derivado.
