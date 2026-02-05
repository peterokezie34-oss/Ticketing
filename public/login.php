<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$login_error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $login_error = "Invalid request.";
    } else {
        // Passenger login
        if (isset($_POST['passengerLogin'])) {
            $email = strtolower(trim($_POST['passengerEmail'] ?? ''));
            $pass = trim($_POST['passengerPassword'] ?? '');

            if ($email && $pass && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $stmt = $pdo->prepare("SELECT id, password, status FROM passengers WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($pass, $user['password'])) {
                    if ($user['status'] !== 'active') {
                        $login_error = "Account is not active. Contact support.";
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['user_role'] = "passenger";
                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['passenger_id'] = (int)$user['id'];
                        header("Location: ../passenger/dashboard.php");
                        exit();
                    }
                } else {
                    $login_error = "Invalid Passenger credentials!";
                }
            } else {
                $login_error = "Please enter a valid email and password.";
            }
        }

        // Driver login
        if (isset($_POST['driverLogin'])) {
            $driverIDorEmail = trim($_POST['driverID'] ?? '');
            $pass = trim($_POST['driverPassword'] ?? '');

            if ($driverIDorEmail && $pass) {
                //  login with driver id or email
                $stmt = $pdo->prepare("SELECT * FROM drivers WHERE driver_id = ? OR email = ? LIMIT 1");
                $stmt->execute([$driverIDorEmail, $driverIDorEmail]);
                $user = $stmt->fetch();

                if ($user && password_verify($pass, $user['password'])) {
                    if ($user['status'] !== 'active') {
                        $login_error = "Account is not active. Contact admin.";
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['user_role'] = "driver";
                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['driver_id'] = (int)$user['id'];
                        // store driver identifier too
                        $_SESSION['driver_identifier'] = $user['driver_id'] ?? null;
                        header("Location: ../driver/dashboard.php");
                        exit();
                    }
                } else {
                    $login_error = "Invalid Driver credentials!";
                }
            } else {
                $login_error = "Please fill in all fields!";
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
  <title>Login | BUK Shuttle</title>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>
  <style>
    :root {
      --primary-color: #4da3ff;
      --secondary-color: #007bff;
      --bg-light: #f5f7fa;
      --white: #fff;
      --text-dark: #333;
      --shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
      --radius: 12px;
    }
    body {
      margin: 0;
      padding: 0;
      font-family: "Poppins", sans-serif;
      background: linear-gradient(to bottom right, #e9f1ff, #ffffff);
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
    }
    .auth-container {
      background: var(--white);
      padding: 2.5rem 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      width: 90%;
      max-width: 430px;
      text-align: center;
      animation: fadeIn 0.8s ease;
    }
    h2 {
      margin-bottom: 1.5rem;
      color: var(--secondary-color);
      font-size: 1.8rem;
    }
    .switch-tabs {
      display: flex;
      justify-content: space-around;
      margin-bottom: 1.5rem;
      background: #f1f1f1;
      border-radius: 50px;
      padding: 4px;
    }
    .switch {
      flex: 1;
      background: transparent;
      border: none;
      padding: 10px 0;
      cursor: pointer;
      font-weight: 500;
      border-radius: 50px;
      color: #555;
      transition: 0.3s;
    }
    .switch.active {
      background: var(--primary-color);
      color: var(--white);
      box-shadow: var(--shadow);
    }
    .auth-form {
      display: none;
      flex-direction: column;
      gap: 1rem;
      margin-top: 1rem;
    }
    .auth-form.active {
      display: flex;
      animation: slideUp 0.5s ease;
    }
    .auth-form input {
      padding: 0.8rem 1rem;
      border-radius: var(--radius);
      border: 1px solid #ccc;
      font-size: 1rem;
      outline: none;
      transition: border 0.3s;
    }
    .auth-form input:focus {
      border-color: var(--primary-color);
    }
    .btn {
      background: var(--primary-color);
      color: var(--white);
      border: none;
      padding: 0.9rem;
      border-radius: var(--radius);
      cursor: pointer;
      font-weight: 600;
      transition: 0.3s;
    }
    .btn:hover {
      background: var(--secondary-color);
    }
    p {
      margin-top: 1.2rem;
      color: #444;
      font-size: 0.95rem;
    }
    a {
      color: var(--primary-color);
      text-decoration: none;
      font-weight: 500;
    }
    a:hover {
      text-decoration: underline;
    }
    .error {
      color: red;
      margin-bottom: 1rem;
    }
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes slideUp {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @media (max-width: 480px) {
      .auth-container { padding: 2rem 1.5rem; }
      h2 { font-size: 1.5rem; }
      .btn { font-size: 0.95rem; }
    }
  </style>
</head>

<body>
  <div class="auth-container">
    <h2>Login</h2>

    <?php if($login_error): ?>
      <div class="error"><?= htmlspecialchars($login_error) ?></div>
    <?php endif; ?>

    <div class="switch-tabs">
      <button id="passengerBtn" class="switch active" type="button">Passenger</button>
      <button id="driverBtn" class="switch" type="button">Driver</button>
    </div>

    <!--  Login Form for Passenger -->
    <form id="passengerForm" class="auth-form active" method="POST" novalidate>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
      <input type="email" name="passengerEmail" placeholder="Email" required>
      <input type="password" name="passengerPassword" placeholder="Password" required>
      <button type="submit" name="passengerLogin" class="btn">Login as Passenger</button>
    </form>

    <!--  Login Form for Driver-->
    <form id="driverForm" class="auth-form" method="POST" novalidate>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
      <input type="text" name="driverID" placeholder="Driver ID Number " required>
      <input type="password" name="driverPassword" placeholder="Password" required>
      <button type="submit" name="driverLogin" class="btn">Login as Driver</button>
    </form>

    <p>Don’t have an account? <a href="signup.php">Sign Up</a></p>
  </div>

  <script>
    const passengerBtn = document.getElementById("passengerBtn");
    const driverBtn = document.getElementById("driverBtn");
    const passengerForm = document.getElementById("passengerForm");
    const driverForm = document.getElementById("driverForm");

    passengerBtn.addEventListener("click", () => {
      passengerBtn.classList.add("active");
      driverBtn.classList.remove("active");
      passengerForm.classList.add("active");
      driverForm.classList.remove("active");
    });

    driverBtn.addEventListener("click", () => {
      driverBtn.classList.add("active");
      passengerBtn.classList.remove("active");
      driverForm.classList.add("active");
      passengerForm.classList.remove("active");
    });
  </script>
</body>
</html>