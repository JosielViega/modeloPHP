# Problemas conhecidos e limites

- **Deploy — limite da HD-03.1:** origem, manifesto, metadados e mirror são comparados por tamanho e SHA-256; o arquivo real do manifesto também permanece sob fingerprint durante o build. Esses hashes detectam alteração operacional, mas não são assinatura de autenticidade. O confinamento valida caminhos canônicos, ancestrais, nomes e links antes das operações; como operações comuns de filesystem não são transacionais, não há promessa de proteção absoluta contra troca concorrente maliciosa após a validação.
- **Compatibilidade — HD-05:** workflow atual roda em Ubuntu. Windows é ambiente importante, mas a CI atual não comprova comportamento real específico de Windows.
- **Limite de verificação:** mirror local e testes não comprovam funcionamento em produção HostGator. Documentos não substituem evidência de execução; testes manuais dependem do usuário.
- **Economia:** não existe medição automática de consumo nem garantia de redução. A metodologia deve ser avaliada com tarefas reais e métricas observadas.
- **Ferramentas planejadas:** check:quick, check:changed, docs:check, project:status e task:check ainda não estão disponíveis; serão implementadas e documentadas por etapa. `deploy:audit` e `deploy:verify` já estão disponíveis.

Registrar aqui apenas limitações reais e problemas com evidência; hipóteses de investigação ficam no plano de estudo ou tarefa correspondente.
