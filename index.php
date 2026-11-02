<?php
$API_KEY     = getenv('UNISAT_API_KEY');         
$DEV_ADDRESS = getenv('DEV_BTC_ADDRESS');        
$DEV_FEE     = 6000;                            

$ART_DIR     = __DIR__ . '/ready';               
$PENDING_DIR = __DIR__ . '/pending';             
$FEE_RATE    = 3;                                
$OUTPUT_VALUE= 546;                              

if (!is_dir($PENDING_DIR)) {
    mkdir($PENDING_DIR, 0775, true);
}

if (!$API_KEY) {
    die('Error: UNISAT_API_KEY environment variable not set.');
}
if (!$DEV_ADDRESS) {
    die('Error: DEV_BTC_ADDRESS environment variable not set.');
}

function list_art_files($dir) {
    if (!is_dir($dir)) return [];
    $all = scandir($dir);
    $files = [];
    foreach ($all as $f) {
        if ($f == '.' || $f == '..') continue;
        if ($f[0] === '.') continue;          // skip .keep, .gitkeep, etc.
        $p = $dir . '/' . $f;
        if (is_file($p)) $files[] = $f;
    }
    sort($files);
    return $files;
}

function file_mime($path) {
    if (!function_exists('finfo_open')) return 'application/octet-stream';
    $f = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($f, $path);
    finfo_close($f);
    return $mime ?: 'application/octet-stream';
}

$result = null;
$error  = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiveAddress = trim($_POST['receiveAddress'] ?? '');
    $selectedFile   = basename($_POST['file'] ?? '');
    
    if ($receiveAddress == '' || $selectedFile == '') {
        $error = 'Please choose a file and enter your receive address.';
    } else {
        $filePath = $ART_DIR . '/' . $selectedFile;
        if (!is_file($filePath)) {
            $error = 'Selected file not found on server.';
        } else {
            $mime    = file_mime($filePath);
            $data    = base64_encode(file_get_contents($filePath));
            $dataURL = "data:{$mime};base64,{$data}";
            $payload = [
                'receiveAddress' => $receiveAddress,
                'feeRate'        => $FEE_RATE,
                'outputValue'    => $OUTPUT_VALUE,
                'files'          => [[
                    'filename' => $selectedFile,
                    'dataURL'  => $dataURL
                ]],
                'devAddress'     => $DEV_ADDRESS,
                'devFee'         => (int)$DEV_FEE
            ];
            
            $ch = curl_init('https://open-api.unisat.io/v2/inscribe/order/create');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'Authorization: Bearer ' . $API_KEY
                ],
                CURLOPT_POSTFIELDS     => json_encode($payload)
            ]);
            $resp = curl_exec($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);
            if ($resp === false) {
                $error = 'cURL error: ' . $curlErr;
            } else {
                $json = json_decode($resp, true);
                if ($http >= 200 && $http < 300 && is_array($json)) {
                    $result = $json;

                    $from = $ART_DIR . '/' . $selectedFile;
                    $to   = $PENDING_DIR . '/' . $selectedFile;
                    if (is_file($from)) {
                        if (!rename($from, $to)) {
                            $error = "Order created, but failed to move file to pending.";
                        }
                    }
                } else {
                    $error = "HTTP $http response:\n" . $resp;
                }
            }
        }
    }
}

$files = list_art_files($ART_DIR);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Inscribe</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Bootstrap and Press Start 2P font stylesheets -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/press-start-2p@1.1.1/dist/press-start-2p.min.css" rel="stylesheet" />

