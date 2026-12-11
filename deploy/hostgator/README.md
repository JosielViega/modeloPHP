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
composer deploy:verify
      ↓
cópia manual para a hospedagem
```

O builder não possui FTP, SFTP, sincronização, exclusão remota ou execução de migrations.

## Gerar o mirror

Na raiz do projeto:

```bash
composer deploy:audit
composer deploy:hostgator
composer deploy:verify
```

O primeiro comando é somente leitura e audita o inventário real do projeto, inclusive arquivos novos não versionados ou ignorados pelo Git. Entradas que não sejam arquivo regular nem diretório, além de diretórios redirecionados detectáveis, produzem falha explícita sem leitura de conteúdo. O segundo começa invalidando o pacote anterior antes de executar `composer check`: quando o caminho dos metadados pode ser comprovado separadamente, remove primeiro a condição pronta em `build-info.json`, mesmo que a própria raiz do mirror tenha se tornado insegura; o destino externo nunca é seguido ou removido. Assim, uma tentativa reprovada não deixa um pacote antigo apresentado como atual. O builder repete a auditoria, registra o inventário de `productionPaths`, copia a aplicação, instala dependências com o lockfile, inventaria o mirror e compara caminho, tamanho e SHA-256 antes de publicar metadados `ready`.

`composer deploy:verify` é independente e somente leitura: não reconstrói, instala, corrige ou regenera hashes. Ele compara o manifesto e a origem atuais com `build-info.json` e com o mirror, detectando arquivos ausentes, modificados ou inesperados. Execute-o novamente imediatamente antes da cópia manual, especialmente se o working tree mudou desde o build. Uma alteração apenas documental não invalida o pacote quando manifesto e arquivos de produção permanecem iguais.

`build-info.json` usa schema versionado e permanece fora do mirror e do Git. Ele registra UTC, estado Git quando disponível, versões, modo de instalação, hash do manifesto e inventários determinísticos da aplicação e do vendor. Os hashes são proteção de integridade operacional, não assinatura criptográfica de autenticidade.

O manifesto versionado está em `deploy/hostgator/config/deploy.php`. Ao surgir uma nova área de produção, adicione-a conscientemente à lista `include`; o builder não adota diretórios novos automaticamente.

Os entrypoints validam o caminho confinado do manifesto antes de carregá-lo. Durante o build, o snapshot semântico em memória continua sendo usado para classificação, enquanto um fingerprint SHA-256 do arquivo real comprova que ele não desapareceu, ficou inválido ou mudou entre o carregamento e a publicação de `ready`. Uma mudança detectada invalida a tentativa inteira.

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

Se um nome protegido aparecer dentro de uma área de produção, a auditoria falha com diagnóstico; ela não copia nem oculta o arquivo. A auditoria classifica caminhos e aplica proteções determinísticas, mas não consegue inferir se todo arquivo é semanticamente necessário ao produto. Essa decisão continua humana. O verifier comprova que o conjunto aprovado não mudou, sem inferir requisitos do produto.

## Confinamento do pacote

Antes de ler, criar, escrever ou excluir o pacote, as ferramentas determinam a raiz canônica do projeto e validam `deploy/` e `deploy/hostgator/`. A descoberta da origem resolve a raiz uma única vez e compara cada diretório não podado com o descendente canônico esperado; por isso aliases legítimos usados para chegar à raiz não geram falha, enquanto links, junctions internas ou externas e ciclos não são percorridos. Antes de hash ou cópia, cada ancestral da origem de produção é novamente comprovado contra essa mesma raiz. Traversal, nomes ambíguos e arquivos especiais também são rejeitados; caminhos persistidos já devem ser relativos e canônicos com `/`, sem conversão silenciosa de barras invertidas. A invalidação comprova primeiro os ancestrais e o caminho dos metadados, remove `ready` e só então inspeciona e limpa recursivamente o mirror sem seguir links. Metadados temporários ficam no mesmo diretório validado e são publicados por rename somente depois da verificação.

Essas verificações, inclusive o fingerprint do manifesto, reduzem o risco de atingir caminhos externos ou publicar um snapshot divergente e são cobertas por sentinelas em testes. Operações comuns de filesystem não oferecem transação contra um agente local malicioso trocando componentes exatamente após a validação; portanto não se alega proteção absoluta contra corridas intencionais. Execute o build apenas em uma árvore local confiável.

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
5. Execute `composer deploy:verify` e confirme `PASS`.
6. Revise `build-info.json` e o conteúdo de `mirror/`.
7. Copie o conteúdo do mirror sobre os caminhos correspondentes no servidor.
8. Preserve os arquivos e diretórios protegidos listados acima.
9. Se houver migrations novas, execute-as em uma etapa separada e planejada.

O mirror representa apenas arquivos que podem ser atualizados. Ele não representa uma lista de arquivos que devem ser apagados do servidor; remoções de código antigo exigem revisão manual.
