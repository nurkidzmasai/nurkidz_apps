<?php
// ===== MAIN PAGE (security rules, then the page) =====
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-src https://www.google.com https://maps.google.com; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Nurkidz Attendance</title>
  <meta name="theme-color" content="#14264a">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="Nurkidz">
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="icon" href="images/logo_nurkidz.jpg">
  <link rel="apple-touch-icon" href="images/logo_nurkidz.jpg">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600&family=Nunito+Sans:opsz,wght@6..12,400;6..12,600;6..12,700&display=swap">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div id="root"><p class="loading">Loading…</p></div>
  <dialog id="modal"></dialog>
  <div id="toast" role="status" aria-live="polite"></div>
  <script src="js/core.js"></script>
  <script src="js/dashboard.js"></script>
  <script src="js/timesheets.js"></script>
  <script src="js/timeoff.js"></script>
  <script src="js/exitpass.js"></script>
  <script src="js/payroll.js"></script>
  <script src="js/settings.js"></script>
  <script src="js/app.js"></script>
</body>
</html>
