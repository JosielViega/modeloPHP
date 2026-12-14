# Estado atual — ModeloPHP

## Estado estruturado

<!-- project-state:start -->
current_stage=HD-06
status=APPROVED
base_branch=main
last_reviewed_implementation_sha=9b94a2a5fea360041082aeb31392af394b553671
manual_validation=NOT_APPLICABLE
<!-- project-state:end -->

- Etapas aprovadas e mescladas: HD-01, HD-02/03 (PR #2), HD-04/05 incluindo correções (PR #3, merge 5cbe8fc3a31c268071f19465c4015f272d3b1d09).
- HD-06: revisão técnica concluída pelo Host e aprovação final do usuário registrada em 2026-12-14. PR #4 mesclado em main no SHA 09737bfe2a70d016b64dd4e1d7ce77674787e248, após CI push 48788232870 e PR 48788292012 aprovadas no SHA documental b643b82978f4a26ed697d703dc1d7f66f0906a08. Contrato fornecido pelo Host preservado; diff desde a base contém exclusivamente os 12 caminhos documentais autorizados, sem TaskDemo, runtime ou dependências incorporados.
- Evidência independente do template: CI 48787448541 no SHA 9b94a2a5fea360041082aeb31392af394b553671, PHP 8.2/Composer 2, Linux 159 testes/798 assertions/0 skips; Windows 159 testes/791 assertions/3 skips de plataforma. 22 documentos, 70 PHP classificados, 31 arquivos de produção, zero não classificados/conflitos, mirror 126 arquivos e verifier independente sem divergências nos dois sistemas.
- Evidência da simulação local registrada pelo Executor: TaskDemo independente, HTTP/CSRF/PDO/MySQL descartável, 163 testes/810 assertions/3 skips, mirror 131 arquivos (36 aplicação/95 vendor). Falhas controladas de escopo, documentos, classificação, ausência/modificação/excesso de arquivos do mirror e recuperação reportadas. Fixture removida; Host revisou o relatório, não reexecutou a simulação. Consultar docs/HD-06_SIMULATION.md para alcance da evidência.
- Guia de início: docs/PROJECT_DERIVATION.md. A simulação oferece evidência de utilidade operacional; economia de tokens não medida. Sem validação real de criação pelo botão GitHub Template, CI própria do derivado ou produção HostGator. Todas as etapas HD-01 a HD-06 concluídas; main pronta para derivação de novos projetos. Nenhuma tag ou release formal criada. Novas melhorias serão motivadas por necessidades reais dos produtos.

O Host registra o SHA revisado e a aprovação quando houver evidência. O Executor registra implementação e testes, sem declarar aprovação. Não guardar históricos extensos nem tentar registrar o SHA do próprio commit antes de existir.
