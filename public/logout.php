<?php
/** Sair: só por POST (com CSRF, verificado no bootstrap). */
require __DIR__ . '/../includes/bootstrap.php';

if (!metodo_post()) {
    redirecionar('painel.php');
}

fazer_logout();
session_start();
flash('sucesso', 'Você saiu da sua conta.');
redirecionar('login.php');
