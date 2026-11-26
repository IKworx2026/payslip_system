<?php
/**
 * Split-screen auth layout (login / MFA).
 * Optional: $authTitle, $authSub, $authArtTitle, $authArtSub
 */
$authTitle = $authTitle ?? 'Welcome Back';
$authSub = $authSub ?? 'Enter your credentials to sign in';
$authArtTitle = $authArtTitle ?? 'Payroll, simplified.';
$authArtSub = $authArtSub ?? 'Create, review, and export payslips from one calm workspace.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($authTitle) ?> · IKWorx</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>" />
</head>
<body>
<div class="auth-shell">
  <div class="auth-form-pane">
    <div class="auth-form-inner">
      <div class="auth-brand">
        <div class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
            <path d="M4 8h16M4 12h10M4 16h14" stroke-linecap="round"/>
            <rect x="3" y="5" width="18" height="14" rx="3"/>
          </svg>
        </div>
        <div class="brand-text">PAYSLIP<span>IKWorx HR</span></div>
      </div>
      <h1 class="auth-title"><?= htmlspecialchars($authTitle) ?></h1>
      <p class="auth-sub"><?= htmlspecialchars($authSub) ?></p>
