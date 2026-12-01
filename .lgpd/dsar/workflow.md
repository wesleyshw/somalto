# Direitos dos titulares — fluxo (Arts. 18, 19, 20)

**Regime de prazos**: ATPP (Res. CD/ANPD nº 2/2022, Art. 14) — formato simplificado em até **15 dias**; declaração completa em até **30 dias**.

| Direito | Como o titular exerce | Implementação |
|---|---|---|
| Confirmação e acesso (I, II) | Self-service: `perfil.php`, `meus_acessos.php`, `exportar_dados.php` | ZIP com CSV de todas as tabelas da conta (exige senha recente; 6/h) |
| Correção (III) | `perfil.php` (nome, preferências, senha); lançamentos por estorno; e-mail pelo canal | — |
| Anonimização/eliminação (IV, VI) | `encerrar_conta.php` | `conta_anonimizar()` + tombstone para backups |
| Portabilidade (V) | `exportar_dados.php` | CSV UTF-8, formato aberto |
| Compartilhamento (VII) | Política §4 | — |
| Revogação de consentimento (IX) | N/A — nenhum tratamento baseado em consentimento | — |
| Decisão automatizada (Art. 20) | N/A — não há | — |
| Pedidos pelo canal | E-mail `CONTATO_PRIVACIDADE` | Verificação de identidade: resposta ao e-mail **já cadastrado** (sem pedir documentos — minimização) |

**Registro**: anotar data de recebimento, verificação e resposta (sem PII desnecessária) — hoje manual; ver G-07.
**Representantes legais (Art. 18, § 3º)**: exigir procuração específica; menores não são público do serviço.
**Canais informais**: qualquer pedido de "apagar meu cadastro" recebido fora do canal deve ser protocolado na data em que chegou.
