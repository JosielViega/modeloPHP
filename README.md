# Modelo PHP

Starter reutilizável para aplicações web tradicionais em PHP. Ele oferece uma base pequena, organizada e segura sem framework, ORM, Node.js ou Docker obrigatório. O código privilegia responsabilidades explícitas e é adequado a Apache, MySQL/MariaDB e hospedagem compartilhada.

## Fluxo de desenvolvimento com IA

Use o ChatGPT como Host (planejamento, arquitetura e revisão pelo GitHub) e o Codex como Executor de tarefas delimitadas. Consulte [AGENTS.md](AGENTS.md), [fluxo de desenvolvimento](docs/workflow/DEVELOPMENT_WORKFLOW.md), [estado do projeto](docs/project/PROJECT_STATE.md) e [roadmap](docs/project/ROADMAP.md). O Host recomenda esforço e sessão antes de cada prompt; testes de interface fora do navegador são homologados manualmente pelo usuário.

## Stack

- PHP 8.2 ou superior, PDO MySQL e Composer 2
- MySQL 8+ ou MariaDB compatível
- Apache com `mod_rewrite` e `.htaccess`
- HTML5, CSS3 e JavaScript puro

## Composer

Composer é obrigatório desde o primeiro dia. Há um único `vendor/` na raiz, ignorado pelo Git, e o namespace `App\` usa PSR-4 em `app/`. As dependências são `vlucas/phpdotenv` em produção e PHPUnit em desenvolvimento.

## Instalação

```bash
git clone https://github.com/JosielViega/modeloPHP.git
cd modeloPHP
composer install
composer setup
```

`composer setup` cria `.env` a partir do exemplo somente quando ele não existe, escolhe uma porta local livre e não reservada por outro projeto, grava a reserva local e atualiza o autoload. Um `.env` existente é preservado; quando necessário, somente `APP_PORT` e uma `APP_URL` local podem ser ajustados.

Também é possível criar o arquivo local de ambiente manualmente:

```powershell
copy .env.example .env
```

No Linux/macOS:

```bash
cp .env.example .env
```

Preencha as configurações locais. Regenere o autoload quando criar classes:

```bash
composer dump-autoload
```

O `.env` contém valores locais e nunca deve ser versionado.

## Porta local

Cada projeto recebe uma porta própria. O setup combina duas proteções: a porta não pode estar reservada para outro projeto desligado nem ocupada por um listener ativo. As reservas ficam somente na máquina local em `~/.modeloPHP/ports.json` (no Windows, dentro do perfil do usuário).

```env
APP_URL=http://localhost:8010
APP_PORT=8010
```

`composer serve` valida a faixa, confere divergências com o registro e testa o listener antes de iniciar. Se estiver ocupada, o comando termina sem encerrar o processo existente. Consulte [desenvolvimento local](docs/LOCAL_DEVELOPMENT.md).

## Iniciar a aplicação

```bash
composer serve
```

Acesse o endereço mostrado pelo comando. O servidor embutido é apenas uma conveniência local; Apache é o ambiente esperado em produção.

## Comandos de qualidade

```bash
composer test
composer lint
composer check:changed
composer check:quick
composer docs:check
composer project:status
composer project:status -- --audit
composer task:check -- --task=docs/workflow/tasks/HD-04C.json
composer check
composer deploy:audit
composer deploy:verify
composer port:status
composer port:release
```

`port:status` mostra somente a reserva e configuração do projeto atual. `port:release` libera somente sua reserva, sem alterar `.env` ou processos.

`composer check:changed` valida whitespace e executa lint apenas nos arquivos PHP alterados existentes; use `composer check:changed -- --base=<commit>` para incluir commits desde uma referência. A seleção une mudanças commitadas desde a base explícita, staged, unstaged e arquivos novos não ignorados, sem tentar escolher testes afetados. O lint sempre lê o conteúdo atual e seguro do working tree: a camada staged seleciona o caminho, mas não faz lint do blob isolado do índice. Arquivos binários novos continuam na seleção, porém são excluídos da inspeção textual de whitespace pelo mesmo indício econômico de byte NUL usado pelo Git. `composer check:quick` compõe Composer validate, check:changed e deploy:audit para ciclos rápidos.

Esses comandos são direcionados: arquivos ignorados pelo Git não entram em `check:changed`, e nenhum deles substitui os testes focados definidos pelo Host nem o fechamento com `composer check`. O check completo valida Composer, executa lint em todo PHP próprio classificado como production/development, roda PHPUnit e audita o deploy. `composer deploy:audit` também pode ser executado isoladamente e cobre o filesystem relevante, inclusive itens ignorados. Para migrations SQL:

`composer docs:check` verifica a presença, conteúdo mínimo, confinamento e campos estruturados dos documentos essenciais; ele integra `composer check`, mas não avalia coerência semântica. `composer project:status` apresenta identidade, Git, ambiente e estado documentado sem modificar o projeto; a auditoria de deploy só é executada com `--audit`. O resumo não concede aprovação técnica.

`composer task:check -- --task=<contrato.json>` valida um contrato JSON explícito: branch, commit-base ancestral, mudanças Git, escopo, arquivos/alterações obrigatórios e checks opcionais. O contrato versionado representa o escopo fornecido e revisado pelo Host; o Executor não deve ampliá-lo sem autorização. O comando não prova que o arquivo corresponde à autorização original, não é um sandbox, não procura tarefas automaticamente, não executa comandos, não escolhe testes e não substitui a revisão semântica do Host.

A CI valida push e pull request em `ubuntu-latest` e `windows-latest`, ambos com PHP 8.2 e Composer 2. Cada ambiente exercita `check:changed` e `project:status`, executa uma única vez o gate completo por `deploy:hostgator` e confirma o mirror de modo independente com `deploy:verify`. Downloads do Composer podem ser reutilizados por sistema e lockfile; mirror, `.env`, credenciais e metadados `ready` nunca entram no cache.

```bash
composer migrate
```

Para gerar uma pasta local pronta para atualização manual em hospedagem compartilhada:

```bash
composer deploy:hostgator
composer deploy:verify
```

O mirror gerado fica em `deploy/hostgator/mirror/`, fora do Git. `deploy:verify` é somente leitura e compara origem, manifesto, metadados e mirror por tamanho e SHA-256; execute-o novamente antes da cópia manual. Consulte [deploy para HostGator/cPanel](deploy/hostgator/README.md).

## Estrutura

```text
app/                 Núcleo, controllers e código do domínio
bootstrap/app.php    Composição e inicialização da aplicação
config/              Configuração derivada do ambiente
database/            Migrations SQL e seeds opcionais
docs/                Arquitetura, segurança e ambiente local
public/              Único Document Root público
resources/views/     Layouts, componentes e páginas PHP
routes/web.php       Rotas HTTP explícitas
storage/             Cache e logs locais
tests/               Testes unitários sem banco externo
bin/                 Comandos pequenos do projeto
deploy/hostgator/     Manifesto e documentação do mirror de produção
```

## Estudar o projeto

Para compreender a arquitetura, seguir os fluxos reais e revisar segurança, testes, operação local e deploy, use o [Plano de estudo e revisão](docs/PLANO_DE_ESTUDO_E_REVISAO.md).

## Rotas

As rotas ficam em `routes/web.php`:

```php
$router->get('/users/{id}', [$userController, 'show']);
$router->post('/users', [$userController, 'store']);
```

GET e POST são demonstrados. PUT, PATCH e DELETE estão preparados por `_method` em um POST. A rota inexistente responde com página e status 404.

## Controllers e views

Controllers recebem a requisição, validam entradas, chamam serviços ou repositories quando necessários e escolhem uma `Response`. HTML extenso fica em `resources/views`; valores dinâmicos são impressos com `e()`.

```php
<h1><?= e($title) ?></h1>
```

O fluxo inicial demonstra `Router → HomeController → View → Layout`. O POST em `/example` demonstra Request, Validator, CSRF, flash e redirect HTTP sem salvar dados.

## Repositories e services

Crie um repository por assunto do domínio e mantenha SQL nele, por exemplo `UserRepository::findById()`. Não crie acesso genérico a tabelas arbitrárias. Services são opcionais e só devem existir quando coordenarem regra de negócio ou integração real. Models podem ser objetos simples; este projeto não inclui ORM.

## Banco e migrations

`App\Core\Database` cria PDO sob demanda com exceptions, fetch associativo, prepared statements nativos e `utf8mb4`. As credenciais vêm exclusivamente do ambiente.

Adicione SQL versionado a `database/migrations/` com nomes ordenáveis. `composer migrate` cria a tabela de controle e executa cada arquivo ainda não registrado uma única vez. Não há migration de negócio no template. Faça backup e teste alterações de schema antes de produção.

## Segurança

- secrets somente no `.env`, nunca no Git;
- prepared statements e proibição de concatenar input em SQL;
- escape HTML com `e()`;
- CSRF baseado em token de sessão e `hash_equals()`;
- cookies HttpOnly, SameSite=Lax, modo estrito e Secure configurável;
- mensagens genéricas em produção e detalhes nos logs;
- uploads ignorados e execução de PHP bloqueada em `public/uploads`;
- redirects HTTP, validação no backend e ações mutáveis fora de GET.

Leia a política completa em [docs/SECURITY.md](docs/SECURITY.md).

## Produção

Use pelo menos:

```env
APP_ENV=production
APP_DEBUG=false
SESSION_SECURE=true
```

Instale dependências com `composer install --no-dev --classmap-authoritative`, conceda escrita apenas a `storage/` e diretórios de upload necessários, configure HTTPS e aponte o Document Root para `public/`.

## Apache, cPanel e hospedagem compartilhada

No cenário ideal, configure o domínio/subdomínio para a pasta `public/`. Mantenha `app`, `bootstrap`, `config`, `database`, `storage`, `tests` e `vendor` fora do diretório servido.

Quando o provedor não permitir alterar o Document Root, mantenha o projeto fora de `public_html`, copie apenas o conteúdo de `public/` para `public_html` e ajuste os caminhos do front controller para a localização privada real. Não copie `.env`, `vendor` ou código interno para uma área publicamente acessível. Confirme com o provedor o caminho absoluto, suporte a PHP 8.2+, Composer, `mod_rewrite` e regras `.htaccess`; não adicione handlers PHP específicos do cPanel ao template.

O comando `composer deploy:hostgator` invalida o pacote local anterior antes dos gates, audita o inventário real e gera um mirror com `vendor` de produção. A allowlist `include` autoriza produção; o builder copia exatamente o inventário efetivo aprovado, respeitando overrides de desenvolvimento, registra hashes SHA-256 e só publica metadados `ready` depois de verificar completude e integridade. `composer deploy:verify` repete essa comparação sem reconstruir ou alterar o pacote. Todo outro arquivo deve ser explicitamente classificado como desenvolvimento, gerenciado pelo servidor, dado persistente, gerado ou protegido. Scripts de `bin/` são classificados individualmente. O build nunca inclui `.env`, `.htaccess`, configurações PHP do servidor, uploads, logs ou cache, e nunca envia ou apaga arquivos remotos. As regras Apache de exemplo devem ser mescladas manualmente na primeira instalação. Migrations também permanecem uma etapa separada.

## Rotas incluídas

- `GET /` — página inicial e formulário demonstrativo
- `POST /example` — pipeline protegido, sem persistência
- `GET /health` — `{"status":"ok"}` sem detalhes internos
- demais caminhos — página 404 com status correto

Veja também [arquitetura](docs/ARCHITECTURE.md), [segurança](docs/SECURITY.md) e [desenvolvimento local](docs/LOCAL_DEVELOPMENT.md).

## Criar um projeto derivado

Use o recurso **Use this template** do GitHub e trate o resultado como produto independente: confira o remoto, troque identidade e documentos, isole `.env`, porta e banco, crie um baseline e só então implemente a primeira tarefa. Não herde branches, SHAs, aprovações ou estado operacional do template.

O roteiro completo, incluindo contratos, classificação de deploy, falhas controladas e fechamento, está em [Derivando um projeto do ModeloPHP](docs/PROJECT_DERIVATION.md). A execução reproduzível da HD-06 está em [Simulação TaskDemo](docs/HD-06_SIMULATION.md).
