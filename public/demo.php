<?php
/** "Experimentar sem cadastro": cria uma conta de demonstração com dados fictícios e entra nela (só POST, com CSRF). */
require __DIR__ . '/../includes/bootstrap.php';
if (!metodo_post()) {
    redirecionar('login.php');
}
if (usuario_atual() !== null) {
    redirecionar('painel.php');
}
try {
    demo_criar();
    flash('sucesso', 'Bem-vindo à demonstração! Os dados são fictícios; fique à vontade para pagar, importar e estornar.');
    redirecionar('painel.php');
} catch (DomainException $e) {
    flash('erro', $e->getMessage());
    redirecionar('login.php');
}
