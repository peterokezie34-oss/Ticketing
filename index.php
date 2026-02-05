<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BUK Shuttle Bus E-Ticketing</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root{
      --primary:#5bb0f0;
      --accent:#ffd700;
      --dark:#00264d;
      --max-width:1200px;
      --navbar-height:72px;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; scroll-behavior: smooth; }
    html,body { height: 100%; }
    body { font-family: "Poppins", sans-serif; color: #222; line-height: 1.6; background: #f9f9f9; overflow-x: hidden; padding-top: var(--navbar-height); }

    .container { width: 90%; max-width: var(--max-width); margin: 0 auto; }

    /* Navbar */
    .navbar { position: fixed; top: 0; left: 0; right: 0; height: var(--navbar-height); background: var(--primary); color: #fff; display: flex; align-items: center; z-index: 1000; box-shadow: 0 2px 6px rgba(0,0,0,0.12); }
    .nav-container { width: 100%; max-width: var(--max-width); margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 0 16px; }
    .logo { font-size: 1.25rem; font-weight: 700; display: flex; align-items: center; gap: 8px; color: #fff; text-decoration: none; }
    nav { display: flex; gap: 22px; align-items: center; }
    nav a { color: #fff; text-decoration: none; font-weight: 500; padding: 8px 6px; border-radius: 6px; transition: 0.2s; }
    nav a:hover, nav a:focus { color: #222; background: rgba(255,255,255,0.9); }
    .auth-buttons { display: flex; gap: 10px; align-items: center; }
    .btn { padding: 8px 16px; border-radius: 6px; text-decoration: none; font-weight: 600; transition: 0.2s; display: inline-block; }
    .fill { background: var(--accent); color: var(--primary); }
    .fill:hover { background: #ffcc00; }
    .outline { border: 1px solid rgba(255,255,255,0.85); color: #fff; background: transparent; padding: 7px 14px; }
    .outline:hover { background: #fff; color: var(--primary); }
    .menu-toggle { display: none; font-size: 1.3rem; cursor: pointer; color: #fff; background: transparent; border: none; }

    /* Mobile  layout */
    nav.mobile { display: none; }
    nav.mobile.active { display: flex; flex-direction: column; gap: 12px; padding: 16px; background: var(--primary); position: absolute; top: var(--navbar-height); left: 0; right: 0; box-shadow: 0 4px 12px rgba(0,0,0,0.12); }
    nav.mobile .auth-mobile { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; }
    .auth-mobile .btn { width: 100%; text-align: center; }

    /* Hero */
    .hero { position: relative; min-height: calc(100vh - var(--navbar-height)); display: flex; justify-content: center; align-items: center; overflow: hidden; }
    .carousel { position: absolute; width: 100%; height: 100%; left: 0; top: 0; display: flex; animation: slide 18s infinite ease-in-out; }
    .carousel img { width: 100%; height: 100%; object-fit: cover; flex-shrink: 0; }
    @keyframes slide { 0%,33%{transform:translateX(0);} 36%,66%{transform:translateX(-33.3333%);} 69%,99%{transform:translateX(-66.6667%);} 100%{transform:translateX(0);} }
    .overlay { position: absolute; width: 100%; height: 100%; background: rgba(0,0,0,0.55); z-index:1; }
    .hero-content { position: relative; z-index: 2; text-align: center; color: #fff; padding: 20px; max-width: 900px; margin: 0 16px; }
    .hero-content h1 { font-size: clamp(1.6rem, 4vw, 3rem); font-weight: 700; margin-bottom: 10px; }
    .hero-content p { font-size: clamp(0.9rem, 2.2vw, 1.2rem); margin-bottom: 18px; }
    .cta-btn { background: var(--accent); color: var(--primary); padding: 10px 18px; border-radius: 8px; font-weight: 700; text-decoration: none; display: inline-block; }
    .cta-btn:hover { background: #ffcc00; }

    /* Features */
    .features { padding: 64px 0; text-align: center; background: #fff; }
    .features h2 { color: var(--primary); font-size: clamp(1.4rem, 2.6vw, 2rem); margin-bottom: 28px; }
    .feature-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; width: 90%; margin: auto; }
    .card { background: #f5f7fa; border-radius: 10px; padding: 20px; transition: 0.25s; text-align: left; min-height: 150px; display: flex; flex-direction: column; gap: 8px; }
    .card:hover { background: var(--primary); color: #fff; transform: translateY(-6px); }
    .card i { color: var(--primary); margin-bottom: 6px; }
    .card:hover i { color: var(--accent); }

    /* How It Works */
    .how { background: #eef3f9; padding: 64px 0; text-align: center; }
    .how h2 { color: var(--primary); font-size: clamp(1.4rem, 2.6vw, 2rem); margin-bottom: 28px; }
    .steps { display: flex; flex-wrap: wrap; justify-content: center; gap: 16px; }
    .step { background: #fff; border-radius: 10px; padding: 18px; width: 220px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); transition: 0.25s; text-align: left; }
    .step span { display: inline-block; font-size: 1.6rem; color: var(--primary); margin-bottom: 10px; }

    /* CTA Section */
    .cta { background: linear-gradient(to right, var(--primary), #4a9ad4); color: #fff; padding: 64px 0; text-align: center; }
    .cta-content { width: 90%; margin: auto; max-width: 700px; }
    .cta-content h2 { font-size: clamp(1.2rem, 2.5vw, 2rem); margin-bottom: 12px; }
    .cta-points { list-style: none; margin: 18px 0; text-align: left; padding-left: 0; }
    .cta-points li { margin: 8px 0; display:flex; align-items:center; gap:10px; }

    /* Footer */
    .footer { background: var(--dark); color: #fff; padding: 48px 0 20px; }
    .footer-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 18px; width: 90%; margin: auto; }
    .footer h4 { margin-bottom: 10px; color: var(--accent); }
    .footer ul { list-style: none; }
    .footer ul li { margin: 8px 0; }
    .footer ul li a { color: #fff; text-decoration: none; transition: 0.2s; }
    .footer ul li a:hover { color: var(--accent); }
    .socials a { margin-right: 8px; color: #fff; transition: 0.2s; }
    .socials a:hover { color: var(--accent); }
    .footer-bottom { text-align: center; margin-top: 18px; font-size: 0.9rem; opacity: 0.9; }

    /* Responsiveness */
    @media (max-width: 900px) {
      .menu-toggle { display: block; }
      nav.desktop { display: none; }
      .auth-buttons.desktop { display: none; }
      nav.mobile { display: none; } /* opened via .active */
      body { padding-top: calc(var(--navbar-height)); }
      .hero { min-height: calc(70vh - var(--navbar-height)); }
      .feature-cards { gap: 14px; }
    }
    @media (max-width: 600px) {
      .nav-container { padding: 0 12px; }
      .hero-content { padding: 12px; }
      .cta-points { font-size: 0.95rem; }
      .card { padding: 16px; }
    }

    /* extra accessibility*/
    a:focus { outline: 3px solid rgba(255,215,0,0.3); outline-offset: 2px; border-radius: 6px; }
  </style>

  <script>
    document.addEventListener("DOMContentLoaded", () => {
      const menuToggle = document.getElementById("menu-toggle");
      const mobileNav = document.getElementById("nav-links-mobile");
      const mobileLinks = mobileNav ? mobileNav.querySelectorAll("a") : [];

      function toggleMenu() {
        const expanded = menuToggle.getAttribute("aria-expanded") === "true";
        menuToggle.setAttribute("aria-expanded", String(!expanded));
        mobileNav.classList.toggle("active");
      }

      menuToggle.addEventListener("click", toggleMenu);

      // Close  menu 
      mobileLinks.forEach(link => {
        link.addEventListener("click", () => {
          mobileNav.classList.remove("active");
          menuToggle.setAttribute("aria-expanded", "false");
        });
      });


      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && mobileNav.classList.contains("active")) {
          mobileNav.classList.remove("active");
          menuToggle.setAttribute("aria-expanded", "false");
        }
      });
    });
  </script>
</head>
<body>
  <header class="navbar" role="banner">
    <div class="nav-container">
      <a class="logo" href="index.php" aria-label="BUK Shuttle Home">BUK Shuttle</a>

      <!-- Desktop nav -->
      <nav class="desktop" id="nav-links-desktop" role="navigation" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="#features">Features</a>
        <a href="#how">How It Works</a>
        <a href="#contact">Contact</a>
      </nav>

      <!-- Auth buttons for desktop -->
      <div class="auth-buttons desktop">
        <a href="public/login.php" class="btn outline">Login</a>
        <a href="public/signup.php" class="btn fill">Sign Up</a>
      </div>

      <!-- Mobile menu toggle -->
      <button class="menu-toggle" id="menu-toggle" aria-controls="nav-links-mobile" aria-expanded="false" aria-label="Toggle menu">
        <i class="fa-solid fa-bars"></i>
      </button>
    </div>

    <!-- Mobile nav content  -->
    <nav class="mobile" id="nav-links-mobile" role="navigation" aria-label="Mobile navigation">
      <a href="index.php">Home</a>
      <a href="#features">Features</a>
      <a href="#how">How It Works</a>
      <a href="#contact">Contact</a>

      <!-- Mobile-specific auth area -->
      <div class="auth-mobile" style="margin-top:8px;">
        <a href="public/login.php" class="btn outline">Login</a>
        <a href="public/signup.php" class="btn fill">Sign Up</a>
      </div>
    </nav>
  </header>

  <main>
    <section id="home" class="hero" aria-label="Hero section">
      <div class="carousel" aria-hidden="true">
        <img src="./public/images/bukSenate.jpg" alt="BUK Shuttle 1">
        <img src="./public/images/buksen.jpeg" alt="BUK Shuttle 2">
        <img src="./public/images/vc.jpeg" alt="BUK Shuttle 3">
      </div>
      <div class="overlay" aria-hidden="true"></div>
      <div class="hero-content container">
        <h1>BUK Shuttle Bus E-Ticketing</h1>
        <p>Smart • Transparent • Cashless Transport Solution</p>
        <a href="public/signup.php" class="cta-btn" title="Get Started">Get Started</a>
        <br>
        <br>
        <a href="public/login.php" class="cta-btn" title="Login">Login</a>
      </div>
    </section>

    <section id="features" class="features">
      <div class="container">
        <h2>What Makes Us Different</h2>
        <div class="feature-cards" aria-live="polite">
          <div class="card">
            <h3>Reliable Transport</h3>
            <p>Get timely, efficient shuttle rides across all BUK campuses.</p>
          </div>
          <div class="card">
            <h3>Cashless Payments</h3>
            <p>Recharge your wallet and pay seamlessly—no cash, no stress.</p>
          </div>
          <div class="card">
            <h3>Real-time Tracking</h3>
            <p>Monitor routes, ticket status, and revenue in real-time.</p>
          </div>
        </div>
      </div>
    </section>

    <section id="how" class="how">
      <div class="container">
        <h2>How It Works</h2>
        <div class="steps">
          <div class="step" aria-label="Buy Ticket"><span><i class="fa-solid fa-mobile" aria-hidden="true"></i></span><h4>Buy Ticket</h4><p>Purchase shuttle tickets securely online.</p></div>
          <div class="step" aria-label="Get QR Code"><span><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span><h4>Get QR Code</h4><p>Instantly receive a unique QR code.</p></div>
          <div class="step" aria-label="Board Bus"><span><i class="fa-solid fa-bus" aria-hidden="true"></i></span><h4>Board Bus</h4><p>Scan your QR code and enjoy your ride.</p></div>
        </div>
      </div>
    </section>

    <section class="cta" aria-label="Call to action">
      <div class="container cta-content">
        <h2>Ready to Ride Smarter?</h2>
        <p>No more queues. No cash hassle. Join thousands of BUK students already enjoying fast, transparent rides.</p>
        <ul class="cta-points">
          <li>◉&nbsp;Instant ticket purchase</li>
          <li>◉&nbsp;QR code boarding</li>
          <li>◉&nbsp;Secure cashless payments</li>
        </ul>
        <a href="signup.html" class="btn cta-btn big">Sign Up Now</a>
      </div>
    </section>
  </main>

  <footer class="footer" id="contact" role="contentinfo">
    <div class="footer-grid container">
      <div>
        <h4>About</h4>
        <p>BUK Shuttle Bus E-Ticketing provides a seamless way for students, drivers, and admins to manage transport digitally.</p>
      </div>
      <div>
        <h4>Quick Links</h4>
        <ul>
          <li><a href="index.php">Home</a></li>
          <li><a href="#features">Features</a></li>
          <li><a href="#how">How It Works</a></li>
        </ul>
      </div>
      <div>
        <h4>Contact</h4>
        <p><i class="fa-solid fa-envelope" aria-hidden="true"></i> example@mail.com</p>
        <p><i class="fa-solid fa-phone" aria-hidden="true"></i> +234 800 000 0000</p>
      </div>
      <div>
        <h4>Follow Us</h4>
        <div class="socials" aria-label="Social links">
          <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook" aria-hidden="true"></i></a>
          <a href="#" aria-label="Twitter"><i class="fa-brands fa-twitter" aria-hidden="true"></i></a>
          <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin" aria-hidden="true"></i></a>
          <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram" aria-hidden="true"></i></a>
        </div>
      </div>
    </div>
    <div class="footer-bottom">© 2026 BUK Shuttle E-Ticketing. All Rights Reserved.</div>
  </footer>
</body>
</html>

