<?php
session_start();
require_once __DIR__ . '/../config/db.php'; 

// Check if passenger is logged in
if (!isset($_SESSION['passenger_id']) && !(isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'passenger' && isset($_SESSION['user_id']))) {
    header("Location: ../public/login.php");
    exit;
}

$pid = isset($_SESSION['passenger_id']) ? (int)$_SESSION['passenger_id'] : (int)$_SESSION['user_id'];

// Ensure ticket_code column exists
if (!function_exists('ensure_ticket_code_column')) {
    function ensure_ticket_code_column(PDO $pdo) {
        $col = $pdo->query("SHOW COLUMNS FROM `tickets` LIKE 'ticket_code'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE `tickets` ADD COLUMN `ticket_code` VARCHAR(10) NULL UNIQUE AFTER `id`");
        }
    }
}

// Generate unique ticket code
if (!function_exists('generate_unique_ticket_code')) {
    function generate_unique_ticket_code(PDO $pdo, $length = 6) {
        $tries = 0;
        $maxTries = 30;
        do {
            if ($length === 6) {
                $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } else {
                $bytes = random_bytes(ceil($length/2));
                $code = strtoupper(substr(bin2hex($bytes), 0, $length));
            }
            $stmt = $pdo->prepare("SELECT id FROM tickets WHERE ticket_code = ? LIMIT 1");
            $stmt->execute([$code]);
            $exists = (bool)$stmt->fetchColumn();
            $tries++;
        } while ($exists && $tries < $maxTries);

        if ($exists) {
            $code = strtoupper(substr(hash('sha256', uniqid('', true)), 0, $length));
        }
        return $code;
    }
}

