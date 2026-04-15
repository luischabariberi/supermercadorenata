<?php
$storageFile = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'qrcodes.json';
$id = strtoupper(trim((string) ($_GET['id'] ?? '')));

if ($id === '' || !file_exists($storageFile)) {
    http_response_code(404);
    echo 'QR Code nao encontrado.';
    exit;
}

$content = @file_get_contents($storageFile);
$records = json_decode($content ?: '[]', true);

if (!is_array($records)) {
    $records = [];
}

foreach ($records as $record) {
    if (($record['id'] ?? '') !== $id) {
        continue;
    }

    $targetUrl = trim((string) ($record['target_url'] ?? ''));
    if ($targetUrl === '' || !filter_var($targetUrl, FILTER_VALIDATE_URL)) {
        http_response_code(500);
        echo 'Destino do QR Code invalido.';
        exit;
    }

    header('Location: ' . $targetUrl, true, 302);
    exit;
}

http_response_code(404);
echo 'QR Code nao encontrado.';
