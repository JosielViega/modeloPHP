# Derivando um projeto do ModeloPHP

Este roteiro transforma o template em um repositório de produto independente. A derivação deve trocar identidade, estado e escopo antes da primeira funcionalidade; o histórico operacional do template é referência técnica, não estado do novo produto.

## 1. Criar uma origem independente

No GitHub, prefira **Use this template**. Confirme que o novo repositório pertence ao destino correto e revise o `origin` antes do primeiro push. Para uma simulação local reproduzível, exporte um SHA aprovado com `git archive`, extraia em uma pasta vazia e execute `git init`; não copie `.git`, `.env`, `vendor/`, mirror, logs, cache, uploads ou dados persistentes.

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

Remova fatos, branches, SHAs, aprovações e etapas que pertencem ao template. Preserve as políticas de workflow apenas enquanto forem adequadas ao produto. Gere o lockfile novamente quando a alteração de `composer.json` exigir.

## 3. Isolar ambiente e porta

Instale dependências, use um registro de portas exclusivo em ensaios e rode o setup:

```powershell
$env:MODELOPHP_PORT_REGISTRY='C:\caminho\temporario\ports.json'
composer install
composer setup
composer port:status
composer project:status
composer docs:check
```

O `.env` é local e ignorado. Banco, credenciais, containers, volumes e dados também devem ser próprios do derivado. Nunca reutilize banco de produção ou mate processos de outro projeto.

## 4. Criar o baseline e a primeira tarefa

Depois que identidade, setup e documentação passarem, faça um commit-base na branch principal. Crie uma branch de trabalho e um contrato JSON próprio, com branch, SHA-base, caminhos permitidos, mudanças/arquivos obrigatórios e checks objetivos. Não reutilize o contrato ou o SHA operacional do template.

Para uma funcionalidade com dados, mantenha responsabilidades explícitas: rota e Controller coordenam HTTP; Validator/CSRF protegem entrada; Repository contém SQL; View escapa saída; migration versionada cria schema. Use prepared statements, validação no servidor e Post/Redirect/Get.

## 5. Classificar produção conscientemente

Ao criar runtime, migration, asset ou script operacional, rode `composer deploy:audit`. Scripts em `bin/` são classificados por arquivo exato: não inclua `bin/` inteiro. Um script necessário em produção entra em `include` e, quando sua ausência deve bloquear o pacote, também em `required_production`.

```bash
composer deploy:audit
composer deploy:hostgator
composer deploy:verify
```

Confira no mirror os arquivos da feature, migrations, scripts e dependências de produção. Confirme também a ausência de `.env`, testes, documentação, logs, cache, uploads e configurações mantidas pelo servidor.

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