// AJAX Controller
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    switch ($_POST['action']) {
        case 'overview':
            $stmt = $pdo->prepare("
                SELECT 
                  p.wallet_balance,
                  COUNT(t.id) total,
                  SUM(t.status='active') active,
                  SUM(t.status='used') used
                FROM passengers p
                LEFT JOIN tickets t ON p.id=t.passenger_id
                WHERE p.id=?
                GROUP BY p.id
            ");
            $stmt->execute([$pid]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$res) $res = ['wallet_balance'=>0,'total'=>0,'active'=>0,'used'=>0];
            echo json_encode($res);
            break;

        case 'book':
            $route = trim($_POST['route'] ?? '');
            if ($route === '') {
                echo json_encode(['error'=>'Select a route']);
                exit;
            }

            // FETCH FARE FROM DATABASE (FIX)
            $stmt = $pdo->prepare( "SELECT fare FROM routes WHERE route_name = ? AND status = 'active'"
            );
            $stmt->execute([$route]);
            $routeRow = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$routeRow) {
                echo json_encode(['error' => 'Route not found or inactive']);
                exit;
            }

            $fare = (float) $routeRow['fare'];

            try {
                ensure_ticket_code_column($pdo);
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("SELECT wallet_balance, status FROM passengers WHERE id = ? FOR UPDATE");
                $stmt->execute([$pid]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) { $pdo->rollBack(); echo json_encode(['error'=>'Passenger not found']); exit; }
                if ($row['status'] !== 'active') { $pdo->rollBack(); echo json_encode(['error'=>'Account not active']); exit; }
                $wallet = (float)$row['wallet_balance'];
                if ($wallet < $fare) { $pdo->rollBack(); echo json_encode(['error'=>'Insufficient balance']); exit; }

                $insertAttempts = 0; $maxInsertAttempts = 6; $ticket_id = null; $ticket_code = null;
                while ($insertAttempts < $maxInsertAttempts) {
                    $ticket_code = generate_unique_ticket_code($pdo, 6);
                    try {
                        $stmt = $pdo->prepare("INSERT INTO tickets (ticket_code, passenger_id, route, fare, status) VALUES (?,?,?,?, 'active')");
                        $stmt->execute([$ticket_code, $pid, $route, $fare]);
                        $ticket_id = (int)$pdo->lastInsertId();
                        break;
                    } catch (PDOException $e) {
                        $errInfo = $e->errorInfo ?? null;
                        $mysqlErrNo = is_array($errInfo) && isset($errInfo[1]) ? (int)$errInfo[1] : 0;
                        if ($mysqlErrNo === 1062) { $insertAttempts++; continue; }
                        throw $e;
                    }
                }
                if ($ticket_id === null) { $pdo->rollBack(); echo json_encode(['error'=>'Booking failed']); exit; }

                $stmt = $pdo->prepare("UPDATE passengers SET wallet_balance = wallet_balance - ? WHERE id = ?");
                $stmt->execute([$fare, $pid]);
                $stmt = $pdo->prepare("INSERT INTO wallet_transactions (passenger_id, amount, type, reference) VALUES (?,?, 'debit', ?)");
                $stmt->execute([$pid, $fare, "ticket:{$ticket_code}"]);
                $pdo->commit();

                echo json_encode(['success'=>true,'ticket_code'=>$ticket_code,'ticket_id'=>$ticket_id,'route'=>$route,'fare'=>number_format($fare,2,'.','')]);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log("Booking failed for passenger {$pid}: " . $e->getMessage());
                echo json_encode(['error'=>'Booking failed']);
            }
            break;

        case 'tickets':
            $stmt = $pdo->prepare("SELECT id, ticket_code, passenger_id, driver_id, trip_id, route, fare, status, created_at FROM tickets WHERE passenger_id = ? ORDER BY id DESC");
            $stmt->execute([$pid]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'wallet':
            $stmt = $pdo->prepare("SELECT wallet_balance FROM passengers WHERE id = ?");
            $stmt->execute([$pid]);
            echo json_encode(['balance'=>(float)$stmt->fetchColumn()]);
            break;

        case 'topup':
            $amt = (float)($_POST['amount'] ?? 0);
            if ($amt <= 0) { echo json_encode(['error'=>'Invalid amount']); exit; }
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE passengers SET wallet_balance = wallet_balance + ? WHERE id = ?")->execute([$amt, $pid]);
                $pdo->prepare("INSERT INTO wallet_transactions (passenger_id, amount, type, reference) VALUES (?,?, 'topup', ?)")->execute([$pid, $amt, null]);
                $pdo->commit();
                echo json_encode(['success'=>true]);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                echo json_encode(['error'=>'Top up failed']);
            }
            break;

        case 'transactions':
            $stmt = $pdo->prepare("SELECT id, amount, type, reference, created_at FROM wallet_transactions WHERE passenger_id = ? ORDER BY id DESC");
            $stmt->execute([$pid]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'profile':
            $stmt = $pdo->prepare("SELECT name,email,phone FROM passengers WHERE id = ?");
            $stmt->execute([$pid]);
            echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
            break;

        case 'save_profile':
            $name = trim($_POST['name'] ?? '');
            if ($name === '') { echo json_encode(['error'=>'Invalid name']); exit; }
            $pdo->prepare("UPDATE passengers SET name=? WHERE id=?")->execute([$name, $pid]);
            echo json_encode(['success'=>true]);
            break;

        case 'change_password':
            $oldRaw = $_POST['old'] ?? '';
            $newRaw = $_POST['new'] ?? '';
            if (strlen($newRaw) < 6) { echo json_encode(['error'=>'Password too short']); exit; }

            $stmt = $pdo->prepare("SELECT password FROM passengers WHERE id = ?");
            $stmt->execute([$pid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || !password_verify($oldRaw, $row['password'])) {
                echo json_encode(['error'=>'Old password incorrect']); exit;
            }
            $newHash = password_hash($newRaw, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE passengers SET password=? WHERE id=?")->execute([$newHash, $pid]);
            echo json_encode(['success'=>true]);
            break;

        case 'logout':
            session_destroy();
            echo json_encode(['success'=>true]);
            break;

        default:
            echo json_encode(['error'=>'Unknown action']);
            break;
    }
    exit;
}
?>

<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>BUK Shuttle — Passenger</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --primary:#5bb0f0;
  --bg:#f2f8ff;
  --muted:#6b7280;
  --card:#ffffff;
  --radius:14px;
  --nav-h:72px;
  --max-w:1100px;
}

/* RESET + BASE */
*{box-sizing:border-box}
html,body{width:100%;overflow-x:hidden}
body{
  margin:0;
  font-family:Poppins,system-ui,-apple-system,Segoe UI,Roboto,Arial;
  background:var(--bg);
  color:#0f172a;
  line-height:1.45;
}

/* HEADER */
header{
  background:linear-gradient(180deg,var(--primary),#4daae6);
  color:#fff;
  padding:12px 14px;
  position:sticky;
  top:0;
  z-index:90;
}
header > div{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
  flex-wrap:wrap;
}
.header-actions{
  display:flex;
  gap:8px;
  align-items:center;
  flex-wrap:wrap;
}

/* MAIN */
main{
  max-width:var(--max-w);
  margin:auto;
  padding:14px 14px calc(var(--nav-h) + 20px);
}

/* TYPOGRAPHY */
h3,h4{margin:0 0 6px}
.small{font-size:.85rem;color:var(--muted)}
.value{
  font-weight:700;
  font-size:1.35rem;
  color:var(--primary);
}

/* CARDS */
.card{
  background:var(--card);
  border-radius:var(--radius);
  padding:16px;
  box-shadow:0 8px 22px rgba(0,0,0,.08);
}
.cards{
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
  gap:14px;
}

/* FORMS */
label{display:block;margin-top:8px}
input,select{
  width:100%;
  padding:10px 12px;
  border-radius:10px;
  border:1px solid #ddd;
  font-size:0.95rem;
}
input:focus,select:focus{
  outline:none;
  border-color:var(--primary);
}

/* FORM LAYOUT */
.form-row{
  display:flex;
  gap:12px;
  flex-wrap:wrap;
}
.form-col{flex:1;min-width:160px}

/* BUTTONS */
.btn{
  padding:10px 14px;
  border-radius:10px;
  border:0;
  font-weight:600;
  cursor:pointer;
  white-space:nowrap;
}
.btn.primary{background:var(--primary);color:#fff}
.btn.danger{background:#dc3545;color:#fff}
.btn:disabled{opacity:.6;cursor:not-allowed}



#overview .btn {
  padding:6px 10px;        
  font-size:0.8rem;        
  border-radius:6px;      
}

@media(max-width:640px){
  #overview .btn {
    padding:2px 2px;
    font-size:0.75rem;
  }
}


/* TABLES */
.table-responsive{
  width:100%;
  overflow-x:auto;
  -webkit-overflow-scrolling:touch;
}
.table{
  width:100%;
  border-collapse:collapse;
  min-width:520px;
}
.table th,.table td{
  padding:10px;
  text-align:left;
  border-bottom:1px solid rgba(0,0,0,.06);
  font-size:0.9rem;
}
.table th{
  background:#f3f7fb;
  font-weight:600;
}

/* QR BUTTON */
.qr-btn{
  padding:6px 10px;
  border-radius:8px;
  border:0;
  background:var(--primary);
  color:#fff;
  font-size:0.85rem;
}

/* PAGES */
.page{display:none}
.page.active{display:block}

/* BOTTOM NAV */
.bottom-nav{
  position:fixed;
  bottom:0;
  left:0;
  right:0;
  height:var(--nav-h);
  display:flex;
  background:#fff;
  border-top:1px solid #e5e7eb;
}
.bottom-nav button{
  flex:1;
  background:none;
  border:0;
  font-size:.85rem;
  font-weight:600;
  color:#6b7280;
}
.bottom-nav button.active{color:var(--primary)}

/* MODAL */
.modal-app{
  display:none;
  position:fixed;
  inset:0;
  background:rgba(2,6,23,.45);
  align-items:center;
  justify-content:center;
  padding:12px;
  z-index:200;
}
.modal-app.open{display:flex}
.modal-dialog-app{
  width:100%;
  max-width:520px;
  background:#fff;
  border-radius:14px;
  padding:16px;
  max-height:88vh;
  overflow:auto;
}

/* MOBILE HARDENING */
@media(max-width:640px){
  header > div{flex-direction:column;align-items:flex-start}
  .header-actions{width:100%;justify-content:space-between}
  .cards{grid-template-columns:repeat(2,1fr)}
  .value{font-size:1.15rem}
  .btn{width:100%}
}

@media(max-width:640px){
  header .header-actions #headerLogout {
    display: none;
  }
}


@media(max-width:420px){
  body{font-size:14px}
  .cards{grid-template-columns:1fr}
  .table{min-width:460px}
  .bottom-nav button{font-size:.75rem}
}


/* Overview card top-right button container */
#overview .topbar + .cards + .card > div > button {
  padding:8px 12px;
  font-size:0.85rem;
  border-radius:8px;
}

