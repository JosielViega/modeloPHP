# Estado atual — ModeloPHP

## Estado estruturado

<!-- project-state:start -->
current_stage=HD-05.1
status=IMPLEMENTED
base_branch=main
work_branch=feat/hd-04-validation-tools
last_reviewed_implementation_sha=9d7c4bfb0351b69045badbb9defe8050ff107129
manual_validation=NOT_APPLICABLE
<!-- project-state:end -->

- Branch-base: main; merge HD-02/03: e96db7c4935065dc5612ddd35b6034dd3a526730 (PR #2).
- Últimas etapas aprovadas: HD-02/03 — cobertura e integridade do deploy, incluindo correções HD-02.1 e HD-03.1.
- SHA final de implementação revisado: 40c8677b6ee5049571faae8bb182ae9d1eb15c32; registro técnico: 5018addc124a38668759b0fd25b2c3c8ab28d456.
- Evidências: CI de implementação Linux 48559838352 (96 testes, 221 asserções, 31 arquivos de produção, zero não classificados/conflitos, mirror 126 arquivos e SHA-256 integrado aprovado). CI push 48564690745 e PR 48564733336 aprovadas. Relatório local Windows: 96 testes, 217 asserções, 2 skips justificados; verifier independente aprovado segundo Executor. Sem homologação visual necessária.
- Revisão incremental: HD-04A confirmada pelo Host no SHA 5b04be8e87f227f6e09110d4993f4b4f8a397ccf (CI 48584051566, 110 testes/394 assertions); HD-04A.1 confirmada no SHA e41708ff00d040074e255560da0a01483dffbb04 (CI 48601430861); HD-04B confirmada no SHA 11a53c3115f9b6a7d42da25832602959d6c1fc5a (CI 48610351616, 128 testes/569 assertions); HD-04C confirmada no SHA 1e0dda9223d48fe7e0224f11a68c3ed2ce7cc483 (CI 48616981048, 148 testes/739 assertions); HD-05 confirmada no SHA 9d7c4bfb0351b69045badbb9defe8050ff107129 (CI 48633218163, Windows/Linux aprovados). Essas confirmações são revisão técnica, não aprovação final do usuário nem merge.
- Etapa atual: HD-05.1 — confinamento canônico das origens.
- Estado: IMPLEMENTED na branch feat/hd-04-validation-tools; descoberta, hash e cópia confinados por raiz canônica aguardam revisão do Host, sem aprovação declarada pelo Executor.
- Próxima etapa: HD-06 simulação e revisão final.
- Limites: validação direcionada não infere testes afetados, ignora arquivos ignorados pelo Git e faz lint do conteúdo atual no working tree; auditoria não infere necessidade semântica; hashes não são assinatura; macOS e outras versões de PHP não integram a matriz.

O Host registra o SHA revisado e a aprovação quando houver evidência. O Executor registra implementação e testes, sem declarar aprovação. Não guardar históricos extensos nem tentar registrar o SHA do próprio commit antes de existir.
