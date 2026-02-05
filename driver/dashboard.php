<?php
session_start();
require_once __DIR__ . '/../config/db.php';


  //     Checks Session

if(!isset($_SESSION['driver_id']) && !(isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'driver' && isset($_SESSION['user_id']))) {
    header('Location: ../public/login.php');
    exit;
}

$driver_id = isset($_SESSION['driver_id']) ? (int)$_SESSION['driver_id'] : (int)$_SESSION['user_id'];


//  AJAX HANDLER

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    function json($data) {
        echo json_encode($data);
        exit;
    }

    $action = $_POST['action'];

    // Retrieves driver's  info
    if ($action === 'get_driver') {
        $stmt = $pdo->prepare("SELECT id,driver_id,name,phone,bus_number,avatar FROM drivers WHERE id=? LIMIT 1");
        $stmt->execute([$driver_id]);
        $d = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$d) json(['error' => 'Driver not found']);
        if (empty($d['avatar'])) $d['avatar'] = 'driver-placeholder.png';
        json($d);
    }

    // stats for overview
    if ($action === 'stats') {
        $total = (int)$pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
        $scanned = $pdo->prepare("SELECT COUNT(*) FROM ticket_scans WHERE driver_id=?");
        $scanned->execute([$driver_id]);
        $activeTrip = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE driver_id=? AND status='active'");
        $activeTrip->execute([$driver_id]);
        $pending = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status='active'")->fetchColumn();
        json([
            'total' => $total,
            'scanned' => (int)$scanned->fetchColumn(),
            'activeTrip' => (int)$activeTrip->fetchColumn(),
            'pending' => $pending
        ]);
    }

    // start/stop trip
    if ($action === 'toggle_trip') {
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT * FROM trips WHERE driver_id=? AND status='active' LIMIT 1");
            $check->execute([$driver_id]);
            $trip = $check->fetch(PDO::FETCH_ASSOC);

            if (!$trip) {
                $stmt = $pdo->prepare("INSERT INTO trips (driver_id,bus_number,started_at,status) VALUES (?,?,NOW(),'active')");
                $stmt->execute([$driver_id, $_POST['bus'] ?? null]);
                $pdo->commit();
                json(['status'=>'started']);
            } else {
                $stmt = $pdo->prepare("UPDATE trips SET ended_at=NOW(), status='ended' WHERE id=?");
                $stmt->execute([$trip['id']]);
                $pdo->commit();
                json(['status'=>'ended']);
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json(['error'=>'Could not toggle trip']);
        }
    }

    // helper: resolve ticket identifier (JSON, ticket_code or id) -> ticket row
    if ($action === 'scan_ticket') {
        $ticket_param = trim($_POST['ticket'] ?? '');
        if ($ticket_param === '') json(['error'=>'Ticket ID required']);

        // try to decode JSON payload
        $ticket_code = null;
        $ticket_numeric = null;
        $decoded = json_decode($ticket_param, true);
        if (is_array($decoded)) {
            if (!empty($decoded['ticket_code'])) $ticket_code = $decoded['ticket_code'];
            elseif (!empty($decoded['ticket_id'])) $ticket_numeric = $decoded['ticket_id'];
            elseif (!empty($decoded['id'])) $ticket_numeric = $decoded['id'];
        }

        // Prefer lookup by ticket_code first (handles numeric codes with leading zeros),
        // then fallback to numeric id if not found.
        $t = null;
        if (!$ticket_code && !$ticket_numeric) {
            $raw = $ticket_param;
            $stmt = $pdo->prepare("SELECT * FROM tickets WHERE ticket_code = ? LIMIT 1");
            $stmt->execute([$raw]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$t && preg_match('/^\d+$/', $raw)) {
                $stmt = $pdo->prepare("SELECT * FROM tickets WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$raw]);
                $t = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } else {
            if ($ticket_numeric !== null) {
                $stmt = $pdo->prepare("SELECT * FROM tickets WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$ticket_numeric]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM tickets WHERE ticket_code = ? LIMIT 1");
                $stmt->execute([$ticket_code]);
            }
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$t) json(['error'=>'Ticket not found']);
        if ($t['status'] !== 'active') json(['error'=>'Ticket not active: '.$t['status']]);

        $trip = $pdo->prepare("SELECT * FROM trips WHERE driver_id=? AND status='active' LIMIT 1");
        $trip->execute([$driver_id]);
        $activeTrip = $trip->fetch(PDO::FETCH_ASSOC);
        if (!$activeTrip) json(['error'=>'No active trip. Start trip first.']);

        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE tickets SET status='used', trip_id=? WHERE id=?")->execute([$activeTrip['id'], $t['id']]);
            $pdo->prepare("INSERT INTO ticket_scans (ticket_id,driver_id,trip_id,scanned_at) VALUES (?,?,?,NOW())")
                ->execute([$t['id'],$driver_id,$activeTrip['id']]);
            $pdo->prepare("UPDATE drivers SET tickets_scanned = tickets_scanned + 1 WHERE id = ?")->execute([$driver_id]);
            $pdo->commit();

            json(['success'=>'Ticket validated', 'ticket_id' => $t['id'], 'ticket_code' => $t['ticket_code'] ?? null ]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json(['error'=>'Scan failed']);
        }
    }

    // get scan history quick list
    if ($action === 'recent_scans') {
        $stmt = $pdo->prepare("
            SELECT s.id, s.ticket_id, s.scanned_at, t.route, p.name AS passenger, t.ticket_code
            FROM ticket_scans s
            JOIN tickets t ON s.ticket_id = t.id
            LEFT JOIN passengers p ON t.passenger_id = p.id
            WHERE s.driver_id = ?
            ORDER BY s.scanned_at DESC
            LIMIT 12
        ");
        $stmt->execute([$driver_id]);
        json($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // trips history with scans count
    if ($action === 'history') {
        $stmt = $pdo->prepare("
            SELECT t.id, t.started_at, t.ended_at, t.bus_number,
            (SELECT COUNT(*) FROM ticket_scans s WHERE s.trip_id=t.id) AS scans
            FROM trips t WHERE t.driver_id=? ORDER BY t.id DESC
        ");
        $stmt->execute([$driver_id]);
        json($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // update profile (name, phone, bus)
    if ($action === 'update_profile') {
        try {
            $stmt = $pdo->prepare("UPDATE drivers SET name=?, phone=?, bus_number=? WHERE id=?");
            $stmt->execute([$_POST['name'] ?? '', $_POST['phone'] ?? '', $_POST['bus'] ?? '', $driver_id]);
            json(['success'=>true]);
        } catch (Exception $e) {
            json(['error'=>'Update failed']);
        }
    }

    // upload profile picture
    if ($action === 'upload_avatar') {
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            json(['error'=>'No file uploaded']);
        }
        $ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
        $ext = strtolower($ext);
        $allowed = ['jpg','jpeg','png','webp','gif'];
        if (!in_array($ext, $allowed)) json(['error'=>'Invalid image type']);
        $file = 'driver_'.$driver_id.'.'.$ext;
        $dir = __DIR__ . '/../uploads/drivers';
        if (!is_dir($dir)) mkdir($dir,0755,true);
        $target = $dir . '/' . $file;
        if (!move_uploaded_file($_FILES['avatar']['tmp_name'], $target)) {
            json(['error'=>'Upload failed']);
        }
        $pdo->prepare("UPDATE drivers SET avatar=? WHERE id=?")->execute([$file,$driver_id]);
        json(['avatar'=>$file]);
    }

    // change password 
    if ($action === 'change_password') {
        $old = $_POST['old'] ?? '';
        $new = $_POST['new'] ?? '';
        if (strlen($new) < 6) json(['error'=>'New password too short']);
        $stmt = $pdo->prepare("SELECT password FROM drivers WHERE id=? LIMIT 1");
        $stmt->execute([$driver_id]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$admin || !password_verify($old, $admin['password'])) json(['error'=>'Old password incorrect']);
        $newHash = password_hash($new, PASSWORD_BCRYPT);
        $pdo->prepare("UPDATE drivers SET password=? WHERE id=?")->execute([$newHash,$driver_id]);
        json(['success'=>true]);
    }

    // logout
    if ($action === 'logout') {
        session_destroy();
        json(['logout'=>true]);
    }

    // unknown error action
    json(['error'=>'Unknown action']);
}


?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>BUK Shuttle — Driver Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
<style>

:root{--primary:#5bb0f0;--bg:#f2f8ff;--muted:#6b7280;--card:#fff;--radius:12px;--nav-h:72px;--max-w:1200px}*{box-sizing:border-box}html,body{height:100%;margin:0;font-family:'Poppins',system-ui,-apple-system,Segoe UI,Roboto,Arial;background:var(--bg);color:#071223;-webkit-font-smoothing:antialiased}header{background:linear-gradient(180deg,var(--primary),#4daae6);color:#fff;padding:12px 16px;display:flex;align-items:center;gap:12px;position:sticky;top:0;z-index:80}header .brand{display:flex;align-items:center;gap:12px;font-weight:700}header img{width:44px;height:44px;border-radius:8px;object-fit:cover;background:#fff2}main.container{max-width:var(--max-w);margin:16px auto;padding:12px 16px 96px}h2{margin:0 0 10px 0;font-size:1.05rem}.grid{display:grid;gap:12px}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}.card{background:var(--card);border-radius:var(--radius);padding:14px;box-shadow:0 8px 24px rgba(10,20,40,0.04)}.label{color:var(--muted);font-size:.86rem}.value{color:var(--primary);font-weight:700;font-size:1.15rem;margin-top:6px;text-align:center}.stats{display:flex;gap:12px;flex-wrap:wrap}.stat-card{flex:1;min-width:120px;background:#eaf7ff;border-radius:10px;padding:12px;text-align:center;box-shadow:0 6px 18px rgba(10,20,40,0.04)}.stat-card h4{margin:0;color:var(--primary)}.table-wrap{background:var(--card);border-radius:12px;padding:8px;box-shadow:0 8px 24px rgba(10,20,40,0.04);margin-top:12px;overflow:auto}table{width:100%;border-collapse:collapse;min-width:640px;font-size:.95rem}thead th{background:var(--primary);color:#fff;text-align:left;padding:10px;position:sticky;top:0}tbody td{padding:10px;border-bottom:1px solid rgba(11,23,34,0.05);vertical-align:middle;text-align:center}input, select, button{font-family:inherit}input[type="text"], input[type="password"], input[type="file"], select{padding:10px;border-radius:8px;border:1px solid rgba(11,23,34,0.08);width:100%}button{padding:8px 12px;border-radius:8px;border:0;cursor:pointer;font-weight:700}.btn{display:inline-flex;align-items:center;gap:8px}.btn.primary{background:var(--primary);color:#fff}.btn.ghost{background:transparent;border:1px solid rgba(11,23,34,0.06);color:var(--muted)}.btn.warn{background:#ff9800;color:#fff}.btn.danger{background:#dc3545;color:#fff}.btn.view{background:#10b981;color:#fff}.scan-container{background:var(--card);border-radius:12px;padding:12px;box-shadow:0 8px 24px rgba(10,20,40,0.04)}#camera{width:100%;border-radius:10px;background:#000;display:block;max-height:420px}.bottom-nav{position:fixed;left:0;right:0;bottom:0;height:var(--nav-h);background:var(--card);display:flex;z-index:100;box-shadow:0 -8px 20px rgba(2,6,23,0.08);border-top:1px solid rgba(11,23,34,0.04)}.bottom-nav button{flex:1;border:0;background:transparent;font-weight:700;color:var(--muted);cursor:pointer;font-size:.9rem;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:6px 0}.bottom-nav button.active{color:var(--primary)}.modal{display:none;position:fixed;inset:0;background:rgba(2,6,23,0.45);align-items:center;justify-content:center;padding:18px;z-index:200}.modal.open{display:flex}.modal-dialog{background:var(--card);width:100%;max-width:720px;border-radius:12px;padding:18px;box-shadow:0 12px 40px rgba(2,6,23,0.2);max-height:88vh;overflow:auto}section.page{display:none}section.page.active{display:block}.profile-card{background:var(--card);padding:18px;border-radius:14px;margin-bottom:15px;box-shadow:0 6px 18px rgba(0,0,0,0.06);max-width:720px}.profile-row{display:flex;gap:12px;flex-wrap:wrap}.profile-row > div{flex:1}.logout-btn{width:100%;padding:12px;margin-top:16px;background:#f44336;color:#fff;border:none;border-radius:10px;font-weight:600;cursor:pointer;transition:background .3s ease,transform .2s ease;box-shadow:0 4px 12px rgba(244,67,54,.3)}.logout-btn:hover{background:#d32f2f;transform:scale(1.02)}.avatar-preview{width:88px;height:88px;border-radius:12px;object-fit:cover;background:#f3f6fb;border:1px solid rgba(11,23,34,0.04)}.muted{color:var(--muted)}@media(max-width:720px){.stats{flex-direction:column}thead{display:none}table, tbody, tr, td{display:block;width:100%}tr{background:var(--card);padding:10px;margin-bottom:10px;border-radius:8px;box-shadow:0 6px 18px rgba(10,20,40,0.04)}td{padding:6px 0;text-align:left}td::before{content:attr(data-label);font-weight:600;display:block;color:var(--muted)}}@media(max-width:520px){.profile-row{flex-direction:column} .modal-dialog{max-width:95%;padding:12px} .btn{padding:8px} .bottom-nav button{font-size:0.85rem}}
</style>
</head>
<body>
<header>
<div class="brand" style="width:100%;justify-content:space-between;">
  <div style="display:flex;align-items:center;gap:12px">
    <img id="driverAvatar" src="../uploads/drivers/driver-placeholder.png" alt="Driver" onerror="this.src='../uploads/drivers/driver-placeholder.png'">
    <div>
      <div id="driverGreeting" style="font-weight:700">Hi, Driver</div>
      <div id="driverBusHeader" style="font-size:.85rem;color:rgba(255,255,255,0.9)">Bus — BUK-001</div>
    </div>
  </div>
  <div>
    <button id="logoutBtn" class="btn ghost" style="background:transparent;border:1px solid rgba(255,255,255,0.18);color:#fff">Logout</button>
  </div>
</div>
</header>

<main class="container">
<!-- Overview tab-->
<section id="overview" class="page active">
<h2>Overview</h2>
<div class="stats" style="margin-top:12px">
  <div class="stat-card"><h4 id="statTotalTickets">0</h4><div class="label">Total Tickets</div></div>
  <div class="stat-card"><h4 id="statScanned">0</h4><div class="label">Scanned</div></div>
  <div class="stat-card"><h4 id="statActiveTrip">0</h4><div class="label">Active Trip</div></div>
  <div class="stat-card"><h4 id="statPending">0</h4><div class="label">Pending</div></div>
</div>

<div style="margin-top:12px" class="grid">
  <div class="card">
    <h3>Quick actions</h3>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button id="toggleTrip" class="btn primary">Start Trip</button>
    </div>
  </div>

  <div class="card">
    <h3>Recent Scans</h3>
    <div id="scanList" class="muted">No scans yet.</div>
  </div>
</div>
</section>

<!-- Scan tab -->
<section id="scan" class="page">
<h2>Scan Tickets</h2>
<div class="scan-container">
<p><strong>Live QR scan</strong></p>
<video id="camera" autoplay muted playsinline></video>
<div style="display:flex;gap:8px;margin-top:10px">
  <button id="startScan" class="btn primary">Start Scanning</button>
  <button id="stopScan" class="btn ghost">Stop</button>
</div>
<hr style="margin:12px 0">
<p><strong>Manual validation</strong></p>
<input type="text" id="manualTicket" placeholder="Enter ticket ID or code">
<div style="display:flex;gap:8px;margin-top:8px">
  <button id="validateManualBtn" class="btn primary">Validate</button>
  <button id="clearManualBtn" class="btn ghost">Clear</button>
</div>
<p id="scanStatus" style="margin-top:10px;color:var(--muted)"></p>

<h3 style="margin-top:18px">Scan History</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Date</th><th>Ticket ID</th><th>Route</th><th>Passenger</th></tr></thead>
    <tbody id="scanHistoryBody"><tr><td colspan="4">No scans yet</td></tr></tbody>
  </table>
</div>
</div>
</section>

<!-- History tab -->
<section id="history" class="page">
<h2>Trip History</h2>
<div class="table-wrap">
<table>
<thead><tr><th>Date</th><th>Bus</th><th>Tickets Scanned</th></tr></thead>
<tbody id="historyTable"><tr><td colspan="3">Loading...</td></tr></tbody>
</table>
</div>
</section>

<!-- Profile tab -->
<section id="profile" class="page">
<h2>Profile</h2>
<div class="profile-card">
  <div class="profile-row">
    <div>
      <div class="label">Name</div>
      <input id="driverName" type="text" placeholder="Your name">
    </div>
    <div>
      <div class="label">Phone</div>
      <input id="driverPhone" type="text" placeholder="Phone number">
    </div>
    <div>
      <div class="label">Bus Number</div>
      <input id="busNumber" type="text" placeholder="Bus number">
    </div>
  </div>

  <div style="margin-top:12px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
    <div style="min-width:88px">
      <img id="avatarPreview" class="avatar-preview" src="../uploads/drivers/driver-placeholder.png" alt="avatar" onerror="this.src='../uploads/drivers/driver-placeholder.png'">
    </div>
    <div style="flex:1;min-width:200px">
      <div class="label">Profile Picture</div>
      <input id="profilePicInput" type="file" accept="image/*">
      <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
        <button id="saveProfileBtn" class="btn primary">Save</button>
        <button id="changePwdBtn" class="btn">Change Password</button>
      </div>
    </div>
  </div>

  <button id="logoutBtnBottom" class="logout-btn">Logout</button>
</div>
</section>
</main>

<nav class="bottom-nav" role="navigation">
<button data-target="overview" class="active">Overview</button>
<button data-target="scan">Scan</button>
<button data-target="history">History</button>
<button data-target="profile">Profile</button>
</nav>

<div id="modal" class="modal"><div class="modal-dialog" id="modalDialog"></div></div>

<script>
(function(){
const $ = s=>document.querySelector(s);
const $$ = s=>Array.from(document.querySelectorAll(s));
const pages = $$('section.page');
const navBtns = $$('nav.bottom-nav button');
const statTotalTickets = $('#statTotalTickets');
const statScanned = $('#statScanned');
const statActiveTrip = $('#statActiveTrip');
const statPending = $('#statPending');
const scanList = $('#scanList');
const historyTable = $('#historyTable');
const scanHistoryBody = $('#scanHistoryBody');
const driverAvatar = $('#driverAvatar');
const driverGreeting = $('#driverGreeting');
const driverBusHeader = $('#driverBusHeader');
const startScanBtn = $('#startScan');
const stopScanBtn = $('#stopScan');
const validateManualBtn = $('#validateManualBtn');
const manualTicketInput = $('#manualTicket');
const scanStatus = $('#scanStatus');
const clearManualBtn = $('#clearManualBtn');
const nameInput = $('#driverName');
const phoneInput = $('#driverPhone');
const busInput = $('#busNumber');
const profilePicInput = $('#profilePicInput');
const saveProfileBtn = $('#saveProfileBtn');
const avatarPreview = $('#avatarPreview');
const toggleTripBtn = $('#toggleTrip');
const logoutBtn = $('#logoutBtn');
const logoutBtnBottom = $('#logoutBtnBottom');

function ajax(data){
    const fd = new FormData();
    for(const k in data) {
        if (data[k] instanceof File) {
            fd.append(k, data[k]);
        } else {
            fd.append(k, data[k]);
        }
    }
    return fetch('dashboard.php',{method:'POST',body:fd}).then(r=>r.json());
}
function setActiveTab(name){
    pages.forEach(p=>p.classList.toggle('active',p.id===name));
    navBtns.forEach(b=>b.classList.toggle('active',b.dataset.target===name));
    if(name==='overview')refreshStats();
    if(name==='history')loadHistory();
    if(name==='scan') loadRecentScans();
}
navBtns.forEach(b=>b.addEventListener('click',()=>setActiveTab(b.dataset.target)));

 function showDriverModal(html){
    const modal = document.getElementById('modal');
    const dialog = document.getElementById('modalDialog');
    dialog.innerHTML = html + '<div style="text-align:right;margin-top:12px"><button id="closeDriverModal" class="btn ghost">Close</button></div>';
    modal.classList.add('open');
    const close = document.getElementById('closeDriverModal');
    close && close.addEventListener('click', ()=> { modal.classList.remove('open'); dialog.innerHTML=''; });
  }

/* Modal helpers returning Promises for confirm/prompt/message */
function showMessage(msg, opts={}) {
    const modal = document.getElementById('modal');
    const dialog = document.getElementById('modalDialog');
    dialog.innerHTML = `<div style="color:${opts.color||'black'}">${msg}</div><div style="text-align:right;margin-top:12px"><button id="closeDriverModal" class="btn ghost">Close</button></div>`;
    modal.classList.add('open');
    setTimeout(()=>{ document.getElementById('closeDriverModal').onclick = ()=> modal.classList.remove('open'); },20);
    return Promise.resolve();
}
function showConfirm(msg){
    return new Promise(resolve=>{
        const modal = document.getElementById('modal');
        const dialog = document.getElementById('modalDialog');
        dialog.innerHTML = `<div style="margin-bottom:12px">${escapeHtml(msg)}</div>
          <div style="display:flex;gap:8px;justify-content:flex-end">
            <button id="drvOk" class="btn primary">OK</button>
            <button id="drvCancel" class="btn">Cancel</button>
          </div>`;
        modal.classList.add('open');
        setTimeout(()=>{ document.getElementById('drvOk').onclick = ()=>{ modal.classList.remove('open'); resolve(true); }; document.getElementById('drvCancel').onclick = ()=>{ modal.classList.remove('open'); resolve(false); }; },20);
    });
}
function showPrompt(label, {placeholder='', type='text'} = {}){
    return new Promise(resolve=>{
        const modal = document.getElementById('modal');
        const dialog = document.getElementById('modalDialog');
        const inputType = type === 'password' ? 'password' : 'text';
        dialog.innerHTML = `<label style="font-weight:700">${escapeHtml(label)}</label>
          <input id="drvPromptInput" type="${inputType}" placeholder="${escapeHtml(placeholder)}" style="width:100%;padding:8px;margin-top:8px;border-radius:6px;border:1px solid #ddd">
          <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px">
            <button id="drvPromptOk" class="btn primary">OK</button>
            <button id="drvPromptCancel" class="btn">Cancel</button>
          </div>`;
        modal.classList.add('open');
        setTimeout(()=>{
            document.getElementById('drvPromptOk').onclick = ()=>{ const v=document.getElementById('drvPromptInput').value; modal.classList.remove('open'); resolve(v); };
            document.getElementById('drvPromptCancel').onclick = ()=>{ modal.classList.remove('open'); resolve(null); };
            document.getElementById('drvPromptInput').focus();
        },20);
    });
}

function escapeHtml(s){ if(s === null || s === undefined) return ''; return String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]); }

function refreshStats(){
    ajax({action:'stats'}).then(d=>{
        if(d.error) return;
        statTotalTickets.textContent=d.total;
        statScanned.textContent=d.scanned;
        statActiveTrip.textContent=d.activeTrip;
        statPending.textContent=d.pending;
    });
}
function loadDriver(){
    ajax({action:'get_driver'}).then(d=>{
        if(d.error) return;
        driverGreeting.textContent='Hi, '+(d.name||'Driver');
        driverBusHeader.textContent='Bus — '+(d.bus_number||'Unknown');
        driverAvatar.src='../uploads/drivers/'+(d.avatar||'driver-placeholder.png');
        avatarPreview.src='../uploads/drivers/'+(d.avatar||'driver-placeholder.png');
        nameInput.value=d.name||'';
        phoneInput.value=d.phone||'';
        busInput.value=d.bus_number||'';
    });
}
function loadHistory(){
    ajax({action:'history'}).then(rows=>{
        historyTable.innerHTML='';
        if(!rows || rows.length===0){historyTable.innerHTML='<tr><td colspan="3">No trips yet</td></tr>';return;}
        rows.forEach(r=>{
            const tr=document.createElement('tr');
            const d=new Date(r.started_at);
            tr.innerHTML=`<td>${d.toLocaleString()}</td><td>${r.bus_number}</td><td>${r.scans}</td>`;
            historyTable.appendChild(tr);
        });
    });
}
function loadRecentScans(){
    ajax({action:'recent_scans'}).then(rows=>{
        scanHistoryBody.innerHTML='';
        if(!rows || rows.length===0){scanHistoryBody.innerHTML='<tr><td colspan="4">No scans yet</td></tr>'; return;}
        rows.forEach(r=>{
            const tr=document.createElement('tr');
            const d=new Date(r.scanned_at);
            // show ticket_code if present else ticket_id
            const code = r.ticket_code ? r.ticket_code : r.ticket_id;
            tr.innerHTML=`<td>${d.toLocaleString()}</td><td>${code}</td><td>${r.route}</td><td>${r.passenger||'-'}</td>`;
            scanHistoryBody.appendChild(tr);
        });
    });
}

toggleTripBtn.addEventListener('click',()=>{
    toggleTripBtn.disabled = true;
    ajax({action:'toggle_trip', bus:busInput.value||'Unknown'}).then(d=>{
        toggleTripBtn.disabled = false;
        if(d.error) showDriverModal('<div style="color:#b00020">'+d.error+'</div>');
        else showDriverModal('Trip '+d.status);
        refreshStats();
    });
});

saveProfileBtn.addEventListener('click',()=>{
    saveProfileBtn.disabled=true;
    ajax({action:'update_profile', name:nameInput.value, phone:phoneInput.value, bus:busInput.value}).then(d=>{
        saveProfileBtn.disabled=false;
        if(d.success) showMessage('Profile updated', {color:'green'});
        else showMessage((d.error||'Update failed'), {color:'red'});
        refreshStats();
        loadDriver();
    });
});
profilePicInput.addEventListener('change',()=>{
    const file = profilePicInput.files[0];
    if(!file) return;
    ajax({action:'upload_avatar', avatar:file}).then(d=>{
        if(d.avatar){
            avatarPreview.src='../uploads/drivers/'+d.avatar;
            driverAvatar.src='../uploads/drivers/'+d.avatar;
            showMessage('Avatar uploaded', {color:'green'});
        } else {
            showMessage((d.error||'Upload failed'), {color:'red'});
        }
    });
});

document.getElementById('changePwdBtn').addEventListener('click', async ()=>{
    const oldp = await showPrompt('Old password', {type:'password'});
    if(oldp === null) return;
    const newp = await showPrompt('New password (min 6 chars)', {type:'password'});
    if(newp === null) return;
    if(newp.length < 6){ showMessage('New password too short', {color:'red'}); return; }
    showMessage('Processing...');
    ajax({action:'change_password', old:oldp, new:newp}).then(r=>{
        if(r.success){ showMessage('Password changed', {color:'green'}); setTimeout(()=>{ document.getElementById('modal').classList.remove('open'); },900); }
        else { showMessage(r.error || 'Error', {color:'red'}); }
    });
});

logoutBtn.addEventListener('click', async ()=> {
    if(!await showConfirm('Logout?')) return;
    ajax({action:'logout'}).then(d=>{ if(d.logout) location.href='../public/login.php'; });
});
logoutBtnBottom.addEventListener('click', async ()=> { if(!await showConfirm('Logout?')) return; ajax({action:'logout'}).then(d=>{ if(d.logout) location.href='../public/login.php'; }); });

// Manual ticket validation
validateManualBtn.addEventListener('click', ()=>{
    const ticket = manualTicketInput.value.trim();
    if(!ticket){ scanStatus.textContent='Enter ticket id or code'; return; }
    scanStatus.textContent='Validating...';
    ajax({action:'scan_ticket', ticket:ticket}).then(d=>{
        if(d.error){ scanStatus.textContent = d.error; showMessage(d.error, {color:'red'}); }
        else { scanStatus.textContent = d.success + (d.ticket_code ? (' (code: '+d.ticket_code+')') : ''); manualTicketInput.value=''; refreshStats(); loadRecentScans(); showMessage(d.success + (d.ticket_code ? (' (code: '+d.ticket_code+')') : ''), {color:'green'}); }
    });
});
clearManualBtn.addEventListener('click', ()=>{ manualTicketInput.value=''; scanStatus.textContent=''; });

/* NOTE: client-side camera QR scanning (jsQR) has been removed per request.
   The Start Scanning button will show a small modal informing the user to use
   manual validation or enable scanning if desired. If you want scanning re-enabled,
   re-add jsQR and the scanning loop.
*/
startScanBtn.addEventListener('click', ()=>{
    showMessage('Live QR scanning is disabled. Use Manual validation or contact admin to enable scanning.', {color:'#b00020'});
});
stopScanBtn.addEventListener('click', ()=>{
    // nothing to stop since live scanning is disabled
});

/* initial load */
loadDriver();
refreshStats();
loadRecentScans();
})();
</script>
</body>
</html>