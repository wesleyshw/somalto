<?php
require __DIR__ . '/../includes/bootstrap.php';
redirecionar(usuario_atual() ? 'painel.php' : 'login.php');