/* Make the 'See All' button smaller on smaller screens */
@media(max-width:640px){
  #overview .card > div > button {
    padding:4px 8px;
    font-size:0.75rem;
    width:auto; /* shrink to fit content */
  }
  #overview .card > div {
    flex-wrap:wrap; /* allow wrapping so button doesn't overflow */
    justify-content:flex-start; /* optional: align left */
  }
}

</style>
</head>
<body>
<header>
  <div style="display:flex;align-items:center;justify-content:space-between;max-width:1100px;margin:auto;">
    <div style="font-weight:700">BUK Shuttle — Passenger</div>
    <div class="header-actions">
      <div class="small" id="headerWallet" style="font-weight:700">Wallet: ₦0.00</div>
      <button class="btn ghost" id="headerLogout" style="background:transparent;border:1px solid rgba(255,255,255,0.2);color:#fff">Logout</button>
    </div>
  </div>
</header>
<main>
<section id="overview" class="page active">
  <div class="topbar">
    <h3>Overview</h3>
    <div class="small">Welcome — manage your rides and wallet here</div>
  </div>

  <div class="cards" style="margin-top:12px">
    <div class="card">
  <div class="small" style="display:flex;justify-content:space-between;align-items:center">
    <span>Wallet</span>
    <button id="toggleWallet" style="border:none;background:none;cursor:pointer">👁️</button>
  </div>
  <div class="value" id="ov-wallet">₦0</div>
