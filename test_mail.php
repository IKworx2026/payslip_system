<?php
/**
 * Admin mail diagnostics: DNS + SMTP send test.
 */
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

$cfg = mailer_config();
$success = null;
$error = null;
$details = [];

function mail_dns_txt(string $host): array
{
    $records = @dns_get_record($host, DNS_TXT) ?: [];
    $out = [];
    foreach ($records as $r) {
        if (!empty($r['txt'])) {
            $out[] = $r['txt'];
        }
    }
    return $out;
}

function mail_dns_mx(string $host): array
{
    $records = @dns_get_record($host, DNS_MX) ?: [];
    usort($records, static fn($a, $b) => ((int) ($a['pri'] ?? 0)) <=> ((int) ($b['pri'] ?? 0)));
    $out = [];
    foreach ($records as $r) {
        $out[] = ((int) ($r['pri'] ?? 0)) . ' ' . ($r['target'] ?? '');
    }
    return $out;
}

$domain = 'ikworx.co.za';
$mx = mail_dns_mx($domain);
$txt = mail_dns_txt($domain);
$spf = array_values(array_filter($txt, static fn($t) => stripos($t, 'v=spf1') === 0));

$details['mx'] = $mx;
$details['spf'] = $spf;
$details['txt_other'] = array_values(array_filter($txt, static fn($t) => stripos($t, 'v=spf1') !== 0));
$details['dns_ok'] = count($mx) > 0 && count($spf) > 0;

if (isset($_POST['send_test'])) {
    $to = trim((string) ($_POST['to'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid test recipient email.';
    } else {
        $token = 'TEST-' . date('Ymd-His');
        $result = mailer_send_with_fallback(static function ($mail) use ($to, $token) {
            $mail->clearAddresses();
            $mail->clearBCCs();
            $mail->addAddress($to);
            $mail->Subject = "Payslip System mail test {$token}";
            $mail->isHTML(true);
            $mail->Body = '<p>Mail test from Payslip System.</p>'
                . '<p>Token: <strong>' . htmlspecialchars($token) . '</strong></p>'
                . '<p>Time: ' . htmlspecialchars(date('Y-m-d H:i:s T')) . '</p>';
            $mail->AltBody = "Mail test token {$token} at " . date('Y-m-d H:i:s T');
        });
        if ($result['ok']) {
            $success = "SMTP accepted message via {$result['profile']} to {$to}. Token: {$token}. "
                . 'If it does not arrive, DNS (MX/SPF) on Afrihost still needs fixing.';
        } else {
            $error = $result['error'] ?? 'Send failed.';
        }
    }
}

$pageTitle = 'Mail diagnostics';
$pageEyebrow = 'Settings';
require __DIR__ . '/includes/layout_start.php';
?>
  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="soft-card mb-3">
    <div class="soft-card-header">DNS for <?= htmlspecialchars($domain) ?></div>
    <div class="soft-card-body">
      <?php if ($details['dns_ok']): ?>
        <div class="alert alert-success py-2">MX and SPF look present.</div>
      <?php else: ?>
        <div class="alert alert-danger py-2 mb-3">
          <strong>Mail cannot deliver reliably.</strong>
          This domain has
          <?= count($mx) === 0 ? 'no MX records' : 'MX records' ?>
          and
          <?= count($spf) === 0 ? 'no SPF record' : 'an SPF record' ?>.
          DNS is at Afrihost — add WebHostBox mail records there (not only in cPanel).
        </div>
      <?php endif; ?>

      <p class="mb-1"><strong>MX</strong></p>
      <?php if (empty($mx)): ?>
        <p class="text-danger">None found. Add an MX pointing at your mail host (often <code>innov8tive.dedicated.co.za</code> or as shown in cPanel → Email Deliverability).</p>
      <?php else: ?>
        <ul><?php foreach ($mx as $row): ?><li><code><?= htmlspecialchars($row) ?></code></li><?php endforeach; ?></ul>
      <?php endif; ?>

      <p class="mb-1"><strong>SPF (TXT)</strong></p>
      <?php if (empty($spf)): ?>
        <p class="text-danger">None found. Example to add at Afrihost DNS:</p>
        <pre class="bg-light p-2 rounded">v=spf1 a mx include:innov8tive.dedicated.co.za ~all</pre>
        <p class="small text-muted">Prefer the exact SPF string from cPanel → Email Deliverability → Repair.</p>
      <?php else: ?>
        <ul><?php foreach ($spf as $row): ?><li><code><?= htmlspecialchars($row) ?></code></li><?php endforeach; ?></ul>
      <?php endif; ?>

      <p class="mb-1 mt-3"><strong>SMTP account in use</strong></p>
      <ul class="mb-0">
        <li>Host: <code><?= htmlspecialchars($cfg['host']) ?></code></li>
        <li>User / From: <code><?= htmlspecialchars($cfg['username']) ?></code></li>
        <li>Ports tried: 465 (SSL), then 587 (STARTTLS)</li>
      </ul>
    </div>
  </div>

  <div class="soft-card">
    <div class="soft-card-header">Send test email</div>
    <div class="soft-card-body">
      <form method="POST" class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Recipient</label>
          <input type="email" name="to" class="form-control" required
                 value="<?= htmlspecialchars($_POST['to'] ?? 'madimetjaterencechuene@gmail.com') ?>" />
        </div>
        <div class="col-12">
          <button type="submit" name="send_test" value="1" class="btn btn-primary">
            <i class="bi bi-envelope"></i> Send test
          </button>
        </div>
      </form>
    </div>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
