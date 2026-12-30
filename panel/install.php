<?php
// install.php - Setup first user for Typper Panel
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$auth_file = __DIR__ . '/data/auth.enc';

if (file_exists($auth_file)) {
    header("Location: login.php");
    exit;
}

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    if (empty($username) || empty($password) || empty($password_confirm)) {
        $error = 'Por favor, preencha todos os campos.';
    } elseif ($password !== $password_confirm) {
        $error = 'As senhas não coincidem.';
    } elseif (strlen($password) < 8) {
        $error = 'A senha deve ter pelo menos 8 caracteres.';
    } else {
        require_once __DIR__ . '/encryption.php';
        
        if (!is_dir(__DIR__ . '/data')) {
            @mkdir(__DIR__ . '/data', 0755, true);
        }

        $authData = [
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT)
        ];
        
        $encData = TypperEncryption::encrypt(json_encode($authData));
        if (file_put_contents($auth_file, $encData)) {
            $success = true;
        } else {
            $error = 'Erro ao salvar o arquivo de configuração.';
        }
    }
}

panel_head('Instalação');
?>
<body class="door">
<main class="card stack">
    <h1 class="door-brand"><?= icon('logo', 28) ?>Typper</h1>
    <?php if ($success): ?>
        <p class="notice ok">Configuração concluída!</p>
        <a class="btn primary" href="login.php">Entrar no painel</a>
    <?php else: ?>
        <p class="muted">Crie o acesso ao painel deste site.</p>
        <?php if ($error): ?><p class="notice bad" role="alert"><?= h($error) ?></p><?php endif; ?>
        <form method="POST" class="stack">
            <div><label for="username">Usuário</label><input class="input" id="username" name="username" autocomplete="username" required autofocus value="<?= h($_POST['username'] ?? '') ?>"></div>
            <div><label for="password">Senha</label><input class="input" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required><p class="help">Mínimo de 8 caracteres.</p></div>
            <div><label for="password_confirm">Repita a senha</label><input class="input" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" minlength="8" required></div>
            <button type="submit" class="btn primary">Criar acesso</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
