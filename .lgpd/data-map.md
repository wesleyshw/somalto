# Mapa de Dados Pessoais — Somalto

**Versão**: v1 | **Status**: Consolidado (F1 + F2) | **Data**: 2026-11-30
**Canal de privacidade**: configuração `CONTATO_PRIVACIDADE` (ATPP — Res. CD/ANPD nº 2/2022, Art. 11)

Titulares: somente usuários adultos (18+, declaração no cadastro). Nenhum dado sensível (Art. 5º, II). Nenhum dado de crianças/adolescentes previsto.

## 1. Atividades de tratamento

### A001 — Conta e autenticação
| Campo | Valor |
|---|---|
| Finalidade | Criar a conta, autenticar, manter sessão, recuperar senha |
| Base legal | Art. 7º, V — execução de contrato ([legal-basis](./legal-basis.md#a001)) |
| Dados | nome, e-mail, hash bcrypt da senha, `termos_versao`/`termos_aceitos_em`, `versao_sessao`, `email_confirmado_em` |
| Origem | Formulário de cadastro/perfil (titular) |
| Sistemas | `usuarios`, `tokens_email` (só hash SHA-256 do token), sessão PHP no servidor |
| Terceiros | Hospedagem (Operador); provedor SMTP (Operador) para e-mails de confirmação/recuperação |
| Transferência internacional | N/A — servidor no Brasil (ver `transfers/`) |
| Retenção | Enquanto a conta existir; no encerramento, anonimização imediata (`conta_anonimizar`) |
| Alto risco? | Não |

### A002 — Controle financeiro pessoal
| Campo | Valor |
|---|---|
| Finalidade | Registrar saldo, fontes, despesas, pagamentos, recebimentos, estornos; calcular alertas e simulações |
| Base legal | Art. 7º, V — execução de contrato |
| Dados | valores, datas, descrições livres, credores, nomes de fontes e categorias (dados financeiros comuns) |
| Origem | Titular (formulários) |
| Sistemas | `movimentacoes`, `dividas`, `fontes_renda`, `categorias` |
| Terceiros | Hospedagem (Operador) |
| Retenção | Enquanto a conta existir; no encerramento, textos livres anonimizados e só valores/datas/tipos mantidos (RNF02 — sem DELETE; Art. 16, IV) |
| Alto risco? | Não (sem critério geral de larga escala nem critério específico — ver §3) |

### A003 — Importação de extrato bancário
| Campo | Valor |
|---|---|
| Finalidade | Evitar digitação manual de lançamentos |
| Base legal | Art. 7º, V — execução de contrato (funcionalidade pedida pelo titular) |
| Dados | lançamentos escolhidos (podem conter **nomes de terceiros**: contrapartes de Pix), nome do arquivo, SHA-256 do arquivo; o arquivo em si é descartado após a leitura (prévia fica 30 min na sessão) |
| Origem | Arquivo OFX/CSV/PDF enviado pelo titular |
| Sistemas | `importacoes`, `movimentacoes.importacao_id/import_chave`, sessão PHP |
| Retenção | Como A002; `arquivo_nome` anonimizado no encerramento |

### A004 — E-mails do serviço e lembretes
| Campo | Valor |
|---|---|
| Finalidade | Confirmação de e-mail, recuperação de senha, lembretes de vencimento (opt-in no Perfil) |
| Base legal | Art. 7º, V — execução de contrato |
| Dados | e-mail, nome, descrições de dívidas/recebimentos previstos (no lembrete) |
| Terceiros | Provedor SMTP (Operador) |
| Retenção | Não guardamos cópia dos e-mails em produção (`MAIL_MODO=smtp`); em dev, `storage/emails/` (fora do git) |

### A005 — Segurança, auditoria e registros de acesso
| Campo | Valor |
|---|---|
| Finalidade | Guarda legal de registros de acesso, prevenção de fraude/invasão, limites de tentativa, "Meus acessos" |
| Base legal | Art. 7º, II (Marco Civil, Art. 15 — 6 meses) + Art. 7º, IX (legítimo interesse, segurança — [LIA](./lia/a005-seguranca.md)) |
| Dados | ação, detalhes técnicos (ids/valores), IP, user-agent, data/hora; chaves de limite (SHA-256, sem PII em claro) |
| Sistemas | `auditoria`, `limites`, `storage/logs/app-AAAA-MM.log` |
| Retenção | IP/user-agent anonimizados após 12 meses (`retencao_aplicar`, cron diário); logs de arquivo apagados após 6 meses |

### A006 — Cópias de segurança
| Campo | Valor |
|---|---|
| Finalidade | Continuidade e recuperação de desastres |
| Base legal | Art. 7º, IX (legítimo interesse) + Art. 46 (dever de segurança) |
| Dados | cópia integral do banco |
| Retenção | 7 diárias + 4 semanais (≈ 5 semanas); restauração reaplica anonimização de contas encerradas (`scripts/reaplicar_encerramentos.php`, tombstone `storage/encerramentos.txt` sem PII) |

### A007 — Exportação e encerramento (direitos do titular)
| Campo | Valor |
|---|---|
| Finalidade | Atender Art. 18, II e V (acesso/portabilidade) e VI (eliminação via anonimização) |
| Base legal | Art. 7º, II (cumprimento da própria LGPD) |
| Dados | todos os dados da conta (ZIP de CSVs gerado em fluxo, arquivo temporário apagado após o download) |

### A008 — Administração (suporte e atendimento ao titular)
| Campo | Valor |
|---|---|
| Finalidade | Atender pedidos do canal de privacidade (troca de e-mail, eliminação), suspender contas que violam os Termos (ex.: menores), desbloquear tentativas, acompanhar a saúde do sistema |
| Base legal | Art. 7º, V (execução do contrato/suporte) e Art. 7º, II (atender a própria LGPD) |
| Dados | nome, e-mail, status, datas de cadastro/último acesso/encerramento, confirmação de e-mail; contagens agregadas. **Nenhum dado financeiro** (`ADMIN_COLUNAS_CONTA` em `includes/admin.php`) |
| Quem acessa | Só contas em `ADMIN_EMAILS` (config do servidor), com senha + código por e-mail (30 min) |
| Registro | `auditoria`: ação do admin (`adm_*`, com IP) e registro na conta afetada (`admin_*`, sem IP do admin, visível em "Meus acessos") |
| Retenção | Igual à auditoria (IP/UA anonimizados após 12 meses; motivo removido no encerramento da conta afetada) |

## 2. Cookies, SDKs e telemetria

| Nome | Tipo | Finalidade | Papel | Necessário? | Bloqueado antes do consentimento? |
|---|---|---|---|---|---|
| `__Host-somalto` / `somalto` | Cookie de sessão `HttpOnly`, `SameSite=Lax`, `Secure` em HTTPS | Sessão autenticada + token CSRF (no servidor) | Próprio | Sim | N/A — estritamente necessário |
| `somalto-tema` | `localStorage` (só no navegador, nunca enviado ao servidor) | Preferência de tema claro/escuro escolhida pelo próprio usuário no botão | Próprio | Funcional, acionado pelo usuário; não é dado pessoal identificável | N/A — só existe depois do clique |
| — | — | Nenhum SDK, analytics, pixel, fonte/script de terceiros nem `sessionStorage` | — | — | — |

## 3. Triagem de alto risco (Res. CD/ANPD nº 2/2022, Art. 4º)
- **Critério geral**: larga escala? Não — produto acadêmico/pequeno porte, alcance inicial reduzido. Impacto significativo em direitos? Dados financeiros pessoais, sem decisão automatizada nem uso comercial → não.
- **Critério específico**: IA/tecnologia emergente — não; vigilância — não; decisão unicamente automatizada — não; sensíveis/crianças/idosos — não (idosos podem usar, mas não há tratamento específico para eles).
- **Conclusão**: **não é alto risco**. RIPD não obrigatório; triagem registrada em [`RIPD/triagem.md`](./RIPD/triagem.md). Reavaliar se o número de usuários crescer muito (critério de larga escala).
