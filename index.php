<?php
$storageDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$storageFile = $storageDir . DIRECTORY_SEPARATOR . 'qrcodes.json';

if (!is_dir($storageDir)) {
    mkdir($storageDir, 0777, true);
}

if (!file_exists($storageFile)) {
    file_put_contents($storageFile, json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function loadQRCodes(string $storageFile): array
{
    $content = @file_get_contents($storageFile);
    if ($content === false || trim($content) === '') {
        return [];
    }

    $decoded = json_decode($content, true);
    return is_array($decoded) ? $decoded : [];
}

function saveQRCodes(string $storageFile, array $records): void
{
    file_put_contents($storageFile, json_encode(array_values($records), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function normalizeUrl(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (!preg_match('/^https?:\/\//i', $value)) {
        $value = 'https://' . $value;
    }

    return $value;
}

function baseUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $scriptDir = $scriptDir === '' ? '' : $scriptDir;

    return $scheme . '://' . $host . $scriptDir;
}

if (isset($_GET['api'])) {
    $records = loadQRCodes($storageFile);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $id = trim($_GET['id'] ?? '');

        if ($id !== '') {
            foreach ($records as $record) {
                if (($record['id'] ?? '') === $id) {
                    jsonResponse(['success' => true, 'record' => $record]);
                }
            }

            jsonResponse(['success' => false, 'message' => 'QR Code nao encontrado.'], 404);
        }

        usort($records, static function (array $a, array $b): int {
            return strcmp($b['updated_at'] ?? '', $a['updated_at'] ?? '');
        });

        jsonResponse(['success' => true, 'records' => $records]);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        jsonResponse(['success' => false, 'message' => 'Requisicao invalida.'], 400);
    }

    if ($method === 'POST') {
        $label = trim((string) ($input['label'] ?? ''));
        $targetUrl = normalizeUrl((string) ($input['target_url'] ?? ''));

        if ($targetUrl === '' || !filter_var($targetUrl, FILTER_VALIDATE_URL)) {
            jsonResponse(['success' => false, 'message' => 'Informe uma URL valida.'], 422);
        }

        $id = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        $timestamp = date('c');
        $redirectUrl = baseUrl() . '/redirect.php?id=' . urlencode($id);

        $record = [
            'id' => $id,
            'label' => $label !== '' ? $label : 'QR sem nome',
            'target_url' => $targetUrl,
            'redirect_url' => $redirectUrl,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];

        $records[] = $record;
        saveQRCodes($storageFile, $records);

        jsonResponse(['success' => true, 'record' => $record], 201);
    }

    if ($method === 'PUT') {
        $id = trim((string) ($input['id'] ?? ''));
        $targetUrl = normalizeUrl((string) ($input['target_url'] ?? ''));
        $label = trim((string) ($input['label'] ?? ''));

        if ($id === '') {
            jsonResponse(['success' => false, 'message' => 'Informe o codigo do QR.'], 422);
        }

        if ($targetUrl === '' || !filter_var($targetUrl, FILTER_VALIDATE_URL)) {
            jsonResponse(['success' => false, 'message' => 'Informe uma URL valida.'], 422);
        }

        foreach ($records as $index => $record) {
            if (($record['id'] ?? '') !== $id) {
                continue;
            }

            $records[$index]['target_url'] = $targetUrl;
            $records[$index]['updated_at'] = date('c');

            if ($label !== '') {
                $records[$index]['label'] = $label;
            }

            saveQRCodes($storageFile, $records);
            jsonResponse(['success' => true, 'record' => $records[$index]]);
        }

        jsonResponse(['success' => false, 'message' => 'QR Code nao encontrado.'], 404);
    }

    jsonResponse(['success' => false, 'message' => 'Metodo nao suportado.'], 405);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>QR Code Dinâmico</title>
  <script src="https://cdn.jsdelivr.net/npm/qr-code-styling@1.5.0/lib/qr-code-styling.js"></script>
  <style>
    :root {
      --bg: #f3efe7;
      --panel: #fffdf8;
      --ink: #1f2937;
      --muted: #6b7280;
      --line: #e5ded3;
      --brand: #0f766e;
      --brand-dark: #115e59;
      --warn: #92400e;
      --warn-bg: #fef3c7;
      --radius: 18px;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: "Segoe UI", Arial, sans-serif;
      background:
        radial-gradient(circle at top, rgba(15, 118, 110, 0.12), transparent 30%),
        linear-gradient(180deg, #f8f4ec 0%, var(--bg) 100%);
      color: var(--ink);
    }

    .page {
      width: min(1100px, calc(100% - 32px));
      margin: 32px auto;
      display: grid;
      gap: 20px;
    }

    .hero,
    .panel {
      background: var(--panel);
      border: 1px solid rgba(229, 222, 211, 0.9);
      border-radius: var(--radius);
      box-shadow: 0 18px 45px rgba(31, 41, 55, 0.07);
    }

    .hero {
      padding: 28px;
    }

    .hero h1 {
      margin: 0 0 10px;
      font-size: clamp(28px, 4vw, 40px);
    }

    .hero p {
      margin: 0;
      max-width: 800px;
      color: var(--muted);
      line-height: 1.6;
    }

    .notice {
      margin-top: 18px;
      padding: 14px 16px;
      border-radius: 14px;
      background: var(--warn-bg);
      color: var(--warn);
      font-size: 14px;
      line-height: 1.5;
    }

    .grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
      gap: 20px;
    }

    .panel {
      padding: 22px;
    }

    h2 {
      margin-top: 0;
      margin-bottom: 6px;
      font-size: 22px;
    }

    .subtle {
      margin: 0 0 18px;
      color: var(--muted);
      line-height: 1.5;
      font-size: 14px;
    }

    label {
      display: block;
      margin: 14px 0 6px;
      font-weight: 600;
    }

    input,
    button {
      width: 100%;
      border-radius: 12px;
      font-size: 15px;
    }

    input {
      padding: 12px 14px;
      border: 1px solid var(--line);
      background: #fff;
    }

    input:focus {
      outline: 2px solid rgba(15, 118, 110, 0.15);
      border-color: var(--brand);
    }

    button {
      margin-top: 14px;
      border: 0;
      padding: 12px 14px;
      cursor: pointer;
      color: #fff;
      background: linear-gradient(135deg, var(--brand) 0%, var(--brand-dark) 100%);
      transition: transform 0.15s ease, box-shadow 0.15s ease;
      box-shadow: 0 12px 24px rgba(15, 118, 110, 0.16);
    }

    button:hover {
      transform: translateY(-1px);
    }

    button.secondary {
      background: #e8f3f2;
      color: var(--brand-dark);
      box-shadow: none;
    }

    #preview {
      min-height: 358px;
      display: grid;
      place-items: center;
      border: 1px dashed var(--line);
      border-radius: 16px;
      background: #fff;
      padding: 20px;
      text-align: center;
    }

    #qrCanvas {
      min-height: 300px;
      display: grid;
      place-items: center;
    }

    .preview-meta {
      width: 100%;
      margin-top: 16px;
      text-align: left;
      display: grid;
      gap: 8px;
      font-size: 14px;
      color: var(--muted);
      word-break: break-word;
    }

    .code-chip {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 10px;
      border-radius: 999px;
      background: #e8f3f2;
      color: var(--brand-dark);
      font-weight: 700;
      letter-spacing: 0.08em;
    }

    .status {
      min-height: 24px;
      margin-top: 8px;
      color: var(--muted);
      font-size: 14px;
    }

    .list {
      display: grid;
      gap: 12px;
    }

    .item {
      border: 1px solid var(--line);
      border-radius: 14px;
      padding: 16px;
      background: #fff;
    }

    .item strong {
      display: block;
      margin-bottom: 6px;
      font-size: 16px;
    }

    .item p {
      margin: 4px 0;
      color: var(--muted);
      font-size: 14px;
      word-break: break-word;
    }

    .item-actions {
      display: flex;
      gap: 10px;
      margin-top: 12px;
      flex-wrap: wrap;
    }

    .item-actions button {
      width: auto;
      margin-top: 0;
      padding-inline: 16px;
    }
  </style>
</head>
<body>
  <div class="page">
    <section class="hero">
      <h1>QR Code dinâmico com edição de destino</h1>
      <p>
        Aqui o QR não aponta direto para o link final. Ele aponta para um endereço fixo do sistema,
        então você consegue trocar o destino depois sem precisar gerar outra imagem.
      </p>
      <div class="notice">
        QR Codes antigos que foram gerados apontando direto para o link final não podem ser convertidos sem trocar o QR.
        A nova opção resolve isso para todos os QR Codes criados daqui para frente.
      </div>
    </section>

    <section class="grid">
      <div class="panel">
        <h2>Criar novo QR</h2>
        <p class="subtle">Cadastre um QR dinâmico e baixe a imagem. Depois você poderá alterar apenas o destino.</p>

        <label for="createLabel">Nome do QR</label>
        <input id="createLabel" type="text" placeholder="Ex.: Cardápio mesa 01">

        <label for="createTarget">Link de destino</label>
        <input id="createTarget" type="text" placeholder="https://seusite.com/pagina">

        <button type="button" id="createButton">Gerar QR dinâmico</button>
        <div class="status" id="createStatus"></div>
      </div>

      <div class="panel">
        <h2>Importar QR já cadastrado</h2>
        <p class="subtle">Informe o código do QR gerado neste sistema para carregar o cadastro e editar o destino.</p>

        <label for="importId">Código do QR</label>
        <input id="importId" type="text" placeholder="Ex.: 3FA92BCD">

        <button type="button" class="secondary" id="importButton">Carregar QR</button>

        <label for="editLabel">Nome do QR</label>
        <input id="editLabel" type="text" placeholder="Nome salvo">

        <label for="editTarget">Novo link de destino</label>
        <input id="editTarget" type="text" placeholder="https://novo-link.com">

        <button type="button" id="updateButton">Salvar novo destino</button>
        <div class="status" id="importStatus"></div>
      </div>
    </section>

    <section class="grid">
      <div class="panel">
        <h2>Pré-visualização</h2>
        <div id="preview">
          <div>
            <div id="qrCanvas">Nenhum QR carregado ainda.</div>
            <div class="preview-meta" id="previewMeta"></div>
            <button type="button" id="downloadButton" style="display:none;">Baixar QR</button>
          </div>
        </div>
      </div>

      <div class="panel">
        <h2>QR Codes cadastrados</h2>
        <p class="subtle">Lista dos QR dinâmicos disponíveis para reuso e edição.</p>
        <div class="list" id="qrList"></div>
      </div>
    </section>
  </div>

  <script>
    const apiUrl = "<?= htmlspecialchars(basename(__FILE__), ENT_QUOTES, 'UTF-8') ?>?api=1";
    const qrCanvas = document.getElementById("qrCanvas");
    const previewMeta = document.getElementById("previewMeta");
    const downloadButton = document.getElementById("downloadButton");
    let currentRecord = null;
    let qrCode = null;

    function setStatus(elementId, message, isError = false) {
      const node = document.getElementById(elementId);
      node.textContent = message;
      node.style.color = isError ? "#b91c1c" : "#4b5563";
    }

    function renderPreview(record) {
      currentRecord = record;
      qrCanvas.innerHTML = "";

      qrCode = new QRCodeStyling({
        width: 300,
        height: 300,
        data: record.redirect_url,
        margin: 8,
        dotsOptions: {
          color: "#111827",
          type: "rounded"
        },
        cornersSquareOptions: {
          color: "#0f766e",
          type: "extra-rounded"
        },
        backgroundOptions: {
          color: "#ffffff"
        }
      });

      qrCode.append(qrCanvas);
      previewMeta.innerHTML = `
        <span class="code-chip">${record.id}</span>
        <div><strong>Nome:</strong> ${escapeHtml(record.label)}</div>
        <div><strong>Destino atual:</strong> ${escapeHtml(record.target_url)}</div>
        <div><strong>URL fixa do QR:</strong> ${escapeHtml(record.redirect_url)}</div>
      `;
      downloadButton.style.display = "block";
    }

    function escapeHtml(value) {
      return String(value)
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#039;");
    }

    async function request(url, options = {}) {
      const response = await fetch(url, {
        headers: {
          "Content-Type": "application/json"
        },
        ...options
      });

      const payload = await response.json();
      if (!response.ok || !payload.success) {
        throw new Error(payload.message || "Erro ao processar a operacao.");
      }

      return payload;
    }

    async function loadList() {
      const payload = await request(apiUrl);
      const list = document.getElementById("qrList");

      if (!payload.records.length) {
        list.innerHTML = '<div class="item"><p>Nenhum QR dinamico cadastrado ainda.</p></div>';
        return;
      }

      list.innerHTML = payload.records.map((record) => `
        <div class="item">
          <strong>${escapeHtml(record.label)}</strong>
          <p><strong>Codigo:</strong> ${escapeHtml(record.id)}</p>
          <p><strong>Destino:</strong> ${escapeHtml(record.target_url)}</p>
          <div class="item-actions">
            <button type="button" data-load="${escapeHtml(record.id)}" class="secondary">Abrir</button>
          </div>
        </div>
      `).join("");

      list.querySelectorAll("[data-load]").forEach((button) => {
        button.addEventListener("click", () => loadRecord(button.dataset.load));
      });
    }

    async function createRecord() {
      const label = document.getElementById("createLabel").value.trim();
      const target = document.getElementById("createTarget").value.trim();

      setStatus("createStatus", "Salvando QR...");

      try {
        const payload = await request(apiUrl, {
          method: "POST",
          body: JSON.stringify({
            label,
            target_url: target
          })
        });

        renderPreview(payload.record);
        document.getElementById("importId").value = payload.record.id;
        document.getElementById("editLabel").value = payload.record.label;
        document.getElementById("editTarget").value = payload.record.target_url;
        setStatus("createStatus", "QR dinâmico criado com sucesso.");
        setStatus("importStatus", "QR carregado para edição.");
        await loadList();
      } catch (error) {
        setStatus("createStatus", error.message, true);
      }
    }

    async function loadRecord(id = null) {
      const code = (id || document.getElementById("importId").value).trim().toUpperCase();
      if (!code) {
        setStatus("importStatus", "Informe o código do QR para importar.", true);
        return;
      }

      setStatus("importStatus", "Carregando QR...");

      try {
        const payload = await request(`${apiUrl}&id=${encodeURIComponent(code)}`);
        renderPreview(payload.record);
        document.getElementById("importId").value = payload.record.id;
        document.getElementById("editLabel").value = payload.record.label;
        document.getElementById("editTarget").value = payload.record.target_url;
        setStatus("importStatus", "QR importado com sucesso.");
      } catch (error) {
        setStatus("importStatus", error.message, true);
      }
    }

    async function updateRecord() {
      const id = document.getElementById("importId").value.trim().toUpperCase();
      const label = document.getElementById("editLabel").value.trim();
      const target = document.getElementById("editTarget").value.trim();

      setStatus("importStatus", "Atualizando destino...");

      try {
        const payload = await request(apiUrl, {
          method: "PUT",
          body: JSON.stringify({
            id,
            label,
            target_url: target
          })
        });

        renderPreview(payload.record);
        setStatus("importStatus", "Destino atualizado sem alterar o QR.");
        await loadList();
      } catch (error) {
        setStatus("importStatus", error.message, true);
      }
    }

    downloadButton.addEventListener("click", () => {
      if (qrCode && currentRecord) {
        qrCode.download({
          name: `qrcode-${currentRecord.id}`,
          extension: "png"
        });
      }
    });

    document.getElementById("createButton").addEventListener("click", createRecord);
    document.getElementById("importButton").addEventListener("click", () => loadRecord());
    document.getElementById("updateButton").addEventListener("click", updateRecord);

    loadList().catch(() => {
      setStatus("createStatus", "Nao foi possivel carregar a lista inicial.", true);
    });
  </script>
</body>
</html>
