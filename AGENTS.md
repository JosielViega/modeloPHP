# Instruções permanentes de execução

Este repositório usa Host-Driven Development. O usuário é dono do produto e aprova decisões e homologações. O ChatGPT Host investiga, planeja, especifica e revisa pelo GitHub. O Codex executa tarefas delimitadas, cria/executa testes e atualiza os documentos afetados.

## Antes de executar
- Leia este arquivo e o Context Pack da tarefa. Consulte apenas instruções locais aplicáveis e documentos/arquivos indicados.
- Confira repositório, branch, HEAD e alterações locais com comandos Git direcionados. Não sobrescreva trabalho alheio. Se o commit-base divergir, avalie apenas o impacto na tarefa; bloqueie se incompatível.
- Não faça inventário global, leia todos os documentos, percorra todo o histórico ou reprojete a arquitetura por padrão.
- Buscas direcionadas por símbolo, rotas e dependências diretas são permitidas. Expanda apenas com justificativa técnica. Não leia recursivamente vendor, node_modules, .git, mirror, caches, logs, binários ou mídia.
- Se falta uma decisão de produto, arquitetura ou segurança, reporte ao Host; não improvise uma decisão irreversível.

## Implementação
- Respeite objetivo, arquivos permitidos, contratos, critérios de aceitação e exclusões do Context Pack.
- Mantenha PHP/Composer, MySQL, JS/HTML/CSS e compatibilidade com hospedagem compartilhada como padrão do modelo; projetos derivados podem registrar exceções aprovadas.
- Não introduza dependências, migrações destrutivas, mudanças de arquitetura, refatorações amplas ou alterações fora do escopo sem autorização.
- Preserve prepared statements, escaping contextual, validação no servidor, CSRF e segurança das sessões. Não exponha credenciais, dados privados ou logs sensíveis.
- Não mate processos de outros projetos; preserve .env, reservas locais e dados persistentes.
- Se surgir problema fora do escopo, reporte evidência sem corrigir por conta própria.
- Depois de duas abordagens substancialmente diferentes sem progresso, interrompa o ciclo e entregue BLOCKED com evidências. Correções simples e testes focados não são contados mecanicamente como tentativas.

## Testes
- Durante a implementação, use `composer check:changed` para alterações locais e `composer check:quick` para validação direcionada mais auditoria; eles não escolhem testes afetados nem substituem os testes focados definidos pelo Host.
- No fechamento, preserve `composer check` e os gates finais do Context Pack. Arquivos ignorados não entram em `check:changed`; `deploy:audit` continua cobrindo o filesystem relevante.
- Execute testes focados durante a implementação e a validação final indicada pelo Host; não repita suites completas sem necessidade.
- Unitários, integração, HTTP/API, lint, builds e testes de código nativo são permitidos.
- Automação de interface somente no navegador, quando necessária e delimitada. Não use controle remoto do desktop, mouse/teclado do sistema, automação de aplicativos nativos nem capturas de desktop.
- Quando uma interface nativa, dispositivo físico, cenário audiovisual ou ambiente real precisar de homologação, forneça roteiro manual ao usuário com pré-condições, passos, resultados esperados e evidências. Não declare aprovação não verificada.
- Use ambientes/fixtures isolados. Não execute ações destrutivas em produção, use pagamentos reais ou exponha segredos.
- Registre comandos, resultados e limitações. Saídas resumidas devem preservar erros e códigos de saída.

## Documentação e deploy
- Atualize PROJECT_STATE e documentos realmente impactados no mesmo conjunto de mudanças. Consulte docs/workflow/DOCUMENTATION_POLICY.md se necessário.
- Preserve o bloco estruturado de PROJECT_STATE e execute `composer docs:check` quando alterar documentação ou estado. O comando valida estrutura, não coerência semântica.
- Use `composer project:status` como resumo somente leitura quando útil; `--audit` é explícito para evitar auditorias redundantes. O resumo não substitui revisão do Host.
- Quando o Context Pack indicar um contrato JSON, execute `composer task:check -- --task=<caminho>` sem procurar ou escolher outro contrato. O resultado cobre apenas critérios objetivos; testes focados, gates finais e revisão do Host permanecem obrigatórios.
- O contrato representa o escopo fornecido e revisado pelo Host. O Executor não amplia suas regras sem autorização; `task:check` não comprova correspondência com a autorização original e não funciona como sandbox de segurança.
- Atualize CODEBASE_MAP apenas quando mudarem pontos de entrada, módulos ou localização de testes. Atualize o plano de estudo quando mudar a estrutura conceitual; não o transforme em changelog.
- Toda alteração que crie ou mova arquivo de runtime, asset, migration, script de cron/CLI de produção ou artefato gerado deve verificar a classificação do deploy e a presença real no mirror.
- Preserve allowlist e proteções. Não inclua bin/ inteiro para resolver um script operacional; não copie .env, .htaccess do servidor, uploads, logs, cache, testes ou secrets.
- Execute `composer deploy:audit` ao criar ou mover arquivo relevante ao deploy. Classifique scripts de `bin/` individualmente; o `composer check` e o builder HostGator também executam a auditoria.
- O mirror é local; nunca faça upload, exclusão remota ou migrations em produção sem autorização.

## Publicação e parada
- Siga docs/workflow/DEFINITION_OF_DONE.md e o Context Pack. Commit/push somente para o destino autorizado, sem force push; não faça merge por conta própria.
- Não declare APPROVED: a aprovação técnica é do Host e a homologação manual é do usuário.
- Entregue relatório compacto conforme docs/workflow/EXECUTION_REPORT_TEMPLATE.md. Não repita o diff nem cole logs inteiros.
- Se não houver trabalho adicional autorizado, encerre a execução.

Referências sob demanda: docs/workflow/DEVELOPMENT_WORKFLOW.md, CONTEXT_POLICY.md, TESTING_POLICY.md, TASK_TEMPLATE.md e DOCUMENTATION_POLICY.md. Não leia todos automaticamente.
