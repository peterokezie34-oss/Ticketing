<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// -------------------- Checks Admin Session --------------------
if(!isset($_SESSION['admin_id'])){
    // login 
    if(isset($_POST['login'])){
        $email = trim($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $adminRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if($adminRow && password_verify($pass, $adminRow['password'])){
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$adminRow['id'];
        } else {
            $login_error = "Invalid credentials";
        }
    }

    if(!isset($_SESSION['admin_id'])){
        echo '<!doctype html>
        <html><head><title>Admin Login</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:Arial,Helvetica,sans-serif;padding:18px;">
        <h2>BUK Shuttle Admin Login</h2>';
        if(isset($login_error)) echo "<p style='color:red;'>".htmlspecialchars($login_error)."</p>";
        echo '<form method="post" style="max-width:360px">
        <input type="email" name="email" placeholder="Email" required style="width:100%;padding:10px;margin-bottom:8px"><br>
        <input type="password" name="password" placeholder="Password" required style="width:100%;padding:10px;margin-bottom:8px"><br>
        <button type="submit" name="login" style="padding:10px 14px">Login</button>
        </form></body></html>';
        exit;
    }
}

// -------------------- ACTIONS (AJAX) --------------------
if(isset($_POST['action'])){
    $action = $_POST['action'];

    // helper to return JSON
    header('Content-Type: application/json');
    function j($d){ echo json_encode($d); exit; }

    // Add Passenger
    if($action=='add_passenger'){
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $wallet = (float)($_POST['wallet'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['active','suspended']) ? $_POST['status'] : 'active';
        if($name && $email){
            $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if($stmt->fetch()) j(['error'=>'Email exists']);
            $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if($stmt->fetch()) j(['error'=>'Email exists in drivers table']);
            $defaultHash = password_hash('changeme', PASSWORD_BCRYPT);
            $pdo->prepare("INSERT INTO passengers (name,email,password,wallet_balance,status) VALUES (?,?,?,?,?)")
                ->execute([$name,$email,$defaultHash,$wallet,$status]);
            j(['success'=>true]);
        }
        j(['error'=>'Missing fields']);
    }

    // Edit Passenger
    if($action=='edit_passenger'){
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $status = in_array($_POST['status'] ?? '', ['active','suspended']) ? $_POST['status'] : 'active';
        if($id && $name && $email){
            $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ? AND id != ? LIMIT 1");
            $stmt->execute([$email,$id]);
            if($stmt->fetch()) j(['error'=>'Email already used by another passenger']);
            $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if($stmt->fetch()) j(['error'=>'Email already used by a driver']);
            $pdo->prepare("UPDATE passengers SET name=?, email=?, status=? WHERE id=?")->execute([$name,$email,$status,$id]);
            j(['success'=>true]);
        }
        j(['error'=>'Invalid data']);
    }

    // Delete Passenger
    if($action=='delete_passenger'){
        $id = (int)($_POST['id'] ?? 0);
        if($id){
            $pdo->prepare("DELETE FROM passengers WHERE id = ?")->execute([$id]);
            j(['success'=>true]);
        }
        j(['error'=>'Invalid id']);
    }

    // View Passenger info
    if($action=='view_passenger'){
        $id = (int)($_POST['id'] ?? 0);
        if(!$id) j(['error'=>'Invalid id']);
        $stmt = $pdo->prepare("SELECT id,name,email,phone,wallet_balance,status,created_at FROM passengers WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$p) j(['error'=>'Passenger not found']);
        $stmt = $pdo->prepare("SELECT id,ticket_code,route,status,fare,created_at FROM tickets WHERE passenger_id=? ORDER BY id DESC");
        $stmt->execute([$id]);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = $pdo->prepare("SELECT id,amount,type,reference,created_at FROM wallet_transactions WHERE passenger_id=? ORDER BY id DESC");
        $stmt->execute([$id]);
        $tx = $stmt->fetchAll(PDO::FETCH_ASSOC);
        j(['passenger'=>$p,'tickets'=>$tickets,'transactions'=>$tx]);
    }

    // Adjust passenger wallet (add/remove money). 
    if($action=='adjust_wallet'){
        $id = (int)($_POST['id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        if($id && $amount != 0){
            try{
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE passengers SET wallet_balance = wallet_balance + ? WHERE id = ?")->execute([$amount, $id]);
                $pdo->prepare("INSERT INTO wallet_transactions (passenger_id, amount, type, reference) VALUES (?,?,?,?)")
                    ->execute([$id, abs($amount), $amount>0 ? 'topup' : 'debit', 'admin:adjust']);
                $pdo->commit();
                j(['success'=>true]);
            } catch (Exception $e){ if($pdo->inTransaction()) $pdo->rollBack(); j(['error'=>'Adjustment failed']); }
        }
        j(['error'=>'Invalid params']);
    }

    // Add Driver
    if($action=='add_driver'){
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $bus = trim($_POST['bus'] ?? '');
        $driver_identifier = trim($_POST['driver_identifier'] ?? uniqid('drv_'));
        $status = in_array($_POST['status'] ?? '', ['active','suspended']) ? $_POST['status'] : 'active';
        if($name && $email){
            $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ? OR driver_id = ? LIMIT 1");
            $stmt->execute([$email,$driver_identifier]);
            if($stmt->fetch()) j(['error'=>'Driver ID or Email exists']);
            $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if($stmt->fetch()) j(['error'=>'Email already used by a passenger']);
            $hash = password_hash('changeme', PASSWORD_BCRYPT);
            $pdo->prepare("INSERT INTO drivers (driver_id,name,email,password,bus_number,status) VALUES (?,?,?,?,?,?)")
                ->execute([$driver_identifier,$name,$email,$hash,$bus,$status]);
            j(['success'=>true]);
        }
        j(['error'=>'Missing fields']);
    }

    // Edit Driver
    if($action=='edit_driver'){
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $bus = trim($_POST['bus'] ?? '');
        $status = in_array($_POST['status'] ?? '', ['active','suspended']) ? $_POST['status'] : 'active';
        if($id && $name && $email){
            $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ? AND id != ? LIMIT 1");
            $stmt->execute([$email,$id]);
            if($stmt->fetch()) j(['error'=>'Email already used by another driver']);
            $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if($stmt->fetch()) j(['error'=>'Email already used by a passenger']);
            $pdo->prepare("UPDATE drivers SET name=?, email=?, bus_number=?, status=? WHERE id=?")->execute([$name,$email,$bus,$status,$id]);
            j(['success'=>true]);
        }
        j(['error'=>'Invalid data']);
    }

    // Delete Driver
    if($action=='delete_driver'){
        $id = (int)($_POST['id'] ?? 0);
        if($id){
            $pdo->prepare("DELETE FROM drivers WHERE id = ?")->execute([$id]);
            j(['success'=>true]);
        }
        j(['error'=>'Invalid id']);
    }

    // View Driver info
    if($action=='view_driver'){
        $id = (int)($_POST['id'] ?? 0);
        if(!$id) j(['error'=>'Invalid id']);
        $stmt = $pdo->prepare("SELECT id,driver_id,name,email,phone,bus_number,avatar,status,created_at,tickets_scanned FROM drivers WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $d = $stmt->fetch(PDO::FETCH_ASSOC);
        if(!$d) j(['error'=>'Driver not found']);
        $stmt = $pdo->prepare("SELECT id,started_at,ended_at,bus_number,status FROM trips WHERE driver_id=? ORDER BY id DESC LIMIT 50");
        $stmt->execute([$id]);
        $trips = $stmt->fetchAll(PDO::FETCH_ASSOC);
        j(['driver'=>$d,'trips'=>$trips]);
    }

    // Ticket actions: cancel, refund, reschedule
    if($action=='ticket_action'){
        $tid = trim($_POST['tid'] ?? '');
        $type = $_POST['type'] ?? '';
        if(!$tid) j(['error'=>'Invalid ticket id']);

        // resolve ticket by id or ticket_code (support JSON payloads as well)
        $ticket_param = $tid;
        $ticket_code = null;
        $ticket_numeric = null;
        $decoded = json_decode($ticket_param, true);
        if (is_array($decoded)) {
            if (!empty($decoded['ticket_code'])) $ticket_code = $decoded['ticket_code'];
            elseif (!empty($decoded['ticket_id'])) $ticket_numeric = (int)$decoded['ticket_id'];
        }

        // Attempt ticket_code lookup first (preserve leading zeros), then fallback to numeric id lookup.
        $ticket = null;
        if (!$ticket_code && !$ticket_numeric) {
            $stmt = $pdo->prepare("SELECT t.*, p.id AS pid FROM tickets t JOIN passengers p ON t.passenger_id=p.id WHERE t.ticket_code=?");
            $stmt->execute([$ticket_param]);
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ticket && preg_match('/^\d+$/', $ticket_param)) {
                $stmt = $pdo->prepare("SELECT t.*, p.id AS pid FROM tickets t JOIN passengers p ON t.passenger_id=p.id WHERE t.id=?");
                $stmt->execute([(int)$ticket_param]);
                $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } else {
            if ($ticket_numeric !== null) {
                $stmt = $pdo->prepare("SELECT t.*, p.id AS pid FROM tickets t JOIN passengers p ON t.passenger_id=p.id WHERE t.id=?");
                $stmt->execute([$ticket_numeric]);
            } else {
                $stmt = $pdo->prepare("SELECT t.*, p.id AS pid FROM tickets t JOIN passengers p ON t.passenger_id=p.id WHERE t.ticket_code=?");
                $stmt->execute([$ticket_code]);
            }
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if(!$ticket) j(['error'=>'Ticket not found']);

        if ($type === 'cancel') {
            $pdo->prepare("UPDATE tickets SET status='cancelled' WHERE id=?")->execute([$ticket['id']]);
            j(['success'=>true,'status'=>'cancelled']);
        } elseif ($type === 'refund') {
            if(!in_array($ticket['status'], ['active','used'])) j(['error'=>'Cannot refund this ticket']);
            try{
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE tickets SET status='refunded' WHERE id=?")->execute([$ticket['id']]);
                $pdo->prepare("UPDATE passengers SET wallet_balance = wallet_balance + ? WHERE id=?")->execute([$ticket['fare'],$ticket['passenger_id']]);
                $pdo->prepare("INSERT INTO wallet_transactions (passenger_id, amount, type, reference) VALUES (?,?, 'refund', ?)")->execute([$ticket['passenger_id'],$ticket['fare'],"ticket:{$ticket['ticket_code']}"]);
                $pdo->commit();
                j(['success'=>true,'status'=>'refunded']);
            } catch (Exception $e){ if($pdo->inTransaction()) $pdo->rollBack(); j(['error'=>'Refund failed']); }
        } elseif ($type === 'reschedule') {
            $new_route = trim($_POST['new_route'] ?? '');
            if($new_route === '') j(['error'=>'No new route provided']);
            $pdo->prepare("UPDATE tickets SET route=? WHERE id=?")->execute([$new_route,$ticket['id']]);
            j(['success'=>true,'status'=>'rescheduled']);
        } else {
            j(['error'=>'Unknown ticket action']);
        }
    }

    // Export CSV of funds / tickets
    if($action=='export_csv'){
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment;filename="tickets_export.csv"');
        $out = fopen('php://output','w');
        fputcsv($out,['Ticket ID','Ticket Code','Passenger','Email','Route','Status','Fare','Date']);
        $stmt = $pdo->query("SELECT t.id AS ticket_id, t.ticket_code, p.name AS passenger, p.email, t.route, t.status, t.fare, t.created_at 
                             FROM tickets t JOIN passengers p ON t.passenger_id=p.id ORDER BY t.id DESC");
        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) fputcsv($out,$row);
        fclose($out);
        exit;
    }

    // fetch lists for UI
    if($action=='list_passengers'){
        $rows = $pdo->query("SELECT id,name,email,wallet_balance,status,created_at FROM passengers ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        j($rows);
    }
    if($action=='list_drivers'){
        $rows = $pdo->query("SELECT id,driver_id,name,email,bus_number,tickets_scanned,status,created_at FROM drivers ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        j($rows);
    }
    if($action=='list_tickets'){
        $rows = $pdo->query("SELECT t.id,t.ticket_code,t.passenger_id,p.name AS passenger,t.route,t.status,t.fare,t.created_at FROM tickets t JOIN passengers p ON t.passenger_id=p.id ORDER BY t.id DESC")->fetchAll(PDO::FETCH_ASSOC);
        j($rows);
    }
    if($action=='list_transactions'){
        $rows = $pdo->query("SELECT wt.id, wt.passenger_id, p.name AS passenger, wt.amount, wt.type, wt.reference, wt.created_at FROM wallet_transactions wt JOIN passengers p ON wt.passenger_id=p.id ORDER BY wt.id DESC")->fetchAll(PDO::FETCH_ASSOC);
        j($rows);
    }

    // Update admin profile
    if($action === 'update_admin_profile'){
        $name = trim($_POST['name'] ?? '');
        if($name){
            $pdo->prepare("UPDATE admins SET name = ? WHERE id = ?")->execute([$name, $_SESSION['admin_id']]);
            j(['success' => true]);
        }
        j(['error'=>'Invalid name']);
    }

    // Change password
    if($action === 'change_admin_password'){
        $old = $_POST['old'] ?? '';
        $new = $_POST['new'] ?? '';
        if(strlen($new) < 6) j(['error'=>'New password too short']);
        $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
        $stmt->execute([$_SESSION['admin_id']]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);
        if($admin && password_verify($old, $admin['password'])){
            $newHash = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE admins SET password=? WHERE id=?")->execute([$newHash,$_SESSION['admin_id']]);
            j(['success'=>true]);
        } else j(['error'=>'Old password incorrect']);
    }

    j(['error'=>'Unknown action']);
}

// -------------------- PAGE (ADMIN UI) --------------------
$passengers = $pdo->query("SELECT COUNT(*) FROM passengers")->fetchColumn();
$drivers = $pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn();
$tickets_total = $pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
$revenue = $pdo->query("SELECT COALESCE(SUM(CASE WHEN status='used' THEN fare ELSE 0 END),0) FROM tickets")->fetchColumn();
$admin = $pdo->prepare("SELECT id,name,email FROM admins WHERE id = ?");
$admin->execute([$_SESSION['admin_id']]);
$admin = $admin->fetch(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>BUK Shuttle — Admin Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
<style>
    :root{
      --primary: #5bb0f0;
      --bg: #f2f8ff;
      --muted: #6b7280;
      --card-radius: 12px;
      --max-width: 1200px;
      --nav-height: 72px;
    }
    * { box-sizing: border-box; }
    html,body { height:100%; margin:0; font-family: 'Poppins', system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; -webkit-font-smoothing:antialiased; -moz-osx-font-smoothing:grayscale; background:var(--bg); color:#071223; }

    header{
      background:var(--primary);
      color:white;
      padding:14px 18px;
      display:flex;
      align-items:center;
      gap:12px;
      font-weight:700;
      position:sticky;
      top:0;
      z-index:90;
      box-shadow:0 2px 8px rgba(0,0,0,0.08);
    }
    .logo{ width:36px; height:36px; border-radius:8px; background:rgba(255,255,255,0.14); display:grid; place-items:center; font-weight:800; }

    main.container{ max-width:var(--max-width); margin:18px auto; padding:10px 16px 90px 16px; } /* bottom nav space */

    h2 { margin:0 0 10px 0; font-size:1.1rem; }

    /* cards */
    .cards { display:grid; gap:12px; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin-top:8px; }
    .card { background:white; border-radius:var(--card-radius); padding:14px; box-shadow:0 8px 24px rgba(10,20,40,0.04); }
    .card .label{ color:var(--muted); font-size:.86rem; }
    .card .value{ color:var(--primary); font-weight:700; font-size:1.15rem; margin-top:6px; }

    /* table */
    .table-wrap { background:white; border-radius:12px; padding:8px; box-shadow:0 8px 24px rgba(10,20,40,0.04); margin-top:12px; overflow:auto; }
    table { width:100%; border-collapse:collapse; min-width:640px; font-size:.95rem; }
    thead th { text-align:left; padding:10px; background:var(--primary); color:#fff; font-weight:700; position:sticky; top:0; z-index:2; }
    tbody td { padding:10px; border-bottom:1px solid rgba(11,23,34,0.05); vertical-align:middle; }
    .nowrap{ white-space:nowrap; }

    input[type="text"], input[type="email"], input[type="number"], select, textarea {
      padding:10px; border-radius:8px; border:1px solid rgba(11,23,34,0.06); width:100%; font-size:.95rem;
    }

    .btn { padding:8px 12px; border-radius:8px; border:0; cursor:pointer; color:#fff; font-weight:700; display:inline-flex; align-items:center; gap:8px; }
    .btn.primary{ background:var(--primary); }
    .btn.ghost{ background:transparent; color:var(--muted); border:1px solid rgba(11,23,34,0.06); }
    .btn.danger{ background:#dc3545; }
    .btn.warn{ background:#ff9800; color:#fff; }
    .btn.view{ background:#10b981; }

    /* bottom nav  */
    .bottom-nav { position:fixed; left:0; right:0; bottom:0; height:var(--nav-height); background:white; display:flex; z-index:100; box-shadow:0 -8px 20px rgba(2,6,23,0.08); border-top:1px solid rgba(11,23,34,0.04); }
    .bottom-nav button { flex:1; border:0; background:transparent; font-weight:700; color:var(--muted); cursor:pointer; font-size:.88rem; display:flex; flex-direction:column; justify-content:center; align-items:center; gap:4px; padding:6px 0; }
    .bottom-nav button.active{ color:var(--primary); }

    /* hide sections by default; show only active */
    section.page { display:none; }
    section.page.active { display:block; }

    /* responsiveness */
    @media (max-width:720px){
      .cards { grid-template-columns: repeat(auto-fit,minmax(140px,1fr)); }
      table { font-size:.9rem; }
      header { padding:12px; }
      main.container { padding:8px 12px 90px 12px; }
    }

    /* modal */
    .modal { display:none; position:fixed; inset:0; background:rgba(2,6,23,0.45); align-items:center; justify-content:center; padding:18px; z-index:200; }
    .modal.open { display:flex; }
    .modal-dialog { background:white; width:100%; max-width:960px; border-radius:12px; padding:18px; box-shadow:0 12px 40px rgba(2,6,23,0.2); max-height:88vh; overflow:auto; }

    .muted { color:var(--muted); }
    .flex { display:flex; gap:12px; align-items:center; }
    .col { flex:1; }

    /* Responsiveness */
    @media (max-width:520px){
      thead { display:none; }
      table, tbody, tr, td { display:block; width:100%; }
      tr { margin-bottom:10px; border-radius:8px; background:white; box-shadow:0 6px 18px rgba(10,20,40,0.04); padding:10px; }
      td { padding:6px 0; border-bottom:0; }
      td::before { content: attr(data-label); font-weight:600; display:block; color:var(--muted); margin-bottom:6px; }
      .modal-dialog{max-width:95%;padding:12px}
      .btn{padding:8px}
    }
  </style>
</head>
<body>
<header>
<div class="logo">B</div>
<div>BUK Shuttle — Admin</div>
<div style="margin-left:auto;display:flex;align-items:center;gap:12px">
  <div class="muted">Signed in as <?=htmlspecialchars($admin['email'] ?? '')?></div>
  <button id="adminLogout" class="btn ghost" style="background:transparent;color:#fff;border:1px solid rgba(255,255,255,0.12)">Logout</button>
</div>
</header>

<main class="container">
<section id="overview" class="page active">
<h2>Overview</h2>
<div class="cards">
  <div class="card"><div class="label">Passengers</div><div class="value"><?=number_format($passengers)?></div></div>
  <div class="card"><div class="label">Drivers</div><div class="value"><?=number_format($drivers)?></div></div>
  <div class="card"><div class="label">Tickets</div><div class="value"><?=number_format($tickets_total)?></div></div>
  <div class="card"><div class="label">Revenue</div><div class="value">₦<?=number_format($revenue,2)?></div></div>
</div>
</section>

<section id="passenger" class="page">
<h2>Passengers</h2>
<div style="display:flex;gap:8px;margin-bottom:8px">
  <button class="btn primary" id="addPassengerBtn">Add Passenger</button>
  <button class="btn" id="refreshPassengers">Refresh</button>
</div>
<div class="table-wrap">
  <table id="passengerTable">
    <thead><tr><th>Name</th><th>Email</th><th>Wallet</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
    <tbody id="passengerBody"><tr><td colspan="6">Loading...</td></tr></tbody>
  </table>
</div>
</section>

<section id="driver" class="page">
<h2>Drivers</h2>
<div style="display:flex;gap:8px;margin-bottom:8px">
  <button class="btn primary" id="addDriverBtn">Add Driver</button>
  <button class="btn" id="refreshDrivers">Refresh</button>
</div>
<div class="table-wrap">
  <table id="driverTable">
    <thead><tr><th>Name</th><th>Email</th><th>Bus</th><th>Scanned</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
    <tbody id="driverBody"><tr><td colspan="7">Loading...</td></tr></tbody>
  </table>
</div>
</section>

<section id="funds" class="page">
<h2>Funds & Transactions</h2>
<div style="display:flex;gap:8px;margin-bottom:8px">
  <button class="btn" id="refreshTransactions">Refresh</button>
  <a href="?action=export_csv" class="btn primary" style="text-decoration:none;padding:8px 12px">Export Tickets CSV</a>
</div>
<div class="table-wrap">
  <table id="txTable">
    <thead><tr><th>ID</th><th>Passenger</th><th>Type</th><th>Amount</th><th>Reference</th><th>Date</th></tr></thead>
    <tbody id="txBody"><tr><td colspan="6">Loading...</td></tr></tbody>
  </table>
</div>
</section>

<section id="tickets" class="page">
<h2>Tickets</h2>
<div style="display:flex;gap:8px;margin-bottom:8px">
  <button class="btn" id="refreshTickets">Refresh</button>
</div>
<div class="table-wrap">
  <table id="ticketsTable">
    <thead><tr><th>ID</th><th>Ticket Code</th><th>Passenger</th><th>Route</th><th>Status</th><th>Fare</th><th>Date</th><th>Actions</th></tr></thead>
    <tbody id="ticketsBody"><tr><td colspan="8">Loading...</td></tr></tbody>
  </table>
</div>
</section>

<section id="profile" class="page">
<h2>Profile</h2>
<div class="card">
  <form id="adminProfileForm" onsubmit="return false;">
    <label>Name</label>
    <input id="adminName" type="text" value="<?=htmlspecialchars($admin['name'] ?? '')?>">
    <label style="margin-top:8px">Email</label>
    <input id="adminEmail" type="email" value="<?=htmlspecialchars($admin['email'] ?? '')?>" disabled>
    <div style="display:flex;gap:8px;margin-top:12px">
      <button id="saveAdminProfile" class="btn primary">Save</button>
      <button id="changeAdminPwd" class="btn">Change Password</button>
    </div>
  </form>
</div>
</section>
</main>

<nav class="bottom-nav" role="navigation">
<button data-target="overview" class="active">Overview</button>
<button data-target="passenger">Passengers</button>
<button data-target="driver">Drivers</button>
<button data-target="funds">Funds</button>
<button data-target="tickets">Tickets</button>
<button data-target="profile">Profile</button>
</nav>

<div id="modal" class="modal" aria-hidden="true"><div class="modal-dialog" id="modalDialog"></div></div>

<script>
const $ = s => document.querySelector(s);
const $$ = s => Array.from(document.querySelectorAll(s));
function ajax(data){
  const url = window.location.pathname;
  return fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json' },
    body: new URLSearchParams(data)
  }).then(res => res.text().then(txt => { try { return JSON.parse(txt); } catch (e) { return { error: 'Invalid server response', raw: txt }; } }));
}

/* Generic modal helpers (message/confirm/prompt) */
function showModal(html){
  const m = $('#modal');
  $('#modalDialog').innerHTML = html + '<div style="text-align:right;margin-top:12px"><button id="closeModal" class="btn ghost">Close</button></div>';
  m.classList.add('open');
  document.getElementById('closeModal').addEventListener('click', ()=> m.classList.remove('open'));
}
function hideModal(){
  $('#modal').classList.remove('open');
}
function showMessage(msg, opts={}){ showModal(`<div style="color:${opts.color || 'black'}">${msg}</div>`); return Promise.resolve(); }
function showConfirm(msg){
  return new Promise(resolve=>{
    const m = $('#modal');
    $('#modalDialog').innerHTML = `<div style="margin-bottom:12px">${escapeHtml(msg)}</div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button id="mdlOk" class="btn primary">OK</button>
        <button id="mdlCancel" class="btn">Cancel</button>
      </div>`;
    m.classList.add('open');
    setTimeout(()=>{ document.getElementById('mdlOk').onclick = ()=>{ m.classList.remove('open'); resolve(true); }; document.getElementById('mdlCancel').onclick = ()=>{ m.classList.remove('open'); resolve(false); }; },20);
  });
}
function showPrompt(label, {placeholder='', type='text'} = {}){
  return new Promise(resolve=>{
    const m = $('#modal');
    const inputType = type === 'password' ? 'password' : 'text';
    $('#modalDialog').innerHTML = `<label style="font-weight:700">${escapeHtml(label)}</label>
      <input id="mdlInput" type="${inputType}" placeholder="${escapeHtml(placeholder)}" style="width:100%;padding:8px;margin-top:8px;border-radius:6px;border:1px solid #ddd">
      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px">
        <button id="mdlOk" class="btn primary">OK</button>
        <button id="mdlCancel" class="btn">Cancel</button>
      </div>`;
    m.classList.add('open');
    setTimeout(()=>{
      document.getElementById('mdlOk').onclick = ()=>{ const v = document.getElementById('mdlInput').value; m.classList.remove('open'); resolve(v); };
      document.getElementById('mdlCancel').onclick = ()=>{ m.classList.remove('open'); resolve(null); };
      document.getElementById('mdlInput').focus();
    },20);
  });
}

function escapeHtml(s){ if(s === null || s === undefined) return ''; return String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]); }

function setActive(name){
  $$('.page').forEach(p=>p.classList.toggle('active', p.id===name));
  $$('.bottom-nav button').forEach(b=>b.classList.toggle('active', b.dataset.target===name));
  if(name==='passenger') loadPassengers();
  if(name==='driver') loadDrivers();
  if(name==='funds') loadTransactions();
  if(name==='tickets') loadTickets();
}
$$('.bottom-nav button').forEach(b=>b.addEventListener('click', ()=> setActive(b.dataset.target)));

/* LOGOUT */
$('#adminLogout').addEventListener('click', async ()=> {
  if(!await showConfirm('Logout?')) return;
  fetch('../public/logout.php', { credentials: 'same-origin' }).then(()=>location.href='../public/login.php');
});

/* Passengers */
function loadPassengers(){
  ajax({action:'list_passengers'}).then(rows=>{
    const body = $('#passengerBody');
    if(!rows || rows.length===0){ body.innerHTML = '<tr><td colspan="6">No passengers</td></tr>'; return; }
    body.innerHTML = rows.map(r=>`<tr>
      <td>${escapeHtml(r.name)}</td>
      <td>${escapeHtml(r.email)}</td>
      <td>₦${Number(r.wallet_balance).toFixed(2)}</td>
      <td>${r.status}</td>
      <td>${r.created_at}</td>
      <td class="nowrap">
        <button class="btn view" data-id="${r.id}" onclick="viewPassenger(${r.id})">View</button>
        <button class="btn ghost" onclick="editPassenger(${r.id})">Edit</button>
        <button class="btn warn" onclick="suspendPassenger(${r.id})">${r.status==='active' ? 'Suspend' : 'Activate'}</button>
        <button class="btn danger" onclick="deletePassenger(${r.id})">Delete</button>
      </td>
    </tr>`).join('');
  });
}

function addPassenger(){
  const html = `<h3>Add Passenger</h3>
  <label>Name</label><input id="p_name"><label>Email</label><input id="p_email" type="email"><label>Wallet</label><input id="p_wallet" type="number" value="0">
  <div style="margin-top:12px"><button id="pSubmit" class="btn primary">Create</button><button id="pCancel" class="btn">Cancel</button></div>
  <div id="pMsg" class="small" style="margin-top:8px"></div>`;
  showModal(html);
  setTimeout(()=>{
    $('#pCancel').onclick = () => $('#modal').classList.remove('open');
    $('#pSubmit').onclick = () => {
      const name = $('#p_name').value.trim(), email = $('#p_email').value.trim(), wallet = $('#p_wallet').value;
      if(!name || !email){ $('#pMsg').textContent='Missing fields'; return; }
      ajax({action:'add_passenger', name, email, wallet}).then(r=>{ if(r.success){ $('#modal').classList.remove('open'); loadPassengers(); } else $('#pMsg').textContent = r.error || 'Error'; });
    };
  },30);
}

function editPassenger(id){
  ajax({action:'view_passenger', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const p = r.passenger;
    const html = `<h3>Edit Passenger</h3>
      <label>Name</label><input id="p_name" value="${escapeHtml(p.name)}"><label>Email</label><input id="p_email" type="email" value="${escapeHtml(p.email)}">
      <label>Wallet (read only)</label><input id="p_wallet" type="text" value="${Number(p.wallet_balance).toFixed(2)}" disabled>
      <label>Status</label>
      <select id="p_status">
        <option value="active"${p.status==='active'?' selected':''}>Active</option>
        <option value="suspended"${p.status==='suspended'?' selected':''}>Suspended</option>
      </select>
      <div style="margin-top:12px"><button id="pSave" class="btn primary">Save</button><button id="pCancel" class="btn">Cancel</button></div>
      <div style="margin-top:8px"><button id="adjustWallet" class="btn">Adjust Wallet</button></div>
      <div id="pMsg" class="small" style="margin-top:8px"></div>`;
    showModal(html);
    setTimeout(()=>{
      $('#pCancel').onclick = ()=> $('#modal').classList.remove('open');
      $('#pSave').onclick = ()=> {
        const name = $('#p_name').value.trim(), email = $('#p_email').value.trim(), status = $('#p_status').value;
        ajax({action:'edit_passenger', id, name, email, status}).then(res=>{ if(res.success){ $('#modal').classList.remove('open'); loadPassengers(); } else $('#pMsg').textContent = res.error || 'Error'; });
      };
      $('#adjustWallet').onclick = async ()=> {
        const amt = await showPrompt('Amount to add (use negative to remove):', {placeholder:'0', type:'text'});
        if(amt === null) return;
        ajax({action:'adjust_wallet', id, amount:amt}).then(res=>{ if(res.success){ showMessage('Adjusted', {color:'green'}); loadPassengers(); } else showMessage(res.error || 'Error', {color:'red'}); });
      };
    },30);
  });
}

async function suspendPassenger(id){
  if(!await showConfirm('Toggle passenger status?')) return;
  ajax({action:'view_passenger', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const newStatus = r.passenger.status === 'active' ? 'suspended' : 'active';
    ajax({action:'edit_passenger', id, name:r.passenger.name, email:r.passenger.email, status:newStatus}).then(res=>{ if(res.success) loadPassengers(); else showModal('<div style="color:#b00020">'+(res.error||'Error')+'</div>'); });
  });
}

async function deletePassenger(id){
  if(!await showConfirm('Delete passenger and all related data?')) return;
  ajax({action:'delete_passenger', id}).then(r=>{ if(r.success) loadPassengers(); else showModal('<div style="color:#b00020">'+(r.error||'Error')+'</div>'); });
}

window.viewPassenger = function(id){
  ajax({action:'view_passenger', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const p=r.passenger;
    let html = `<h3>Passenger: ${escapeHtml(p.name)}</h3>
      <div style="display:flex;gap:12px"><div style="flex:1"><strong>Email</strong><div>${escapeHtml(p.email)}</div></div>
      <div style="flex:1"><strong>Wallet</strong><div>₦${Number(p.wallet_balance).toFixed(2)}</div></div></div>
      <h4 style="margin-top:12px">Tickets</h4>
      <div class="table-wrap"><table><thead><tr><th>ID</th><th>Code</th><th>Route</th><th>Status</th><th>Fare</th><th>Date</th></tr></thead><tbody>${r.tickets.map(t=>`<tr><td>${t.id}</td><td>${escapeHtml(t.ticket_code||'')}</td><td>${escapeHtml(t.route)}</td><td>${t.status}</td><td>₦${Number(t.fare).toFixed(2)}</td><td>${t.created_at}</td></tr>`).join('')}</tbody></table></div>
      <h4 style="margin-top:12px">Transactions</h4>
      <div class="table-wrap"><table><thead><tr><th>ID</th><th>Type</th><th>Amount</th><th>Ref</th><th>Date</th></tr></thead><tbody>${r.transactions.map(tx=>`<tr><td>${tx.id}</td><td>${tx.type}</td><td>₦${Number(tx.amount).toFixed(2)}</td><td>${escapeHtml(tx.reference||'-')}</td><td>${tx.created_at}</td></tr>`).join('')}</tbody></table></div>`;
    showModal(html);
  });
};

/* Drivers tab */
function loadDrivers(){
  ajax({action:'list_drivers'}).then(rows=>{
    const body = $('#driverBody');
    if(!rows || rows.length===0){ body.innerHTML = '<tr><td colspan="7">No drivers</td></tr>'; return; }
    body.innerHTML = rows.map(r=>`<tr>
      <td>${escapeHtml(r.name)}</td>
      <td>${escapeHtml(r.email)}</td>
      <td>${escapeHtml(r.bus_number||'')}</td>
      <td>${r.tickets_scanned}</td>
      <td>${r.status}</td>
      <td>${r.created_at}</td>
      <td class="nowrap">
        <button class="btn view" onclick="viewDriver(${r.id})">View</button>
        <button class="btn ghost" onclick="editDriver(${r.id})">Edit</button>
        <button class="btn warn" onclick="suspendDriver(${r.id})">${r.status==='active'?'Suspend':'Activate'}</button>
        <button class="btn danger" onclick="deleteDriver(${r.id})">Delete</button>
      </td>
    </tr>`).join('');
  });
}

function addDriver(){
  const html = `<h3>Add Driver</h3>
  <label>Name</label><input id="d_name"><label>Email</label><input id="d_email" type="email"><label>Bus</label><input id="d_bus"><label>Driver ID (optional)</label><input id="d_driverid">
  <div style="margin-top:12px"><button id="dSubmit" class="btn primary">Create</button><button id="dCancel" class="btn">Cancel</button></div>
  <div id="dMsg" class="small" style="margin-top:8px"></div>`;
  showModal(html);
  setTimeout(()=>{
    $('#dCancel').onclick = () => $('#modal').classList.remove('open');
    $('#dSubmit').onclick = () => {
      const name = $('#d_name').value.trim(), email = $('#d_email').value.trim(), bus = $('#d_bus').value.trim(), driverid = $('#d_driverid').value.trim();
      if(!name || !email){ $('#dMsg').textContent='Missing fields'; return; }
      ajax({action:'add_driver', name, email, bus, driver_identifier:driverid}).then(r=>{ if(r.success){ $('#modal').classList.remove('open'); loadDrivers(); } else $('#dMsg').textContent = r.error || 'Error'; });
    };
  },30);
}

function editDriver(id){
  ajax({action:'view_driver', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const d = r.driver;
    const html = `<h3>Edit Driver</h3>
      <label>Name</label><input id="d_name" value="${escapeHtml(d.name)}"><label>Email</label><input id="d_email" type="email" value="${escapeHtml(d.email)}">
      <label>Bus</label><input id="d_bus" value="${escapeHtml(d.bus_number||'')}">
      <label>Status</label><select id="d_status"><option value="active"${d.status==='active'?' selected':''}>Active</option><option value="suspended"${d.status==='suspended'?' selected':''}>Suspended</option></select>
      <div style="margin-top:12px"><button id="dSave" class="btn primary">Save</button><button id="dCancel" class="btn">Cancel</button></div>
      <div id="dMsg" class="small" style="margin-top:8px"></div>`;
    showModal(html);
    setTimeout(()=>{
      $('#dCancel').onclick = ()=> $('#modal').classList.remove('open');
      $('#dSave').onclick = ()=> {
        const name = $('#d_name').value.trim(), email = $('#d_email').value.trim(), bus = $('#d_bus').value.trim(), status = $('#d_status').value;
        ajax({action:'edit_driver', id, name, email, bus, status}).then(res=>{ if(res.success){ $('#modal').classList.remove('open'); loadDrivers(); } else $('#dMsg').textContent = res.error || 'Error'; });
      };
    },30);
  });
}

async function suspendDriver(id){
  if(!await showConfirm('Toggle driver status?')) return;
  ajax({action:'view_driver', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const newStatus = r.driver.status === 'active' ? 'suspended' : 'active';
    ajax({action:'edit_driver', id, name:r.driver.name, email:r.driver.email, bus:r.driver.bus_number, status:newStatus}).then(res=>{ if(res.success) loadDrivers(); else showModal('<div style="color:#b00020">'+(res.error||'Error')+'</div>'); });
  });
}

async function deleteDriver(id){
  if(!await showConfirm('Delete driver and all related data?')) return;
  ajax({action:'delete_driver', id}).then(r=>{ if(r.success) loadDrivers(); else showModal('<div style="color:#b00020">'+(r.error||'Error')+'</div>'); });
}

window.viewDriver = function(id){
  ajax({action:'view_driver', id}).then(r=>{
    if(r.error) return showModal('<div style="color:#b00020">'+r.error+'</div>');
    const d=r.driver;
    let html = `<h3>Driver: ${escapeHtml(d.name)}</h3>
      <div style="display:flex;gap:12px"><div style="flex:1"><strong>Email</strong><div>${escapeHtml(d.email)}</div></div>
      <div style="flex:1"><strong>Driver ID</strong><div>${escapeHtml(d.driver_id)}</div></div>
      <div style="flex:1"><strong>Tickets Scanned</strong><div>${d.tickets_scanned}</div></div></div>
      <h4 style="margin-top:12px">Trips</h4>
      <div class="table-wrap"><table><thead><tr><th>ID</th><th>Started</th><th>Ended</th><th>Bus</th><th>Status</th></tr></thead><tbody>${r.trips.map(t=>`<tr><td>${t.id}</td><td>${t.started_at}</td><td>${t.ended_at||'-'}</td><td>${escapeHtml(t.bus_number||'-')}</td><td>${t.status}</td></tr>`).join('')}</tbody></table></div>`;
    showModal(html);
  });
};

/* Tickets tab */
function loadTickets(){
  ajax({action:'list_tickets'}).then(rows=>{
    const body = $('#ticketsBody');
    if(!rows || rows.length===0){ body.innerHTML = '<tr><td colspan="8">No tickets</td></tr>'; return; }
    body.innerHTML = rows.map(r=>`<tr>
      <td>${r.id}</td>
      <td>${escapeHtml(r.ticket_code||'')}</td>
      <td>${escapeHtml(r.passenger)}</td>
      <td>${escapeHtml(r.route)}</td>
      <td>${r.status}</td>
      <td>₦${Number(r.fare).toFixed(2)}</td>
      <td>${r.created_at}</td>
      <td class="nowrap">
        <button class="btn view" onclick="viewTicket('${r.ticket_code ? r.ticket_code : r.id}')">View</button>
        <button class="btn ghost" onclick="adminTicketAction('${r.ticket_code ? r.ticket_code : r.id}', 'cancel')">Cancel</button>
        <button class="btn warn" onclick="adminTicketAction('${r.ticket_code ? r.ticket_code : r.id}', 'refund')">Refund</button>
        <button class="btn" onclick="rescheduleTicket('${r.ticket_code ? r.ticket_code : r.id}')">Reschedule</button>
      </td>
    </tr>`).join('');
  });
}

function viewTicket(identifier){
  ajax({action:'list_tickets'}).then(rows=>{
    const t = rows.find(x => (x.ticket_code && x.ticket_code == identifier) || x.id == identifier);
    if(!t) return showModal('<div style="color:#b00020">Not found</div>');
    const html = `<h3>Ticket #${t.id}</h3>
      <div><strong>Ticket Code:</strong> ${escapeHtml(t.ticket_code || '')}</div>
      <div><strong>Passenger:</strong> ${escapeHtml(t.passenger)}</div>
      <div><strong>Route:</strong> ${escapeHtml(t.route)}</div>
      <div><strong>Status:</strong> ${t.status}</div>
      <div><strong>Fare:</strong> ₦${Number(t.fare).toFixed(2)}</div>
      <div style="margin-top:12px"><button id="refundNow" class="btn warn">Refund</button> <button id="cancelNow" class="btn danger">Cancel</button></div>`;
    showModal(html);
    setTimeout(()=>{
      document.getElementById('refundNow').onclick = ()=> adminTicketAction(t.ticket_code ? t.ticket_code : t.id, 'refund');
      document.getElementById('cancelNow').onclick = ()=> adminTicketAction(t.ticket_code ? t.ticket_code : t.id, 'cancel');
    },20);
  });
}

async function adminTicketAction(identifier, type){
  if(type === 'refund' && !await showConfirm('Refund this ticket and credit passenger?')) return;
  if(type === 'cancel' && !await showConfirm('Cancel this ticket?')) return;
  const data = {action:'ticket_action', tid: identifier, type: type};
  if(type === 'reschedule'){
    const newr = await showPrompt('New route:');
    if(!newr) return;
    data.new_route = newr;
  }
  ajax(data).then(r=>{ if(r.success){ showMessage('Done', {color:'green'}); loadTickets(); loadPassengers(); loadTransactions(); } else showMessage(r.error || 'Error', {color:'red'}); });
}

function rescheduleTicket(identifier){
  showPrompt('New route:').then(newr=>{ if(!newr) return; ajax({action:'ticket_action', tid: identifier, type:'reschedule', new_route:newr}).then(r=>{ if(r.success) loadTickets(); else showMessage(r.error||'Error', {color:'red'}); }); });
}

/* Transactions (funds) */
function loadTransactions(){
  ajax({action:'list_transactions'}).then(rows=>{
    const body = $('#txBody');
    if(!rows || rows.length===0){ body.innerHTML = '<tr><td colspan="6">No transactions</td></tr>'; return; }
    body.innerHTML = rows.map(r=>`<tr><td>${r.id}</td><td>${escapeHtml(r.passenger)}</td><td>${r.type}</td><td>₦${Number(r.amount).toFixed(2)}</td><td>${escapeHtml(r.reference||'-')}</td><td>${r.created_at}</td></tr>`).join('');
  });
}

/* Admin profile */
$('#saveAdminProfile').addEventListener('click', ()=>{
  const name = $('#adminName').value.trim();
  if(!name) return showMessage('Name required', {color:'red'});
  ajax({action:'update_admin_profile', name}).then(res=>{
    if(res && res.success) showMessage('Saved', {color:'green'}); else showMessage(res.error || 'Error', {color:'red'});
  });
});
$('#changeAdminPwd').addEventListener('click', async ()=>{
  const old = await showPrompt('Old password:', {type:'password'}); if(!old) return;
  const nw = await showPrompt('New password (min 6):', {type:'password'}); if(!nw) return;
  if(nw.length < 6) return showMessage('Too short', {color:'red'});
  ajax({action:'change_admin_password', old, new: nw}).then(res=>{
    if(res && res.success) showMessage('Password changed', {color:'green'}); else showMessage(res.error || 'Error', {color:'red'});
  });
});

/* small helpers */
function escapeHtml(s){ if(s === null || s === undefined) return ''; return String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]); }

/* UI bindings */
$('#addPassengerBtn').addEventListener('click', addPassenger);
$('#refreshPassengers').addEventListener('click', loadPassengers);
$('#addDriverBtn').addEventListener('click', addDriver);
$('#refreshDrivers').addEventListener('click', loadDrivers);
$('#refreshTickets').addEventListener('click', loadTickets);
$('#refreshTransactions').addEventListener('click', loadTransactions);

/* initial load */
loadPassengers(); loadDrivers(); loadTickets(); loadTransactions();
</script>
</body>
</html>