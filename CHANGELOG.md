# Changelog

Todas as mudanças relevantes deste projeto serão documentadas aqui.

## [Unreleased]

### Added

- HD-06: guia de derivação, simulação isolada TaskDemo e validação prática de identidade, contrato, documentação, MySQL/HTTP, classificação e integridade do mirror.

- Governança Host-Driven: AGENTS.md, contexto mínimo, política de esforço/testes, modelos de tarefa e relatório, Definition of Done e documentação viva do projeto.
- `composer deploy:audit` com inventário do filesystem, classificação explícita, required production e bloqueio de omissões antes do build HostGator.
- Testes de cobertura do deploy para novos scripts operacionais, arquivos ignorados/não versionados, conflitos, paths inseguros, symlinks e arquivos obrigatórios.
- Correções HD-02.1: auditoria e mirror usam o mesmo inventário efetivo de produção, overlaps não são ocultados pelo pruning e toda tentativa de deploy invalida o pacote anterior antes dos gates.
- HD-03: confinamento canônico dos caminhos do pacote, inventários de origem/mirror com SHA-256, metadados versionados e verificação independente somente leitura por `composer deploy:verify`.
- Correções HD-03.1: fingerprint do arquivo real do manifesto durante o build, caminhos de inventário canônicos sem normalização ambígua e retirada segura de `ready` antes da inspeção recursiva do mirror.
- HD-04A: `check:changed`, `check:quick`, lint completo orientado pela classificação do deploy e inventário com detecção de duplicatas em conjunto indexado.
- HD-04A.1: inspeção textual segura de arquivos novos, diagnósticos de whitespace compactos, confinamento de caminhos e captura de subprocessos sem bloqueio entre STDOUT/STDERR.
- HD-04B: `docs:check`, estado Markdown estruturado, `project:status` somente leitura com auditoria opcional e correção residual da sanitização de `git diff --check`.
- HD-04C: contrato JSON versionado, `task:check` somente leitura para branch/base/escopo/critérios/checks opcionais e endurecimentos residuais de estado, raiz Git e `composer.json`.
- HD-05: matriz CI PHP 8.2 em Windows/Linux, verifier independente, execução econômica, estados fail-closed do contrato e proteção de entradas especiais/junctions no deploy.
- HD-05.1: confinamento canônico ancorado na raiz real para descoberta, hash e cópia das origens, sem falsos positivos causados por aliases legítimos no Windows.

- Guia permanente `docs/PLANO_DE_ESTUDO_E_REVISAO.md` para estudo ativo, revisão por fluxo e evolução segura do modelo.
- Atalho no README para iniciar o estudo estruturado do projeto.

## [0.3.0] - 2026-09-08

### Added

- registro persistente e concorrente de portas em `~/.modeloPHP/ports.json`
- reservas por caminho absoluto normalizado do projeto
- comandos `composer port:status` e `composer port:release`
- limpeza conservadora de reservas claramente antigas
- testes de colisões entre projetos, corrupção e idempotência

## [0.2.0] - 2026-09-08

### Added

- `composer setup` com preservação de `.env` e seleção automática de porta livre
- builder portátil `composer deploy:hostgator`
- manifesto allowlist e validações contra secrets/configurações do servidor
- `vendor` exclusivo de produção no mirror gerado
- documentação de primeira instalação e atualizações HostGator/cPanel
- validação do mirror na CI

## [0.1.0] - 2026-09-08

### Added

- Composer obrigatório e autoload PSR-4
- bootstrap e configuração por ambiente
- Router, Request, Response, Controllers, Views e layout
- PDO e estrutura para Repositories e Services
- Validation, CSRF, Sessions, flash messages e escape HTML
- Error Handler e logs
- migrations SQL e diretório de seeds
- testes, lint e comando de validação completa
- CI do GitHub
- documentação de arquitetura, segurança e desenvolvimento local
- porta local independente e configurável