</div>
    <div class="card"><div class="small">Active</div><div class="value" id="ov-active">0</div></div>
    <div class="card"><div class="small">Used</div><div class="value" id="ov-used">0</div></div>
    <div class="card"><div class="small">Total</div><div class="value" id="ov-total">0</div></div>
  </div>

  <div class="card" style="margin-top:18px">
  <div style="display:flex;justify-content:space-between;align-items:center">
    <h4 style="margin:0">Recent Transactions</h4>
    <button class="btn" onclick="goToWallet()">See All</button>
  </div>
  <div id="recentTx" class="small" style="margin-top:12px">Loading...</div>
</div>

</section>


<section id="book" class="page">
  <h3>Book Ride</h3>

  <div class="card" style="margin-top:12px">
    <div class="form-row" style="align-items:center;">
      <div class="form-col">
        <label class="small">Route</label>
        <select id="route" aria-label="Select route">
          <option value="">Select route</option>
          <option value="AKTH → New Site" data-fare="350">AKTH → New Site</option>
          <option value="AKTH → Old Site" data-fare="300">AKTH → Old Site</option>
          <option value="New Site → AKTH" data-fare="350">New Site → AKTH</option>
          <option value="Old Site → AKTH" data-fare="300">Old Site → AKTH</option>

        </select>
      </div>
      <div style="width:140px">
        <label class="small">Fare</label>
        <!-- <div style="margin-top:6px" id="fareDisplay">₦200.00</div> -->
      </div>
    </div>

    <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
      <button class="btn primary" id="buy">Buy Ticket</button>
      <button class="btn" id="openTopup" onclick="goToWallet()">Top Up Wallet</button>
      <div id="bookMsg" class="small" style="margin-left:auto"></div>
    </div>
    <div style="margin-top:14px" id="lastTicketPreview"></div>
  </div>
</section>

<section id="tickets" class="page">
  <h3>My Tickets</h3>
  <div class="table-responsive card" style="margin-top:12px;padding:12px">
    <table class="table" id="ticketsTable" aria-describedby="ticketsDesc">
      <thead><tr><th>S/N</th><th>Ticket Code</th><th>Route</th><th>Status</th><th>Fare</th><th>Date</th><th>Action</th></tr></thead>
      <tbody id="ticketsBody"><tr><td colspan="7">Loading...</td></tr></tbody>
    </table>
  </div>
</section>

<section id="wallet" class="page">
  <h3>Wallet</h3>
  <div class="card" style="margin-top:12px">
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
      <div style="flex:1">
        <div class="small">Balance</div>
        <div class="value" id="walletBal">₦0</div>
      </div>
      <div style="width:220px">
        <label class="small">Top up amount</label>
        <input id="topAmt" type="number" placeholder="Amount" min="50" step="0.01" aria-label="Top up amount">
        <button class="btn primary" id="topup" style="margin-top:8px;width:100%">Top Up</button>
      </div>
    </div>

    <h4 style="margin-top:16px">Transactions</h4>
    <div class="table-responsive">
      <table class="table" id="txTable" aria-describedby="transactionsDesc">
        <thead><tr><th>Type</th><th>Amount</th><th>Reference</th><th>Date</th></tr></thead>
        <tbody id="txBody"><tr><td colspan="4">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>
