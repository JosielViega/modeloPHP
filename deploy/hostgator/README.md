# Deploy manual para HostGator/cPanel

Este diretório descreve um pacote local de atualização para hospedagem compartilhada. O código-fonte normal continua sendo a única fonte de verdade; `mirror/` é reconstruído e nunca deve ser editado ou versionado.

```text
código-fonte
      ↓
composer deploy:audit
      ↓
composer deploy:hostgator
      ↓
deploy/hostgator/mirror/
      ↓
cópia manual para a hospedagem
```

O builder não possui FTP, SFTP, sincronização, exclusão remota ou execução de migrations.

## Gerar o mirror

Na raiz do projeto:

```bash
composer deploy:audit
composer deploy:hostgator
```

O primeiro comando é somente leitura e audita o inventário real do projeto, inclusive arquivos novos não versionados ou ignorados pelo Git. O segundo começa invalidando o mirror e o `build-info.json` anteriores, antes de executar `composer check`. Assim, lint, teste, auditoria, manifesto ou build reprovados não deixam um pacote antigo apresentado como resultado da tentativa atual. O próprio builder repete a auditoria, copia exatamente os arquivos resultantes em `productionPaths`, instala dependências com o lockfile e valida a saída. Ao terminar, `deploy/hostgator/build-info.json` registra apenas data UTC, commit, versões das ferramentas, modo de instalação e quantidade de arquivos.

O manifesto versionado está em `deploy/hostgator/config/deploy.php`. Ao surgir uma nova área de produção, adicione-a conscientemente à lista `include`; o builder não adota diretórios novos automaticamente.

## Cobertura e categorias

Cada arquivo inventariado precisa de exatamente uma classificação:

- `production`: regra da allowlist `include`; entra no mirror;
- `development`: testes, documentação e ferramentas exclusivamente locais;
- `server-managed`: configuração mantida diretamente no servidor, como `.htaccess`;
- `persistent-data`: uploads, logs e cache que uma atualização não pode sobrescrever;
- `generated`: dependências, caches e o próprio mirror;
- `protected`: arquivo local proibido no mirror;
- `unclassified`: estado de erro que bloqueia auditoria e build.

Regras de diretório terminam em `/` e respeitam segmentos: `app/` não cobre `app-backup/`. Regras de arquivo não terminam em barra e nunca autorizam a cópia recursiva de um diretório. Caminhos absolutos, traversal, globs e symlinks inseguros são rejeitados. O arquivo `.git` usado por worktrees e o diretório `.git/` normal são metadados gerados distintos e não entram no mirror.

`classification_overrides` admite somente exceção de arquivo exata e documentada. Um override `development` dentro de uma área incluída remove o arquivo do inventário efetivo de produção e do mirror. Um override `production` não amplia a allowlist: fora de `include`, ele falha. Proteções de segurança são verificadas contra a cobertura da allowlist antes do override, portanto `.env`, chaves e outros itens protegidos não podem ser ocultados por reclassificação.

Regras sobrepostas entre categorias falham antes do inventário recursivo. Assim, uma inclusão específica dentro de `vendor/`, mirror, uploads, logs, cache ou outro diretório pruned é diagnosticada sem percorrer seu conteúdo.

Todo script atual em `bin/` é classificado individualmente. Nunca inclua `bin/` inteiro. Para tornar um cron necessário em produção, adicione o arquivo exato a `include` e, quando sua ausência deva bloquear o release, também a `required_production`:

```php
'include' => [
    'bin/cleanup-share-media.php',
],
'required_production' => [
    'bin/cleanup-share-media.php',
],
```

Sem classificação, a saída é compacta e o código de saída é diferente de zero:

```text
DEPLOY AUDIT FAILED

Unclassified:
- bin/cleanup-share-media.php
```

Uma nova área como `scripts/`, um asset público isolado ou um worker deve ser classificada conscientemente. Arquivos dentro de um diretório de produção já classificado são cobertos pela regra do diretório. Projetos derivados são responsáveis por atualizar as categorias e `required_production` sempre que criarem ou moverem runtime, cron, migration operacional ou artefato frontend.

## Conteúdo incluído

- `app/`, `bootstrap/` e `config/` da aplicação;
- migrations SQL versionadas, sem executá-las;
- `public/index.php` e assets públicos;
- views e rotas;
- `composer.json` e `composer.lock`;
- `vendor/` recém-instalado em modo de produção.

## Conteúdo protegido

Nunca entram no mirror:

- `.env`, `.env.example` ou qualquer arquivo iniciado por `.env`;
- `.htaccess` em qualquer nível, `.user.ini`, `php.ini` e `error_log`;
- `.git/`, `.github/`, testes, PHPUnit, documentação de desenvolvimento e metadados do editor/Git;
- conteúdo de `public/uploads/`, `storage/logs/` e `storage/cache/`;
- `cgi-bin/`, `.well-known/`, `ssl/`, `tmp/`, `logs/` e `backups/`;
- arquivos `*.log`, `*.pem`, `*.key`, `*.crt`, `*.p12` e `*.pfx`;
- nomes suspeitos contendo `secret`, `credential`, `private-key` ou `private_key`.

Os exemplos em `server-config-examples/` ficam fora do mirror e não se chamam `.htaccess` de propósito.

Se um nome protegido aparecer dentro de uma área de produção, a auditoria falha com diagnóstico; ela não copia nem oculta o arquivo. A auditoria classifica caminhos e aplica proteções determinísticas, mas não consegue inferir se todo arquivo é semanticamente necessário ao produto. Essa decisão continua humana. Verificação independente de hashes pertence à HD-03.

> As regras de exemplo devem ser MESCLADAS manualmente ao `.htaccess` existente do servidor quando necessário; nunca substitua o arquivo inteiro automaticamente.

## Primeira instalação

1. Confirme no cPanel o diretório real do domínio. O domínio principal pode usar `public_html`, mas domínios adicionais podem usar outros diretórios.
2. Prefira manter o projeto fora da área pública e apontar o Document Root para `public/`.
3. Copie os arquivos de produção para a estrutura correspondente.
4. Crie o `.env` diretamente no servidor com `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true` e credenciais próprias.
5. Configure a versão adequada do PHP pelo cPanel.
6. Mescle manualmente as regras necessárias dos exemplos nos `.htaccess` já existentes.
7. Crie `storage/logs`, `storage/cache` e `public/uploads` quando necessários e aplique permissões mínimas de escrita ao usuário PHP.
8. Crie o banco e o usuário no painel da hospedagem.
9. Execute migrations separadamente e de forma consciente, com backup disponível.
10. Teste home, health check, erros, sessão e escrita em log.

Não há caminho absoluto de conta embutido no template.

## Atualizações futuras

1. Atualize e teste o código localmente.
2. Execute `composer deploy:audit` ao criar ou mover arquivos relevantes.
3. Execute `composer check`.
4. Execute `composer deploy:hostgator`.
5. Revise `build-info.json` e o conteúdo de `mirror/`.
6. Copie o conteúdo do mirror sobre os caminhos correspondentes no servidor.
7. Preserve os arquivos e diretórios protegidos listados acima.
8. Se houver migrations novas, execute-as em uma etapa separada e planejada.

O mirror representa apenas arquivos que podem ser atualizados. Ele não representa uma lista de arquivos que devem ser apagados do servidor; remoções de código antigo exigem revisão manual.
