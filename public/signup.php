<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$errors = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    // CSRF validation
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors = "Invalid request.";
    } else {
        $role = $_POST['role'] ?? '';

        if($role === 'passenger'){
            $name = trim($_POST['passengerName'] ?? '');
            $email = strtolower(trim($_POST['passengerEmail'] ?? ''));
            $pass_raw = trim($_POST['passengerPassword'] ?? '');

            if(!$name || !$email || !$pass_raw || !filter_var($email, FILTER_VALIDATE_EMAIL)){
                $errors = "Please fill in all fields with valid values.";
            } else {
                // checks passenger table for existing account
                $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ?");
                $stmt->execute([$email]);
                if($stmt->fetch()){
                    $errors = "Email already exists!";
                } else {
                    //  checks drivers table for existing account
                    $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ?");
                    $stmt->execute([$email]);
                    if($stmt->fetch()){
                        $errors = "Email is already registered as a driver. Use a different email.";
                    } else {
                        $pass = password_hash($pass_raw, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare("INSERT INTO passengers (name,email,password) VALUES (?,?,?)");
                        $stmt->execute([$name,$email,$pass]);
                        // redirect to login.
                        $success = "Account created — redirecting to login...";
                    }
                }
            }
        }

        if($role === 'driver'){
            $driver_id = trim($_POST['driverID'] ?? '');
            $name = trim($_POST['driverName'] ?? '');
            $email = strtolower(trim($_POST['driverEmail'] ?? ''));
            $pass_raw = trim($_POST['driverPassword'] ?? '');

            if(!$driver_id || !$name || !$email || !$pass_raw || !filter_var($email, FILTER_VALIDATE_EMAIL)){
                $errors = "Please fill in all fields with valid values.";
            } else {
                // ensure driver id or email do not exist
                $stmt = $pdo->prepare("SELECT id FROM drivers WHERE email = ? OR driver_id = ?");
                $stmt->execute([$email,$driver_id]);
                if($stmt->fetch()){
                    $errors = "Driver ID or Email already exists!";
                } else {
                    //  ensure email do not exist
                    $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ?");
                    $stmt->execute([$email]);
                    if($stmt->fetch()){
                        $errors = "Email is already registered. Use a different email.";
                    } else {
                        $pass = password_hash($pass_raw, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare("INSERT INTO drivers (driver_id,name,email,password) VALUES (?,?,?,?)");
                        $stmt->execute([$driver_id,$name,$email,$pass]);
                        // redirect to login.
                        $success = "Account created — redirecting to login...";
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Signup | BUK Shuttle</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>
<style>
:root {
  --primary-color: #1e90ff;
  --secondary-color: #0056b3;
  --bg-light: #f4f8ff;
  --white: #fff;
  --text-dark: #333;
  --shadow: 0 4px 15px rgba(0,0,0,0.08);
  --radius: 12px;
}
body {
  margin:0; padding:0; font-family:"Poppins",sans-serif;
  background: linear-gradient(135deg,#e9f3ff,#ffffff);
  display:flex; justify-content:center; align-items:center; min-height:100vh;
}
.auth-container {
  background: var(--white); padding:2.5rem 2rem; border-radius:var(--radius);
  box-shadow:var(--shadow); width:90%; max-width:430px; text-align:center;
}
h2 { margin-bottom:1.5rem; color:var(--secondary-color); font-size:1.8rem; font-weight:600; }
.switch-tabs { display:flex; justify-content:space-around; margin-bottom:1.5rem;
  background:#f0f4ff; border-radius:50px; padding:4px; border:1px solid #dbe7ff;
}
.switch { flex:1; background:transparent; border:none; padding:10px 0; cursor:pointer;
  font-weight:500; border-radius:50px; color:#555; transition: all 0.3s ease;
}
.switch.active { background: var(--primary-color); color: var(--white);
  box-shadow:0 3px 10px rgba(30,144,255,0.3);
}
.auth-form { display:none; flex-direction:column; gap:1rem; margin-top:1rem; }
.auth-form.active { display:flex; }
.auth-form input { padding:0.85rem 1rem; border-radius:var(--radius); border:1px solid #ccd9ff;
  font-size:1rem; outline:none; transition:border 0.3s, box-shadow 0.3s; }
.auth-form input:focus { border-color:var(--primary-color); box-shadow:0 0 6px rgba(30,144,255,0.2); }
.btn { background:var(--primary-color); color:var(--white); border:none; padding:0.9rem;
  border-radius:var(--radius); cursor:pointer; font-weight:600; transition: background 0.3s, transform 0.2s; }
.btn:hover { background:#007bff; transform:translateY(-2px); }
p { margin-top:1.2rem; color:#444; font-size:0.95rem; }
a { color:var(--primary-color); text-decoration:none; font-weight:500; }
a:hover { text-decoration:underline; }
@media (max-width:480px){ .auth-container{padding:2rem 1.5rem;} h2{font-size:1.5rem;} .btn{font-size:0.95rem;} }
</style>

<?php if($success): ?>
<meta http-equiv="refresh" content="3;url=login.php">
<?php endif; ?>
</head>
<body>
<div class="auth-container">
<h2>Create an Account</h2>

<?php if($errors): ?>
  <p style="color:red;"><?= htmlspecialchars($errors) ?></p>
<?php endif; ?>

<?php if($success): ?>
  <p style="color:green;"><?= htmlspecialchars($success) ?></p>
  <script>
    // Redirect to login after 3 seconds
    setTimeout(function(){ window.location.href = 'login.php'; }, 3000);
  </script>
<?php endif; ?>

<div class="switch-tabs">
  <button id="passengerBtn" class="switch active">Passenger</button>
  <button id="driverBtn" class="switch">Driver</button>
</div>

<form id="passengerForm" class="auth-form active" method="POST" novalidate>
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
  <input type="hidden" name="role" value="passenger">
  <input type="text" name="passengerName" placeholder="Full Name" required>
  <input type="email" name="passengerEmail" placeholder="Email" required>
  <input type="password" name="passengerPassword" placeholder="Password" required>
  <button type="submit" class="btn">Sign Up as Passenger</button>
</form>

<form id="driverForm" class="auth-form" method="POST" novalidate>
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
  <input type="hidden" name="role" value="driver">
  <input type="text" name="driverID" placeholder="Driver ID Number" required>
  <input type="text" name="driverName" placeholder="Full Name" required>
  <input type="email" name="driverEmail" placeholder=" Email" required>
  <input type="password" name="driverPassword" placeholder="Password" required>
  <button type="submit" class="btn">Sign Up as Driver</button>
</form>

<p>Already have an account? <a href="login.php">Login</a></p>
</div>

<script>
const passengerBtn = document.getElementById("passengerBtn");
const driverBtn = document.getElementById("driverBtn");
const passengerForm = document.getElementById("passengerForm");
const driverForm = document.getElementById("driverForm");

passengerBtn.addEventListener("click", ()=>{
  passengerBtn.classList.add("active");
  driverBtn.classList.remove("active");
  passengerForm.classList.add("active");
  driverForm.classList.remove("active");
});

driverBtn.addEventListener("click", ()=>{
  driverBtn.classList.add("active");
  passengerBtn.classList.remove("active");
  driverForm.classList.add("active");
  passengerForm.classList.remove("active");
});
</script>
</body>
</html>