</section>

<section id="profile" class="page">
  <h3>Profile</h3>
  <div class="card" style="margin-top:12px">
    <label class="small">Name</label>
    <input id="name" type="text" placeholder="Your name" aria-label="Name">
    <label class="small" style="margin-top:8px">Email</label>
    <input id="email" type="email" disabled aria-label="Email">
    <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
      <button class="btn primary" id="saveProfile">Save</button>
      <button class="btn" id="openChangePwd">Change Password</button>
      <button class="btn danger" id="logout">Logout</button>
    </div>
  </div>
</section>
</main>

<nav class="bottom-nav" role="navigation" aria-label="Primary">
  <button data-p="overview" class="active">Overview</button>
  <button data-p="book">Book</button>
  <button data-p="tickets">Tickets</button>
  <button data-p="wallet">Wallet</button>
  <button data-p="profile">Profile</button>
</nav>
<div id="appModal" class="modal-app" aria-hidden="true" role="dialog" aria-modal="true">
  <div class="modal-dialog-app" role="document">
    <div id="appModalContent"></div>
    <div style="text-align:right;margin-top:12px">
      <button id="appModalClose" class="btn ghost">Close</button>
    </div>
  </div>
</div>

<script>
const qs=s=>document.querySelector(s);
const qsa=s=>document.querySelectorAll(s);
const send=(d)=>fetch("dashboard.php",{method:"POST",body:new URLSearchParams(d)}).then(r=>r.json());

/* Modal helpers (message / confirm / prompt) */
function showModal(html){
  const modal = document.getElementById('appModal');
  document.getElementById('appModalContent').innerHTML = html;
  modal.classList.add('open');
  modal.setAttribute('aria-hidden','false');
}
function hideModal(){
  const modal = document.getElementById('appModal');
  modal.classList.remove('open');
  modal.setAttribute('aria-hidden','true');
}
document.getElementById('appModalClose').addEventListener('click', hideModal);

/* Convenience modal wrappers returning Promises */
function showMessage(message, opts={}) {
  // opts.color -> 'green' or 'red'
  const color = opts.color || 'black';
  const html = `<div style="color:${color}">${message}</div>`;
  showModal(html);
  return Promise.resolve();
}
function showConfirm(message){
  return new Promise(resolve=>{
    const html = `<div style="margin-bottom:12px">${escapeHTML(message)}</div>
      <div style="display:flex;justify-content:flex-end">
        <button id="modalOk" class="btn primary">OK</button>
      </div>`;
    showModal(html);
    setTimeout(()=>{
      document.getElementById('modalOk').onclick = ()=>{ hideModal(); resolve(true); };
    },20);
  });
}

function showPrompt(label, {placeholder='', type='text'} = {}){
  return new Promise(resolve=>{
    const inputType = type === 'password' ? 'password' : 'text';
    const html = `<div><label style="font-weight:700">${escapeHTML(label)}</label><input id="modalPromptInput" type="${inputType}" placeholder="${escapeHTML(placeholder)}" style="width:100%;padding:8px;margin-top:8px;border-radius:6px;border:1px solid #ddd"></div>
      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px">
        <button id="modalPromptOk" class="btn primary">OK</button>
        <button id="modalPromptCancel" class="btn">Cancel</button>
      </div>`;
    showModal(html);
    setTimeout(()=>{
      const ok = document.getElementById('modalPromptOk');
      const cancel = document.getElementById('modalPromptCancel');
      ok.onclick = ()=>{ const v=document.getElementById('modalPromptInput').value; hideModal(); resolve(v); };
      cancel.onclick = ()=>{ hideModal(); resolve(null); };
      // focus input
      document.getElementById('modalPromptInput').focus();
    },20);
  });
}

