# Mapa técnico compacto

Use para localizar módulos. Consulte somente as linhas pertinentes à tarefa.

| Módulo | Pontos de entrada / implementação | Testes / referência |
|---|---|---|
| HTTP | public/index.php, bootstrap/app.php, routes/web.php, app/Core/{Router,Request,Response}.php | tests/RouterTest.php |
| Páginas | app/Controllers/{HomeController,HealthController}.php, app/Core/View.php, resources/views/, public/assets/ | docs/ARCHITECTURE.md |
| Segurança | app/Core/{Session,Csrf,ErrorHandler,Logger}.php, app/Validation/Validator.php, app/Helpers/functions.php | tests/{Csrf,Validator,Helpers}Test.php, docs/SECURITY.md |
| Configuração e banco | .env.example, config/{app,database}.php, app/Core/Database.php, bin/migrate.php, database/migrations/ | docs/ARCHITECTURE.md |
| Desenvolvimento local | bin/{setup,serve,server-router,port-status,port-release}.php, bin/lib/{Port,PortRegistry,ProjectSetup}.php | tests/{Port,PortRegistry,ProjectSetup}Test.php, docs/LOCAL_DEVELOPMENT.md |
| Deploy | bin/{deploy-audit,invalidate-hostgator-package,build-hostgator-mirror,verify-hostgator-mirror}.php, bin/lib/{DeployCoverageGuard,HostgatorPackagePaths,HostgatorMirrorBuilder,HostgatorMirrorVerifier}.php, deploy/hostgator/config/deploy.php | tests/{DeployCoverageGuard,HostgatorDeployManifest,HostgatorMirrorBuilder,HostgatorMirrorVerifier}Test.php, deploy/hostgator/README.md |
| Qualidade, estado e tarefa | composer.json, bin/{lint,check-changed,docs-check,project-status,task-check}.php, bin/lib/{ChangedFiles,PhpLinter,Subprocess,DocumentationGuard,ProjectStatus,TaskContract,TaskChecker}.php, phpunit.xml, .github/workflows/ci.yml | tests/{ChangedFiles,PhpLinter,Subprocess,DocumentationGuard,ProjectStatus,TaskContract,TaskChecker,HostgatorDeployManifest}Test.php |
| Estudo | docs/PLANO_DE_ESTUDO_E_REVISAO.md | roteiro de aprendizagem e revisão |
| Derivação | docs/PROJECT_DERIVATION.md, docs/HD-06_SIMULATION.md | checklist reutilizável e evidências da simulação |

Chaves entre chaves na tabela são abreviações de caminhos individuais. Não há repositórios/serviços de domínio concretos no template. Atualizar este mapa quando pontos de entrada mudarem; não listar todos os métodos.
