<?php
$API_KEY     = getenv('UNISAT_API_KEY');         
$DEV_ADDRESS = getenv('DEV_BTC_ADDRESS');        
$DEV_FEE     = 1000;                            

$PENDING_DIR = __DIR__ . '/pending';             
$OUTPUT_VALUE= 333;                              

if (!is_dir($PENDING_DIR)) {
    mkdir($PENDING_DIR, 0775, true);
}

if (!$API_KEY) { die('Error: UNISAT_API_KEY environment variable not set.'); }
if (!$DEV_ADDRESS) { die('Error: DEV_BTC_ADDRESS environment variable not set.'); }

function file_mime($path) {
    if (!function_exists('finfo_open')) return 'application/octet-stream';
    $f = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($f, $path);
    finfo_close($f);
    return $mime ?: 'application/octet-stream';
}

// Fetch BTC price in USD (CoinGecko free API)
function btc_usd() {
    $json = @file_get_contents('https://api.coingecko.com/api/v3/simple/price?ids=bitcoin&vs_currencies=usd');
    if ($json) {
        $data = json_decode($json, true);
        return $data['bitcoin']['usd'] ?? null;
    }
    return null;
}
$btcPriceUSD = btc_usd();

// Fetch recommended mempool fees
$fees = ['fastestFee'=>1,'halfHourFee'=>1,'hourFee'=>1];
$feeJson = @file_get_contents('https://mempool.space/api/v1/fees/recommended');
if($feeJson){ $fees = json_decode($feeJson,true); }

