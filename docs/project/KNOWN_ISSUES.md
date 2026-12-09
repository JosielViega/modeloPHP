# Problemas conhecidos e limites

- **Deploy — HD-02/03:** manifesto atual usa allowlist e valida apenas itens obrigatórios fixos. Um script operacional novo fora das inclusões, por exemplo um cron sob bin/, pode ser omitido sem falhar no build. Evidência: deploy/hostgator/config/deploy.php e HostgatorMirrorBuilder::validate(). Manter proteções e introduzir classificação/verificação; não incluir bin/ inteiro.
- **Compatibilidade — HD-05:** workflow atual roda em Ubuntu. Windows é ambiente importante, mas a CI atual não comprova comportamento real específico de Windows.
- **Limite de verificação:** mirror local e testes não comprovam funcionamento em produção HostGator. Documentos não substituem evidência de execução; testes manuais dependem do usuário.
- **Economia:** não existe medição automática de consumo nem garantia de redução. A metodologia deve ser avaliada com tarefas reais e métricas observadas.
- **Ferramentas planejadas:** deploy:audit, deploy:verify, check:quick, check:changed, docs:check, project:status, task:check não estão disponíveis na linha de base; serão implementadas e documentadas por etapa.

Registrar aqui apenas limitações reais e problemas com evidência; hipóteses de investigação ficam no plano de estudo ou tarefa correspondente.
