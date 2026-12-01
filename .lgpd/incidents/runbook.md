# Runbook de incidentes (Art. 48 LGPD + Res. CD/ANPD nº 15/2024) — modo preparatório

**Prazos ATPP**: comunicar ANPD e titulares em **6 dias úteis** da ciência (3 dias úteis se houver risco à integridade física/moral ou à segurança); complemento em até 40 dias úteis. Registro interno de **todo** incidente por **5 anos** em `log.md`.

1. **T+0 — ciência**: anotar data/hora com fuso em `log.md`; avisar o responsável pelo canal de privacidade.
2. **Contenção**: trocar `DB_SENHA`/`SMTP_SENHA`; incrementar `versao_sessao` de todos (`UPDATE usuarios SET versao_sessao = versao_sessao + 1`) para derrubar sessões; bloquear IPs no firewall; tirar o site do ar se necessário.
3. **Preservação**: copiar `storage/logs/`, logs do Nginx/PHP-FPM, tabela `auditoria` e um dump antes de corrigir.
4. **Triagem (Art. 5º, Res. 15/2024)**: o Somalto trata **dados financeiros** e **de autenticação** (categoria B, incisos III e IV) — se houver potencial de dano significativo (requisito A), a comunicação é **obrigatória**.
5. **Comunicações**: ANPD pelo peticionamento eletrônico (12 itens do Art. 6º); titulares por e-mail individual (7 itens do Art. 9º), em linguagem simples.
6. **Pós-incidente**: causa raiz, correção com teste de regressão, atualização deste runbook.
