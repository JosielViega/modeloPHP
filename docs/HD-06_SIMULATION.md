# HD-06 — Simulação de projeto derivado

## Escopo e isolamento

A simulação exportou o SHA integrado `5cbe8fc3a31c268071f19465c4015f272d3b1d09` por `git archive` para uma pasta exclusiva, iniciou um Git novo e confirmou ausência de remoto. Não foram copiados `.git`, `.env`, `vendor/`, mirror ou dados persistentes. O registro de portas usou arquivo exclusivo; o banco foi um container MySQL 8.4 temporário, sem volume, nomeado apenas para a simulação.

Identidade adotada: **TaskDemo**, pacote `simulation/task-demo`. O baseline independente foi `a592db7f75f3769881a38c4a7504c5bfe8c89560`; a tarefa foi executada na branch `feat/demo-01-tasks`, com contrato `DEMO-01.json`, e encerrada localmente no commit `dd27d57a567db29d23f2e79b4f2ca077e41f9eb7`. Nenhum remoto foi configurado e nenhum push foi feito.

## Funcionalidade DEMO-01

O derivado implementou listagem e criação de tarefas com:

- `TaskController`, `TaskRepository` e view própria;
- título obrigatório, `string` e máximo de 120 caracteres;
- POST protegido por CSRF e Post/Redirect/Get;
- prepared statement PDO e migration versionada da tabela `tasks`;
- escape HTML dos títulos persistidos;
- script operacional `bin/task-summary.php`.

O fluxo HTTP real GET → token CSRF → POST → redirect → GET passou contra o MySQL descartável. Um título contendo HTML foi persistido e apresentado escapado; o resumo confirmou uma tarefa. O container e os dados foram removidos no encerramento.

## Evidências positivas

Ambiente local da simulação: PHP 8.5.6, Composer 2.10.3 e MySQL 8.4 descartável. O requisito do projeto e a CI do template continuam PHP 8.2+ e Composer 2.

| Verificação | Resultado |
|---|---|
| Testes focados da feature | 4 testes, 16 assertions |
| Regressões focadas do deploy | 50 testes, 159 assertions, 3 skips de filesystem no Windows |
| Gate completo final do derivado | 163 testes, 810 assertions, 3 skips de filesystem no Windows |
| `docs:check` | PASS, 22 documentos |
| `task:check DEMO-01` | PASS, branch/base/escopo/requisitos/checks |
| Auditoria de deploy | PASS, 36 arquivos de aplicação, zero não classificados/conflitos |
| Mirror e verifier | PASS, 131 arquivos: 36 aplicação e 95 vendor; zero divergências |

O mirror continha controller, repository, view, migration, `bin/task-summary.php` e dependências de produção. `.env`, testes, docs, logs e cache permaneceram excluídos.

## Evidências negativas controladas

- O script operacional novo, antes da classificação, reprovou `deploy:audit` com código 1 e `bin/task-summary.php`; a classificação exata e `required_production` restauraram o PASS.
- `out-of-scope.txt` reprovou o contrato com código 1 e caminho explícito; após remoção, o contrato passou.
- A remoção de `docs/project/PROJECT.md` reprovou `docs:check` com código 1 e caminho explícito; após restauração, passou.
- Remover `bin/task-summary.php` do mirror, modificar `public/index.php` e adicionar `unexpected.txt` produziram, separadamente, `Missing`, `Modified` e `Unexpected`, sempre com código 1 e caminho correto.
- Em cada divergência, o hash de `build-info.json` permaneceu igual e o estado defeituoso permaneceu presente após o verifier, comprovando leitura sem reparo. Um rebuild explicitamente solicitado recuperou o pacote e o verifier voltou a PASS.

## Limitações

A simulação não publicou o derivado, não executou CI própria, não acessou HostGator e não homologa produção. Os skips decorreram de links/FIFO indisponíveis no Windows da execução elevada e já possuem cobertura condicionada no template. O teste prova o fluxo local sobre o SHA indicado; não concede aprovação técnica nem substitui revisão do Host.
