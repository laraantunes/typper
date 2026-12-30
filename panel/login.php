<?php
// login.php - Typper Panel Login

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$auth_file = __DIR__ . '/data/auth.enc';

if (!file_exists($auth_file)) {
    header("Location: install.php");
    exit;
}

if (!empty($_SESSION['typper_logged_in'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/encryption.php';
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Por favor, preencha todos os campos.';
    } else {
        $encData = file_get_contents($auth_file);
        $decData = TypperEncryption::decrypt($encData);
        if ($decData) {
            $authData = json_decode($decData, true);
            if ($authData && $username === $authData['username'] && password_verify($password, $authData['password'])) {
                session_regenerate_id(true); // A new id: the one from before the login may be known by others
                $_SESSION['typper_logged_in'] = true;
                header("Location: index.php");
                exit;
            } else {
                sleep(1); // Slows down password guessing
                $error = 'Usuário ou senha incorretos.';
            }
        } else {
            $error = 'Erro ao ler o arquivo de autenticação.';
        }
    }
}

panel_head('Entrar');
?>
<body class="door">
<main class="card stack">
    <h1 class="door-brand"><?= icon('logo', 28) ?>Typper</h1>
    <?php if ($error): ?><p class="notice bad" role="alert"><?= h($error) ?></p><?php endif; ?>
    <form method="POST" class="stack">
        <div><label for="username">Usuário</label><input class="input" id="username" name="username" autocomplete="username" required autofocus value="<?= h($_POST['username'] ?? '') ?>"></div>
        <div><label for="password">Senha</label><input class="input" type="password" id="password" name="password" autocomplete="current-password" required></div>
        <button type="submit" class="btn primary">Entrar</button>
    </form>
</main>
</body>
</html>
