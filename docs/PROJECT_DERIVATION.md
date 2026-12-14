# Derivando um projeto do ModeloPHP

Este roteiro transforma o template em um repositório de produto independente. A derivação deve trocar identidade, estado e escopo antes da primeira funcionalidade; o histórico operacional do template é referência técnica, não estado do novo produto.

## 1. Criar uma origem independente

No [repositório ModeloPHP](https://github.com/JosielViega/modeloPHP), escolha **Use this template → Create a new repository**, defina proprietário, nome e visibilidade e crie o novo repositório. Clone o endereço do novo repositório (não o do template), por exemplo `git clone https://github.com/SEU-USUARIO/SEU-PROJETO.git`, entre na pasta criada e confira o `origin` antes do primeiro push. Para uma simulação local reproduzível, exporte um SHA aprovado com `git archive`, extraia em uma pasta vazia e execute `git init`; não copie `.git`, `.env`, `vendor/`, mirror, logs, cache, uploads ou dados persistentes.

```bash
git remote -v
git status --short
```

O repositório derivado não deve apontar para `JosielViega/modeloPHP` como destino de publicação. Se a derivação for apenas um ensaio, não configure remoto.

## 2. Trocar a identidade antes do baseline

Revise, no mínimo:

- nome e descrição em `composer.json`;
- `APP_NAME`, `SESSION_NAME`, URL e porta em `.env.example`;
- nome visível no layout e na página inicial;
- README, PROJECT, REQUIREMENTS, ROADMAP, PROJECT_STATE, DECISIONS e KNOWN_ISSUES;
- plano de estudo, mapa técnico e changelog.

Remova fatos, branches, SHAs, aprovações e etapas que pertencem ao template. Preserve as políticas de workflow apenas enquanto forem adequadas ao produto. Revise também referências ao template nos contratos históricos em `docs/workflow/tasks/`: arquive-os como referência claramente histórica ou remova-os do derivado, sem tratá-los como tarefas ativas. Valide o lockfile com `composer validate --strict`; atualize-o conscientemente se necessário, evitando atualizar dependências sem motivo.

## 3. Isolar ambiente e porta

Requisitos: Git, PHP 8.2+ com PDO e pdo_mysql, Composer 2 e MySQL/MariaDB quando o produto precisar de banco. Verifique as versões e extensões locais. Em projetos reais, use o registro normal de portas do usuário para evitar conflitos entre projetos. Somente em ensaios descartáveis, defina `MODELOPHP_PORT_REGISTRY` para um arquivo temporário exclusivo antes do setup (veja [desenvolvimento local](LOCAL_DEVELOPMENT.md)); restaure a variável anterior ao terminar.

```bash
composer install
composer setup
composer port:status
composer project:status
composer docs:check
```

O `.env` é local e ignorado. Configure `APP_NAME`, `SESSION_NAME` próprios e preserve a porta reservada pelo setup. Quando usar banco, crie uma base exclusiva e configure `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` apenas no ambiente local. Com a identidade do banco confirmada, rode `composer migrate` se houver migrations. Inicie com `composer serve` e acesse a URL informada; confira a home e `/health`. Banco, credenciais, containers, volumes e dados devem ser próprios do derivado. Nunca reutilize banco de produção ou mate processos de outro projeto.

## 4. Criar o baseline e a primeira tarefa

Depois que identidade, setup e documentação passarem, faça um commit-base na branch principal. Crie uma branch de trabalho e um contrato JSON próprio, com branch, SHA-base, caminhos permitidos, mudanças/arquivos obrigatórios e checks objetivos. Não reutilize o contrato ou o SHA operacional do template.

Para uma funcionalidade com dados, mantenha responsabilidades explícitas: rota e Controller coordenam HTTP; Validator/CSRF protegem entrada; Repository contém SQL; View escapa saída; migration versionada cria schema. Use prepared statements, validação no servidor e Post/Redirect/Get.

O usuário decide produto e aprova. O ChatGPT Host planeja, fornece o Context Pack (base, escopo, critérios, testes, parada) e, quando útil, o contrato autorizado; recomenda esforço e sessão conforme [CONTEXT_POLICY.md](workflow/CONTEXT_POLICY.md). O Codex implementa e testa dentro desse escopo e publica somente a branch autorizada. O GitHub mantém código, CI e documentação; o Host revisa o SHA/diff e o usuário realiza homologação manual quando necessária, antes da aprovação. Consulte [DEVELOPMENT_WORKFLOW.md](workflow/DEVELOPMENT_WORKFLOW.md) e [TASK_TEMPLATE.md](workflow/TASK_TEMPLATE.md).

Durante a implementação, use `composer project:status`, `composer check:changed`, testes focados e `composer check:quick` conforme a tarefa. No fechamento, execute o contrato explícito (`composer task:check -- --task=docs/workflow/tasks/ID.json`) e os gates definidos pelo Host. Se o contrato exigir deploy_verify, gere o mirror antes de verificá-lo. O PASS objetivo não substitui a revisão semântica.

## 5. Classificar produção conscientemente

Ao criar runtime, migration, asset ou script operacional, rode `composer deploy:audit`. Scripts em `bin/` são classificados por arquivo exato: não inclua `bin/` inteiro. Um script necessário em produção entra em `include` e, quando sua ausência deve bloquear o pacote, também em `required_production`.

```bash
composer deploy:audit
composer deploy:hostgator
composer deploy:verify
```

Confira no mirror os arquivos da feature, migrations, scripts e dependências de produção. Confirme também a ausência de `.env`, testes, documentação, logs, cache, uploads e configurações mantidas pelo servidor.

Antes de copiar manualmente o mirror, confirme `deploy:verify` e revise `build-info.json`. Configure Document Root em `public/` sempre que possível, mantenha código privado fora da área pública, preserve `.env`, `.htaccess`, `.user.ini`, `php.ini`, uploads, logs, caches, certificados e demais arquivos gerenciados pelo servidor. Migrations e remoção de código antigo são operações separadas, com backup e revisão; o mirror não autoriza exclusões remotas. Siga o [guia HostGator/cPanel](../deploy/hostgator/README.md). Hashes verificam integridade operacional, não assinatura de autenticidade; a CI não homologa produção.

## 6. Provar falhas seguras

Em fixture descartável, verifique ao menos:

- arquivo fora do escopo reprova `task:check` e informa o caminho;
- documento obrigatório ausente reprova `docs:check`;
- arquivo obrigatório ausente, arquivo de produção modificado e arquivo inesperado reprovam `deploy:verify` separadamente;
- o verifier não recompõe, corrige ou remove a divergência;
- um rebuild explícito recupera o mirror.

Restaure cada fixture após o cenário. Não faça esses testes em produção.

## 7. Fechamento

Execute testes focados durante a mudança e os gates definidos no contrato. Publique apenas a branch autorizada do projeto real. CI Windows/Linux, revisão do Host e homologação do usuário continuam distintas. O mirror local não faz upload, exclusão remota ou migration no servidor.

Use [HD-06_SIMULATION.md](HD-06_SIMULATION.md) como exemplo de evidências de uma derivação completa.

## Checklist de início do próximo produto

- [ ] Criar e clonar o repositório derivado; conferir origin.
- [ ] Personalizar identidade, documentos, estado e escopo; tratar contratos históricos.
- [ ] Instalar dependências, executar setup e conferir porta e .env.
- [ ] Configurar banco exclusivo quando aplicável; iniciar e verificar home/health.
- [ ] Validar documentação e gate completo do baseline; publicar baseline autorizado.
- [ ] Definir primeira tarefa com Host, branch, SHA-base, contrato e testes.
- [ ] Implementar, validar, atualizar documentos, publicar e revisar CI/diff.
- [ ] Homologar quando necessário e aprovar; gerar/verificar mirror antes de eventual deploy manual.