/* Utility to safely escape HTML */
function encodeHTML(s){ return String(s).replace(/[&<>"']/g, function(m){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]; }); }
function escapeHTML(s){ return encodeHTML(s); }

/* Server-side QR generator integration:
   This function builds an <img> pointing to public/qrcode.php and wires the download button.
*/
function generateQRCodeAndWireDownload(targetEl, payload, downloadBtn, filename='ticket.png', ticketIdEl=null){
  // encode payload for URL
  const encoded = encodeURIComponent(payload);
  const url = '../public/qrcode.php?data=' + encoded + '&size=220';

  // clear and append image
  targetEl.innerHTML = '';
  const img = document.createElement('img');
  img.alt = 'QR';
  img.width = 220;
  img.height = 220;
  img.style.borderRadius = '6px';
  img.style.background = '#fff';
  img.style.objectFit = 'contain';
  img.style.maxWidth = '100%';
  img.src = url;

  img.onerror = function(){
    // if image fails, show payload fallback
    targetEl.innerHTML = '';
    const pre = document.createElement('pre');
    pre.textContent = payload;
    pre.style.padding = '12px';
    pre.style.background = '#f3f6fb';
    pre.style.borderRadius = '8px';
    pre.style.whiteSpace = 'pre-wrap';
    pre.style.wordBreak = 'break-all';
    targetEl.appendChild(pre);
    if (downloadBtn) {
      downloadBtn.onclick = function(){ navigator.clipboard?.writeText(payload).then(()=>showMessage('Payload copied', {color:'green'})).catch(()=>showMessage('Copy not supported', {color:'red'})); };
    }
    if (ticketIdEl) ticketIdEl.textContent = ticketIdEl.textContent + ' (QR unavailable)';
  };

  targetEl.appendChild(img);

  if (downloadBtn) {
    downloadBtn.onclick = async function(){
      try {
        const resp = await fetch(url, {mode: 'same-origin'});
        if (!resp.ok) throw new Error('Image fetch failed');
        const blob = await resp.blob();
        const blobUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = blobUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(blobUrl);
      } catch (err) {
        console.warn('Download failed', err);
        navigator.clipboard?.writeText(payload).then(()=>showMessage('Payload copied (paste to validate)', {color:'green'})).catch(()=>showMessage('Copy not supported', {color:'red'}));
      }
    };
  }
}

/* Bottom Navigation */
qsa(".bottom-nav button").forEach(b=>{
  b.onclick=()=>{
    qsa(".page").forEach(p=>p.classList.remove("active"));
    qsa(".bottom-nav button").forEach(x=>x.classList.remove("active"));
    qs("#"+b.dataset.p).classList.add("active");
    b.classList.add("active");
    if (b.dataset.p === 'tickets') loadTickets();
    if (b.dataset.p === 'wallet') { loadWallet(); loadTransactions(); }
    if (b.dataset.p === 'overview') loadOverview();
  };
});

/* Overview tab */
function loadOverview(){
 send({action:'overview'}).then(d=>{
 const walletVal = "₦"+(Number(d.wallet_balance).toFixed(2) || "0.00");
loadRecentTransactions();
 qs("#ov-wallet").dataset.real = walletVal;
qs("#ov-wallet").textContent = walletVisible ? walletVal : "₦****";
  qs("#ov-active").textContent=d.active || 0;
  qs("#ov-used").textContent=d.used || 0;
  qs("#ov-total").textContent=d.total || 0;
  qs("#headerWallet").textContent = "Wallet: ₦" + (Number(d.wallet_balance).toFixed(2) || "0.00");
  qs("#fareDisplay").textContent = "₦200.00"; // if fare becomes dynamic, set here
 });
}

/* Book tab*/
qs("#buy").onclick=()=>{
 const route = qs("#route").value;
 if(!route){ qs("#bookMsg").textContent = "Please select a route."; qs("#bookMsg").style.color='red'; return; }
 qs("#buy").disabled = true;
 qs("#bookMsg").textContent = "Processing...";
 send({action:'book',route:route})
 .then(async r=>{
   qs("#buy").disabled = false;
   if(r.success){
     // show ticket modal with QR and visible ticket code
     const ticketCode = r.ticket_code || r.ticket_id; // prefer ticket_code
     const html = `
       <h3 style="margin:0 0 8px 0">Ticket Purchased</h3>
       <div style="font-weight:700;margin-bottom:6px">Ticket Code: <span id="modalTicketId">${encodeHTML(ticketCode)}</span>
         <button id="copyTicketId" class="btn" style="margin-left:8px;padding:6px;border-radius:6px">Copy Code</button>
       </div>
       <div style="margin-bottom:6px">Route: ${encodeHTML(r.route)}</div>
       <div style="margin-bottom:6px">Fare: ₦${Number(r.fare).toFixed(2)}</div>
       <div id="qrcode" style="margin:12px 0;display:flex;justify-content:center"></div>
       <div style="text-align:center;margin-top:6px">
         <button id="downloadQr" class="qr-btn">Download QR</button>
       </div>
     `;
     showModal(html);

     // generate QR payload and wire download when qrcode created
     setTimeout(()=>{
       const payloadObj = {ticket_code:ticketCode,route:r.route,fare:r.fare};
       const payload = JSON.stringify(payloadObj);
       const qEl = document.getElementById('qrcode');
       const downloadBtn = document.getElementById('downloadQr');
       const ticketIdEl = document.getElementById('modalTicketId');
       generateQRCodeAndWireDownload(qEl, payload, downloadBtn, 'ticket_'+ticketCode+'.png', ticketIdEl);

       // allow you to copy the ticket code
       document.getElementById('copyTicketId').onclick = function(){
         navigator.clipboard?.writeText(String(ticketCode)).then(()=>showMessage('Ticket code copied', {color:'green'})).catch(()=>{ showMessage('Copy not supported', {color:'red'}); });
       };
     }, 40);

     // refresh 
     loadOverview(); loadTickets(); loadTransactions(); // update wallet & tickets
     qs("#bookMsg").textContent = "Ticket purchased.";
     qs("#bookMsg").style.color = "green";
   } else {
     qs("#bookMsg").textContent = r.error || 'Error';
     qs("#bookMsg").style.color = 'red';
     showModal('<div style="color:#b00020">'+(r.error || 'Error')+'</div>');
   }
 });
};

/* Tickets tab */
function loadTickets(){
 send({action:'tickets'}).then(rows=>{
  const body = qs('#ticketsBody');
  if(!rows || rows.length===0){
    body.innerHTML='<tr><td colspan="7">No tickets</td></tr>';
    return;
  }
  let sn=0;
  body.innerHTML = rows.map(t=>{
    sn++;
    const date = new Date(t.created_at || Date.now()).toLocaleString();
    const fare = Number(t.fare).toFixed(2);
    const status = encodeHTML(t.status);
    const displayCode = t.ticket_code ? encodeHTML(t.ticket_code) : t.id;
    return `<tr>
      <td>${sn}</td>
      <td>${displayCode}</td>
      <td>${encodeHTML(t.route)}</td>
      <td>${status}</td>
      <td>₦${fare}</td>
      <td>${date}</td>
      <td>
        <button class="qr-btn view-qr" data-code="${encodeURIComponent(displayCode)}" data-route="${encodeURIComponent(t.route)}" data-fare="${fare}">View QR</button>
      </td>
    </tr>`;
  }).join('');
  // attach handlers for View QR
  document.querySelectorAll('#ticketsBody .view-qr').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      const code = decodeURIComponent(btn.dataset.code);
      const route = decodeURIComponent(btn.dataset.route);
      const fare = btn.dataset.fare;
      const html = `
        <h3 style="margin:0 0 8px 0">Ticket</h3>
        <div style="font-weight:700;margin-bottom:6px">Ticket Code: <span id="modalTicketId">${encodeHTML(code)}</span>
          <button id="copyTicketId" class="btn" style="margin-left:8px;padding:6px;border-radius:6px">Copy Code</button>
        </div>
        <div style="margin-bottom:6px">Route: ${encodeHTML(route)}</div>
        <div style="margin-bottom:6px">Fare: ₦${Number(fare).toFixed(2)}</div>
        <div id="qrcode" style="margin:12px 0;display:flex;justify-content:center"></div>
        <div style="text-align:center;margin-top:6px">
          <button id="downloadQr" class="qr-btn">Download QR</button>
        </div>
      `;
      showModal(html);
      setTimeout(()=>{
        const payloadObj = {ticket_code:code,route:route,fare:fare};
        const payload = JSON.stringify(payloadObj);
        const qEl = document.getElementById('qrcode');
        const downloadBtn = document.getElementById('downloadQr');
        const ticketIdEl = document.getElementById('modalTicketId');
        generateQRCodeAndWireDownload(qEl, payload, downloadBtn, 'ticket_'+code+'.png', ticketIdEl);

        document.getElementById('copyTicketId').onclick = function(){
          navigator.clipboard?.writeText(String(code)).then(()=>showMessage('Ticket code copied', {color:'green'})).catch(()=>{ showMessage('Copy not supported', {color:'red'}); });
        };
      },40);
    });
  });
 });
}