<!-- Modern dark theme overrides -->
<style>
  :root {
    --bg-color: #121212;
    --text-color: #00ff99;
    --accent-color: #00cc77;
    --button-bg: #003322;
    --button-hover: #005544;
    --link-hover: #33ffaa;
  }
  html, body {
    background-color: var(--bg-color) !important;
    color: var(--text-color) !important;
    font-family: 'Press Start 2P', cursive, monospace !important;
    min-height: 100vh;
  }
  body {
    margin: 0;
    padding: 1rem;
    max-width: 720px;
    margin-left: auto;
    margin-right: auto;
    display: block;
  }
  /* Centered glowing header */
  h1 {
    text-align: center;
    font-size: 3.3rem;
    margin-top: 1.5rem;
    margin-bottom: 2rem;
    position: relative;
    z-index: 2;
    color: var(--text-color);
    text-shadow: 0 0 6px var(--accent-color), 0 0 12px var(--accent-color);
    letter-spacing: 1px;
  }
  h2, h3, h4, h5, h6, label, .form-label {
    color: var(--text-color) !important;
    font-family: 'Press Start 2P', monospace, cursive !important;
  }
  .card {
    background: #001a0a !important;
    border: 1px solid var(--accent-color) !important;
    border-radius: 12px !important;
    box-shadow: 0 4px 24px rgba(0,0,0,0.08);
    color: var(--text-color) !important;
  }
  .row {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
  }
  label, .form-label {
    margin:.5rem 0 .25rem;
  }
  input, select, button, textarea {
    font-size:1rem;
    padding:.6rem;
    border:1px solid #ccc;
    border-radius:10px;
    width:100%;
    background: #111 !important;
    color: var(--text-color) !important;
  }
  button, input[type=submit] {
    background: var(--button-bg) !important;
    color: #fff !important;
    cursor:pointer;
    border: none;
    border-radius: 6px;
    font-family: 'Press Start 2P', monospace;
    font-size: 0.9rem;
    transition: background-color 0.3s;
    margin-top: 1rem;
  }
  button:hover:not(:disabled), input[type=submit]:hover:not(:disabled) {
    background-color: var(--button-hover) !important;
  }
  button:disabled, input[type=submit]:disabled {
    opacity: 0.6;
    cursor: not-allowed;
  }
  a, a:visited {
    color: #00cc77;
    text-decoration: none;
    font-weight: 500;
    transition: color 0.3s;
  }
  a:hover, a:focus {
    color: var(--link-hover);
    text-decoration: underline;
  }
  pre {
    white-space: pre-wrap;
    background:#001a0a !important;
    border:1px solid var(--accent-color) !important;
    padding:1rem;
    border-radius:10px;
    color: var(--text-color) !important;
  }
  .muted, .text-muted {
    color:#33ffaa !important;
    font-size:.95rem;
  }
  @media (max-width: 600px) {
    body {
      padding: 1rem;
      min-width: unset;
    }
    .card {
      padding: 1rem;
    }
    h1 {
      font-size: 1rem;
      margin-bottom: 1.5rem;
    }
  }
</style>

</head>
<body>
<h1>Itchit Inscribe</h1>
<div class="card mb-3 p-3">
  <p class="muted">
    1) Pick a file from the server <code>ready/</code> folder.<br>
    2) Enter the Bitcoin address to receive the inscription (Taproot <code>bc1p...</code> recommended).<br>
    3) Submit to create an order. You’ll get a <strong>payAddress</strong> and total <strong>amount</strong> to send.
  </p>
</div>
<div class="card mb-3 p-3">
  <form method="post">
    <label for="file">Choose a file:</label>
    <select id="file" name="file" required>
      <option value="">-- Select a file from /ready --</option>
      <?php foreach ($files as $f): ?>
        <option value="<?php echo htmlspecialchars($f); ?>"><?php echo htmlspecialchars($f); ?></option>
      <?php endforeach; ?>
    </select>
    <label for="receiveAddress">Receive address (user):</label>
    <input id="receiveAddress" name="receiveAddress" placeholder="bc1p..." required>
    <button type="submit" class="btn btn-primary mt-3">Create Inscribe Order</button>
  </form>
</div>
<?php if ($error): ?>
  <div class="card border-danger mb-3 p-3">
    <h3 class="text-danger">Error</h3>
    <pre><?php echo htmlspecialchars($error); ?></pre>
  </div>
<?php endif; ?>
<?php if ($result): ?>
  <div class="card border-success mb-3 p-3">
    <h3 class="text-success">Order Created</h3>
    <?php
      $data = $result['data'] ?? null;
      if (is_array($data)) {
        $orderId    = $data['orderId']    ?? '';
        $payAddress = $data['payAddress'] ?? '';
        $amount     = $data['amount']     ?? '';
        echo "<p><strong>orderId:</strong> " . htmlspecialchars($orderId) . "</p>";
        echo "<p><strong>payAddress:</strong> " . htmlspecialchars($payAddress) . "</p>";
        echo "<p><strong>amount (sats):</strong> " . htmlspecialchars($amount) . "</p>";
        echo "<p class='muted'>Send exactly the <strong>amount</strong> to <strong>payAddress</strong> to start inscribing.</p>";
      }
    ?>
    <details style="margin-top:.5rem;">
      <summary>Full JSON response</summary>
      <pre><?php echo htmlspecialchars(json_encode($result, JSON_PRETTY_PRINT)); ?></pre>
    </details>
  </div>
<?php endif; ?>
<div class="card p-3">
  <h3>Notes</h3>
  <ul>
    <li>Please only select a file if you plan to pay</li>
    <li>Use a Taproot wallet for your receiving address</li>
    <li>Send your payment in a timely manner</li>
  </ul>
  <p class="muted">Please only send the payment amount in SATS no more no less</p>
</div>
</body>
</html>
