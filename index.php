<?php
$API_KEY     = getenv('UNISAT_API_KEY');         
$DEV_ADDRESS = getenv('DEV_BTC_ADDRESS');        
$DEV_FEE     = 1000;                            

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
    $uploadedFile = $_FILES['userfile'] ?? null;

    if ($receiveAddress == '' || !$uploadedFile || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please upload a file and enter your receive address.';
    } else {
        $tmpPath = $uploadedFile['tmp_name'];
        $originalName = basename($uploadedFile['name']);
        $mime    = file_mime($tmpPath);
        $data    = base64_encode(file_get_contents($tmpPath));
        $dataURL = "data:{$mime};base64,{$data}";
        $payload = [
            'receiveAddress' => $receiveAddress,
            'feeRate'        => $FEE_RATE,
            'outputValue'    => $OUTPUT_VALUE,
            'files'          => [[
                'filename' => $originalName,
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
                // Move the uploaded file to pending folder for record keeping
                $to   = $PENDING_DIR . '/' . $originalName;
                if (!move_uploaded_file($tmpPath, $to)) {
                    $error = "Order created, but failed to move file to pending.";
                }
            } else {
                $error = "HTTP $http response:\n" . $resp;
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
<style>
  body{font-family:system-ui,Arial,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;}
  .card{border:1px solid #ddd;border-radius:12px;padding:1rem;margin-bottom:1rem}
  .row{display:flex;gap:0.75rem;flex-wrap:wrap}
  label{display:block;margin:.5rem 0 .25rem}
  input,select,button{font-size:1rem;padding:.6rem;border:1px solid #ccc;border-radius:10px;width:100%}
  button{cursor:pointer}
  pre{white-space:pre-wrap;background:#fafafa;border:1px solid #eee;padding:1rem;border-radius:10px}
  .muted{color:#666;font-size:.95rem}
</style>
</head>
<body>
<h1>Simple Inscribe</h1>
<div class="card">
  <p class="muted">
    1) Upload any file from your device.<br>
    2) Enter the Bitcoin address to receive the inscription (Taproot <code>bc1p...</code> recommended).<br>
    3) Submit to create an order. You’ll get a <strong>payAddress</strong> and total <strong>amount</strong> to send.
  </p>
</div>
<div class="card">
  <form method="post" enctype="multipart/form-data">
    <label for="userfile">Upload a file:</label>
    <input type="file" id="userfile" name="userfile" required>
    <label for="receiveAddress">Receive address (user):</label>
    <input id="receiveAddress" name="receiveAddress" placeholder="bc1p..." required>
    <button type="submit" style="margin-top:0.75rem;">Create Inscribe Order</button>
  </form>
</div>
<?php if ($error): ?>
  <div class="card">
    <h3>Error</h3>
    <pre><?php echo htmlspecialchars($error); ?></pre>
  </div>
<?php endif; ?>
<?php if ($result): ?>
  <div class="card">
    <h3>Order Created</h3>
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
<div class="card">
  <h3>Notes</h3>
  <ul>
    <li>Please only upload a file if you plan to pay</li>
    <li>Use a Taproot wallet for your receiving address</li>
    <li>Send your payment in a timely manner</li>
  </ul>
  <p class="muted">Please only send the payment amount in SATS no more no less</p>
</div>
</body>
</html>