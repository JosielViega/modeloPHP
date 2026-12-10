# Problemas conhecidos e limites

- **Deploy — HD-03:** a HD-02.1 usa o mesmo inventário efetivo para auditoria e cópia, detecta overlaps antes do pruning e invalida o pacote anterior antes dos gates, mas ainda não produz nem verifica inventário independente com hashes do mirror. Essa integridade pertence à HD-03.
- **Compatibilidade — HD-05:** workflow atual roda em Ubuntu. Windows é ambiente importante, mas a CI atual não comprova comportamento real específico de Windows.
- **Limite de verificação:** mirror local e testes não comprovam funcionamento em produção HostGator. Documentos não substituem evidência de execução; testes manuais dependem do usuário.
- **Economia:** não existe medição automática de consumo nem garantia de redução. A metodologia deve ser avaliada com tarefas reais e métricas observadas.
- **Ferramentas planejadas:** deploy:verify, check:quick, check:changed, docs:check, project:status e task:check ainda não estão disponíveis; serão implementadas e documentadas por etapa. `deploy:audit` foi implementado na HD-02.

Registrar aqui apenas limitações reais e problemas com evidência; hipóteses de investigação ficam no plano de estudo ou tarefa correspondente.
