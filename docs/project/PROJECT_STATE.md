# Estado atual — ModeloPHP

## Estado estruturado

<!-- project-state:start -->
current_stage=HD-06
status=HOST_REVIEW
base_branch=main
work_branch=feat/hd-06-final-validation
last_reviewed_implementation_sha=9b94a2a5fea360041082aeb31392af394b553671
manual_validation=NOT_APPLICABLE
<!-- project-state:end -->

- Etapas aprovadas e mescladas: HD-01, HD-02/03 (PR #2), HD-04/05 incluindo correções (PR #3, merge 5cbe8fc3a31c268071f19465c4015f272d3b1d09).
- HD-06: revisão técnica concluída pelo Host, aguardando aprovação final do usuário e merge. Contrato fornecido pelo Host preservado; diff desde a base contém exclusivamente os 12 caminhos documentais autorizados, sem TaskDemo, runtime ou dependências incorporados.
- Evidência independente do template: CI 48787448541 no SHA 9b94a2a5fea360041082aeb31392af394b553671, PHP 8.2/Composer 2, Linux 159 testes/798 assertions/0 skips; Windows 159 testes/791 assertions/3 skips de plataforma. 22 documentos, 70 PHP classificados, 31 arquivos de produção, zero não classificados/conflitos, mirror 126 arquivos e verifier independente sem divergências nos dois sistemas.
- Evidência da simulação local registrada pelo Executor: TaskDemo independente, HTTP/CSRF/PDO/MySQL descartável, 163 testes/810 assertions/3 skips, mirror 131 arquivos (36 aplicação/95 vendor). Falhas controladas de escopo, documentos, classificação, ausência/modificação/excesso de arquivos do mirror e recuperação reportadas. Fixture removida; Host revisou o relatório, não reexecutou a simulação. Consultar docs/HD-06_SIMULATION.md para alcance da evidência.
- Guia de início: docs/PROJECT_DERIVATION.md. A simulação oferece evidência de utilidade operacional; economia de tokens não medida. Sem validação real de criação pelo botão GitHub Template, CI própria do derivado ou produção HostGator. Nenhum merge da HD-06 nem release realizado.

O Host registra o SHA revisado e a aprovação quando houver evidência. O Executor registra implementação e testes, sem declarar aprovação. Não guardar históricos extensos nem tentar registrar o SHA do próprio commit antes de existir.
