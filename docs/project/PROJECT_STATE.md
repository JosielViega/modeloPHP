# Estado atual — ModeloPHP

- Branch-base: main; merge HD-02/03: e96db7c4935065dc5612ddd35b6034dd3a526730 (PR #2).
- Últimas etapas aprovadas: HD-02/03 — cobertura e integridade do deploy, incluindo correções HD-02.1 e HD-03.1.
- SHA final de implementação revisado: 40c8677b6ee5049571faae8bb182ae9d1eb15c32; registro técnico: 5018addc124a38668759b0fd25b2c3c8ab28d456.
- Evidências: CI de implementação Linux 48559838352 (96 testes, 221 asserções, 31 arquivos de produção, zero não classificados/conflitos, mirror 126 arquivos e SHA-256 integrado aprovado). CI push 48564690745 e PR 48564733336 aprovadas. Relatório local Windows: 96 testes, 217 asserções, 2 skips justificados; verifier independente aprovado segundo Executor. Sem homologação visual necessária.
- Etapa atual: HD-04A.1 — robustez das validações direcionadas.
- Estado: IMPLEMENTED na branch feat/hd-04-validation-tools; seleção Git preservada, inspeção binária/textual, caminhos confinados, diagnósticos compactos e subprocessos robustos aguardam revisão do Host, sem aprovação declarada pelo Executor.
- Próximas etapas: HD-04B documentação/estado técnico; HD-04C validação de tarefas; HD-05 CI Windows/Linux e robustez residual; HD-06 simulação e revisão final.
- Limites: validação direcionada não infere testes afetados, ignora arquivos ignorados pelo Git e faz lint do conteúdo atual no working tree; auditoria não infere necessidade semântica; hashes não são assinatura; CI Windows ainda pendente.

O Host registra o SHA revisado e a aprovação quando houver evidência. O Executor registra implementação e testes, sem declarar aprovação. Não guardar históricos extensos nem tentar registrar o SHA do próprio commit antes de existir.
