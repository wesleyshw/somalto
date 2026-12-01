# LIA — Registros de segurança de 6 a 12 meses e cópias de segurança (Art. 7º, IX + Art. 10)

**Atividades**: A005 (após os 6 meses do Marco Civil) e A006. **Data**: 2026-11-30.

1. **Finalidade legítima**: detectar e investigar invasões, fraudes e abuso de conta (incidentes costumam ser descobertos meses depois); recuperar o serviço após falhas.
2. **Necessidade e minimização**: só ação, data/hora, IP e user-agent; nada de conteúdo financeiro no log de acesso além de ids/valores técnicos. Após 12 meses o IP e o user-agent são apagados automaticamente (`retencao_aplicar`). Backups com rotação de ~5 semanas e acesso restrito (dono root, permissão 700).
3. **Balanceamento**: expectativa razoável do titular (é prática comum e está na Política); benefício direto ao próprio titular (proteção da conta e de "Meus acessos"); sem uso comercial, perfilamento ou compartilhamento.
4. **Salvaguardas**: transparência (Política §3 e §6), acesso só pelo titular ("Meus acessos") e pelo operador do servidor, anonimização no encerramento, oposição pelo canal de privacidade.
5. **Conclusão**: legítimo interesse prevalece, com as salvaguardas acima. Revisar em 12 meses.