/* Wallet tab */
function loadWallet(){
 send({action:'wallet'}).then(d=>qs("#walletBal").textContent="₦"+(Number(d.balance).toFixed(2)||"0.00"));
}
qs("#topup").onclick=()=>{
 const amt = qs("#topAmt").value;
 if(!amt || Number(amt) <= 0){ showModal('<div style="color:#b00020">Enter a valid amount</div>'); return; }
 qs("#topup").disabled = true;
 send({action:'topup',amount:amt}).then(r=>{
   qs("#topup").disabled = false;
   if(r.success){ loadWallet(); loadTransactions(); showMessage('Top up successful', {color:'green'}); }
   else showMessage(r.error || 'Error', {color:'red'});
 });
};

/* Transactions tab */
function loadTransactions(){
 send({action:'transactions'}).then(rows=>{
  const body = qs('#txBody');
  if(!rows || rows.length===0){
    body.innerHTML = '<tr><td colspan="4">No transactions</td></tr>';
    return;
  }
  body.innerHTML = rows.map(t=>{
    const date = new Date(t.created_at).toLocaleString();
    const amount = Number(t.amount).toFixed(2);
    return `<tr>
      <td style="text-transform:capitalize">${encodeHTML(t.type)}</td>
      <td>₦${amount}</td>
      <td>${encodeHTML(t.reference || '-')}</td>
      <td>${date}</td>
    </tr>`;
  }).join('');
 });
}

