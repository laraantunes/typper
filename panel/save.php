<?php
require_once __DIR__ . '/session.php';
if (empty($_SESSION['typper_logged_in'])) {
    die(json_encode(['success' => false, 'error' => 'Não autorizado']));
}

header('Content-Type: application/json');

$original_slug = $_POST['original_slug'] ?? '';
$original_category = $_POST['original_category'] ?? '';
$category = preg_replace('/[^a-z0-9\-]/', '', $_POST['category'] ?? '');
$slug = $_POST['slug'] ?? '';
$title = $_POST['title'] ?? '';
$type = $_POST['type'] ?? 'post';
$tags = $_POST['tags'] ?? '';
$published = $_POST['published'] ?? 'true';
$markdown = $_POST['markdown'] ?? '';

if (empty($slug) || empty($title)) {
    echo json_encode(['success' => false, 'error' => 'Título e Slug são obrigatórios']);
    exit;
}

// Previne traversal attack
$slug = preg_replace('/[^a-z0-9\-]/', '', $slug);
$original_slug = preg_replace('/[^a-z0-9\-]/', '', $original_slug);
$original_category = preg_replace('/[^a-z0-9\-]/', '', $original_category);
$type = preg_replace('/[^a-z0-9_\-]/i', '', $type) ?: 'post';

if ($slug === '') {
    echo json_encode(['success' => false, 'error' => 'O Slug deve ter letras minúsculas, números ou hífens.']);
    exit;
}

$contents_dir = __DIR__ . '/../contents';
$path = ($category ? $category . '/' : '') . $slug;
$original_path = $original_slug ? ($original_category ? $original_category . '/' : '') . $original_slug : '';
$file_path = $contents_dir . '/' . $path . '.md';
$original_file_path = $contents_dir . '/' . $original_path . '.md';
$is_new_path = $path !== $original_path;

// Nunca sobrescreve outro conteúdo
if ($is_new_path && file_exists($file_path)) {
    echo json_encode(['success' => false, 'error' => "Já existe um conteúdo em /{$path}. Escolha outro slug."]);
    exit;
}

if (!is_dir(dirname($file_path))) {
    @mkdir(dirname($file_path), 0755, true);
}

// Mantém os outros metadados do arquivo, se houver
$blocks = [];
if ($original_path && file_exists($original_file_path)) {
    $blocks = \Typper\FrontMatter::parse(file_get_contents($original_file_path))['blocks'];
}

$content = \Typper\FrontMatter::build([
    'title' => $title,
    'type' => $type,
    'tags' => array_filter(array_map('trim', explode(',', $tags)), fn($tag) => $tag !== ''),
    'published' => $published === 'true',
], $blocks, $markdown);

if (file_put_contents($file_path, $content) === false) {
    echo json_encode(['success' => false, 'error' => 'Falha ao salvar o arquivo no servidor.']);
    exit;
}

// O slug ou a categoria mudou: o arquivo antigo só sai depois que o novo foi salvo
if ($original_path && $is_new_path) {
    if (file_exists($original_file_path)) {
        unlink($original_file_path);
    }
    \Typper\ContentFiles::moveMedia($original_path, $path);
}

\Typper\ContentFiles::clearCache();

echo json_encode(['success' => true, 'slug' => $slug, 'category' => $category]);
