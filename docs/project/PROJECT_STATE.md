# Estado atual — ModeloPHP

## Estado estruturado

<!-- project-state:start -->
current_stage=HD-06
status=READY_FOR_EXECUTION
base_branch=main
work_branch=feat/hd-06-final-validation
last_reviewed_implementation_sha=cec1a596bb77d0af3b7f608e0c6eb3c90cb4b279
manual_validation=NOT_APPLICABLE
<!-- project-state:end -->

- Etapas aprovadas: HD-01, HD-02/03 (PR #2), HD-04/05, incluindo HD-04A.1 e HD-05.1 (PR #3, merge 5cbe8fc3a31c268071f19465c4015f272d3b1d09).
- Evidências finais de implementação: CI 48780149062, PHP 8.2/Composer 2, Linux 159 testes/798 assertions/0 skips; Windows 159 testes/791 assertions/3 skips justificados (nomes com barra invertida literal e FIFO). Mirror 126 arquivos, 31 aplicação/95 vendor, zero divergências. CI push 48780744806 e PR 48780776785 aprovadas no SHA documental 5416859fe4f1d4eab9effad003b58f05bb8f5db8. Aprovação do usuário registrada antes do merge.
- Etapa atual: HD-06 — simulação prática isolada de projeto derivado, revisão do guia de criação e do plano de estudo. O contrato autorizado pelo Host é docs/workflow/tasks/HD-06.json, com base no merge do PR #3; somente documentação do template pode mudar nesta tarefa.
- Repositório configurado como GitHub Template. A simulação usará uma exportação Git da versão mesclada e repositório temporário independente, sem push, sem copiar .git, .env ou artefatos locais, sem modificar outros projetos nem executar operações remotas na HostGator. Banco de teste somente se isolado e comprovadamente autorizado; registrar bloqueios reais.
- Limites: checks objetivos não substituem revisão semântica/homologação; hashes não são assinatura; filesystem confiável; CI não comprova produção HostGator; economia de tokens ainda não medida. Consultar KNOWN_ISSUES.md.

O Host registra o SHA revisado e a aprovação quando houver evidência. O Executor registra implementação e testes, sem declarar aprovação. Não guardar históricos extensos nem tentar registrar o SHA do próprio commit antes de existir.