$result = null;
$error  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiveAddress = trim($_POST['receiveAddress'] ?? '');
    $feeRate        = (int)($_POST['feeRate'] ?? 1); // use user-selected fee rate

    if (empty($receiveAddress) || !isset($_FILES['file'])) {
        $error = 'Please drop a file and enter your receive address.';
    } else {
        $uploadedFile = $_FILES['file'];
        if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
            $error = 'File upload error: ' . $uploadedFile['error'];
        } else {
            $tmpPath   = $uploadedFile['tmp_name'];
            $filename  = basename($uploadedFile['name']);
            $mime      = file_mime($tmpPath);
            $data      = base64_encode(file_get_contents($tmpPath));
            $dataURL   = "data:{$mime};base64,{$data}";

            $payload = [
                'receiveAddress' => $receiveAddress,
                'feeRate'        => $feeRate,
                'outputValue'    => $OUTPUT_VALUE,
                'files'          => [[ 'filename'=>$filename, 'dataURL'=>$dataURL ]],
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
                CURLOPT_POSTFIELDS => json_encode($payload)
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

                    $to = $PENDING_DIR . '/' . $filename;
                    if (!move_uploaded_file($tmpPath, $to)) {
                        $error = "Order created, but failed to move file to pending.";
                    }
                } else {
                    $error = "HTTP $http response:\n" . $resp;
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Inscribe</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/press-start-2p@1.1.1/dist/press-start-2p.min.css" rel="stylesheet" />

<style>
:root {
  --bg-color: #121212;
  --text-color: #00ff99;
  --accent-color: #00cc77;
  --button-bg: #003322;
  --button-hover: #005544;
  --link-hover: #33ffaa;
}
html, body { background-color: var(--bg-color) !important; color: var(--text-color) !important; font-family:'Press Start 2P', cursive, monospace !important; min-height:100vh; }
body { margin:0; padding:1rem; max-width:720px; margin:auto; display:block; }
h1 { text-align:center; font-size:3.3rem; margin:1.5rem 0 2rem 0; color:var(--text-color); text-shadow:0 0 6px var(--accent-color),0 0 12px var(--accent-color); letter-spacing:1px; }
h2,h3,h4,h5,h6,label,.form-label { color:var(--text-color) !important; font-family:'Press Start 2P', monospace, cursive !important; }
.card { background:#001a0a !important; border:1px solid var(--accent-color) !important; border-radius:12px !important; box-shadow:0 4px 24px rgba(0,0,0,0.08); color:var(--text-color) !important; padding:1rem; margin-bottom:1rem; }
.dropbox { border:2px dashed var(--accent-color); border-radius:12px; padding:2rem; text-align:center; cursor:pointer; transition:background 0.3s, border-color 0.3s; background:#001a0a; min-height:60px; display:flex; align-items:center; justify-content:center; font-size:0.9rem; word-break:break-all; }
.dropbox.dragover { background:#003322; border-color:#00cc77; }
input[type=file] { display:none; }
input, select, button, textarea { font-size:1rem; padding:.6rem; border:1px solid #ccc; border-radius:10px; width:100%; background:#111 !important; color:var(--text-color) !important; }
button, input[type=submit] { background:var(--button-bg) !important; color:#fff !important; cursor:pointer; border:none; border-radius:6px; font-family:'Press Start 2P', monospace; font-size:0.9rem; transition:background-color 0.3s; margin-top:1rem; }
button:hover:not(:disabled), input[type=submit]:hover:not(:disabled) { background-color:var(--button-hover) !important; }
pre { white-space: pre-wrap; background:#001a0a !important; border:1px solid var(--accent-color) !important; padding:1rem; border-radius:10px; color:var(--text-color) !important; }
.muted,.text-muted { color:#33ffaa !important; font-size:.95rem; }
@media(max-width:600px) { body{padding:1rem;min-width:unset} .card{padding:1rem;} h1{font-size:1rem;margin-bottom:1.5rem;} }
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const dropbox = document.getElementById('dropbox');
  const fileInput = document.getElementById('file');

  function showFileName(file) { dropbox.innerText = file.name; }
  dropbox.addEventListener('click', () => fileInput.click());
  dropbox.addEventListener('dragover', e => { e.preventDefault(); dropbox.classList.add('dragover'); });
  dropbox.addEventListener('dragleave', e => { dropbox.classList.remove('dragover'); });
  dropbox.addEventListener('drop', e => {
    e.preventDefault(); dropbox.classList.remove('dragover');
    if(e.dataTransfer.files.length>0) { fileInput.files = e.dataTransfer.files; showFileName(e.dataTransfer.files[0]); }
  });
  fileInput.addEventListener('change', () => { if(fileInput.files.length>0) showFileName(fileInput.files[0]); });

  <?php if(!empty($result['data']['payAddress']) && !empty($result['data']['amount'])): ?>
  new QRCode(document.getElementById("qrcode"), {
    text: "bitcoin:<?php echo $result['data']['payAddress']; ?>?amount=<?php echo $result['data']['amount']/100000000; ?>",
    width:180, height:180, colorDark:"#00ff99", colorLight:"#001a0a", correctLevel: QRCode.CorrectLevel.H
  });
  <?php endif; ?>
});
</script>
</head>
<body>
<h1>Itchit Inscribe</h1>
<div class="card mb-3 p-3">
  <p class="muted">
    1) Drag & drop a file into the box below.<br>
    2) Enter the Bitcoin address to receive the inscription.<br>
    3) Optionally select fee rate (sats/vByte).<br>
    4) Submit to create an order. You’ll get a <strong>payAddress</strong> and total <strong>amount</strong> to send.
  </p>
</div>
<div class="card mb-3 p-3">
  <form method="post" enctype="multipart/form-data">
    <div id="dropbox" class="dropbox">Drop your file here or click to select</div>
    <input type="file" id="file" name="file" required>
    <label for="receiveAddress">Receive address (user):</label>
    <input id="receiveAddress" name="receiveAddress" placeholder="bc1p..." required>
    
    <label for="feeRate">Fee rate (sats/vByte):</label>
    <select id="feeRate" name="feeRate">
      <option value="<?= $fees['fastestFee'] ?>">Fast (<?= $fees['fastestFee'] ?>)</option>
      <option value="<?= $fees['halfHourFee'] ?>">Medium (<?= $fees['halfHourFee'] ?>)</option>
      <option value="<?= $fees['hourFee'] ?>">Slow (<?= $fees['hourFee'] ?>)</option>
      <option value="1">Custom 1 sat</option>
    </select>
    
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
    if(is_array($data)) {
      $orderId    = $data['orderId']    ?? '';
      $payAddress = $data['payAddress'] ?? '';
      $amount     = $data['amount']     ?? '';
      echo "<p><strong>orderId:</strong> " . htmlspecialchars($orderId) . "</p>";
      echo "<p><strong>payAddress:</strong> " . htmlspecialchars($payAddress) . "</p>";
      echo "<p><strong>total amount (sats):</strong> " . htmlspecialchars($amount) . "</p>";
      if($btcPriceUSD) {
          $amountUSD = round(($amount / 100000000) * $btcPriceUSD, 2);
          echo "<p><strong>total amount (USD):</strong> $" . htmlspecialchars($amountUSD) . "</p>";
      }
      echo "<p class='muted'>Send exactly the <strong>amount</strong> to <strong>payAddress</strong> to start inscribing.</p>";
    }
  ?>
  <div id="qrcode" style="margin-top:1rem;"></div>
  <details style="margin-top:.5rem;">
    <summary>Full JSON response</summary>
    <pre><?php echo htmlspecialchars(json_encode($result, JSON_PRETTY_PRINT)); ?></pre>
  </details>
</div>
<?php endif; ?>

<div class="card p-3">
  <h3>Notes</h3>
  <ul>
    <li>Please only drop a file if you plan to pay</li>
    <li>Use a Taproot wallet for your receiving address</li>
    <li>Send your payment in a timely manner</li>
  </ul>
  <p class="muted">Please only send the payment amount in SATS no more no less</p>
</div>
</body>
</html>