/* Profile tab */
function loadProfile(){
 send({action:'profile'}).then(p=>{
  qs("#name").value=p.name;
  qs("#email").value=p.email;
 });
}
qs("#saveProfile").onclick=()=>{
 send({action:'save_profile',name:qs("#name").value}).then(r=>{ if(r.success) showMessage('Profile saved', {color:'green'}); else showMessage(r.error || 'Error', {color:'red'}); });
};

/* Change password modal */
qs("#openChangePwd").addEventListener('click', async ()=>{
  const oldp = await showPrompt('Old password', {type:'password'});
  if (oldp === null) return;
  const newp = await showPrompt('New password (min 6 chars)', {type:'password'});
  if (newp === null) return;
  if(newp.length < 6){ showMessage('New password too short', {color:'red'}); return; }
  showMessage('Processing...');
  send({action:'change_password', old:oldp, new:newp}).then(r=>{
    if(r.success){ showMessage('Password changed', {color:'green'}); }
    else { showMessage(r.error || 'Error', {color:'red'}); }
  });
});

/* Logout handling */
qs("#logout").onclick=()=>{ send({action:'logout'}).then(()=>location.href="../public/login.php"); };
qs("#headerLogout").onclick=async ()=>{
  const ok = await showConfirm('Logout?');
  if (!ok) return;
  send({action:'logout'}).then(()=>location.href="../public/login.php");
};

loadOverview(); loadTickets(); loadWallet(); loadProfile(); loadTransactions();

let walletVisible = true;
document.addEventListener('click', e=>{
  if(e.target.id === 'toggleWallet'){
    walletVisible = !walletVisible;
    const val = qs("#ov-wallet");
    val.textContent = walletVisible ? val.dataset.real : "₦****";
    e.target.textContent = walletVisible ? "👁️" : "🙈";
  }
});



function loadRecentTransactions(){
  send({action:'transactions'}).then(rows=>{
    const el = qs("#recentTx");
    if(!rows || rows.length===0){
      el.textContent = "No transactions yet";
      return;
    }
    el.innerHTML = rows.slice(0,4).map(t=>{
      return `<div style="display:flex;justify-content:space-between;margin-bottom:6px">
        <span>${t.type}</span>
        <strong>₦${Number(t.amount).toFixed(2)}</strong>
      </div>`;
    }).join('');
  });
}
function goToWallet(){
  document.querySelector('[data-p="wallet"]').click();
}


qs("#route").addEventListener("change", ()=>{
  const opt = qs("#route").selectedOptions[0];
  const fare = opt?.dataset?.fare || 0;
  qs("#fareDisplay").textContent = "₦"+Number(fare).toFixed(2);
});



</script>
</body>
</html>