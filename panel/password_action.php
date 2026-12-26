<?php
// password_action.php - Changes the panel password (Opções › Alterar senha)
require_once __DIR__ . '/session.php';

header('Content-Type: application/json');

if (empty($_SESSION['typper_logged_in'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autorizado. Entre no painel novamente.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

require_once __DIR__ . '/encryption.php';

const MIN_PASSWORD_LENGTH = 8;

function password_fail(string $message): void
{
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

$fields = [];
foreach (['current_password', 'new_password', 'new_password_confirm'] as $field) {
    $value = $_POST[$field] ?? '';
    if (!is_string($value) || $value === '') {
        password_fail('Por favor, preencha todos os campos.');
    }
    $fields[$field] = $value;
}

$auth_file = typper_protect_data_dir() . '/auth.enc';
$auth_data = json_decode((string) TypperEncryption::decrypt((string) @file_get_contents($auth_file)), true);
if (!is_array($auth_data) || empty($auth_data['username']) || empty($auth_data['password'])) {
    password_fail('Erro ao ler o arquivo de autenticação.');
}

if (!password_verify($fields['current_password'], $auth_data['password'])) {
    password_fail('A senha atual está incorreta.');
}
if ($fields['new_password'] !== $fields['new_password_confirm']) {
    password_fail('A nova senha e a confirmação não coincidem.');
}
if (strlen($fields['new_password']) < MIN_PASSWORD_LENGTH) {
    password_fail('A nova senha deve ter pelo menos ' . MIN_PASSWORD_LENGTH . ' caracteres.');
}
if ($fields['new_password'] === $fields['current_password']) {
    password_fail('A nova senha deve ser diferente da atual.');
}

$auth_data['password'] = password_hash($fields['new_password'], PASSWORD_DEFAULT);
$encrypted = TypperEncryption::encrypt(json_encode($auth_data));

// Written to a temporary file and renamed: a failure halfway never leaves the panel without a password
$temp_file = $auth_file . '.tmp';
if (@file_put_contents($temp_file, $encrypted, LOCK_EX) !== strlen($encrypted) || !@rename($temp_file, $auth_file)) {
    @unlink($temp_file);
    password_fail('Erro ao salvar a nova senha. Verifique as permissões da pasta panel/data.');
}

// Signs out the other devices and keeps this one signed in
session_regenerate_id(true);
$current_session = 'sess_' . session_id();
foreach (glob(session_save_path() . '/sess_*') ?: [] as $session_file) {
    if (basename($session_file) !== $current_session) {
        @unlink($session_file);
    }
}

echo json_encode(['success' => true, 'message' => 'Senha alterada! Os outros dispositivos foram desconectados.']);
