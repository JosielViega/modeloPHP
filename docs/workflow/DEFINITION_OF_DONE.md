# Definition of Done

## Gate do Executor
- [ ] Objetivo, escopo e contratos respeitados; desvios relatados.
- [ ] Quando fornecido, contrato determinístico executado pelo caminho explícito; falhas objetivas resolvidas ou relatadas sem tratá-lo como aprovação semântica.
- [ ] Código e testes adequados à mudança implementados.
- [ ] Testes focados e gates finais aplicáveis executados; falhas não ocultadas.
- [ ] Segurança, dados persistentes e configuração preservados.
- [ ] Documentos impactados e PROJECT_STATE atualizados; plano de estudo e mapa técnico revistos quando necessário.
- [ ] Arquivos novos/movidos classificados para deploy; produção conferida no mirror quando aplicável.
- [ ] Sem segredos ou artefatos locais indevidamente versionados.
- [ ] Commit/push somente no destino autorizado e SHA registrado.
- [ ] Relatório curto entregue; testes manuais pendentes com roteiro.

## Gate do Host
- [ ] Revisar delta desde SHA anterior, contratos, testes e impactos.
- [ ] Confirmar CI do SHA correto e evidências de deploy quando aplicável.
- [ ] Conferir documentação e riscos restantes.
- [ ] Registrar revisão técnica, sem confundir com aprovação manual.
- [ ] Se houver falha, emitir correção focalizada.

## Gate do usuário
- [ ] Homologar cenários manuais quando necessários.
- [ ] Aprovar decisões de produto e avanço.

APPROVED exige os gates aplicáveis concluídos. Não marcar item não executado como aprovado; usar N/A com justificativa. Uma alteração documental pode dispensar testes de runtime locais, mas não os gates obrigatórios da CI.
