<?php
require_once 'config.php';

$pageTitle = 'Terms & Conditions'; $active = '';
$contactEmail = defined('CLUB_EMAIL') ? CLUB_EMAIL : 'club@example.com';   // set CLUB_EMAIL in config.php
$updated = '8 December 2026';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card legal" style="max-width:820px;margin:0 auto">
    <span class="eyebrow">Legal</span>
    <h1>Terms &amp; Conditions</h1>
    <p class="muted">Last updated: <?= e($updated) ?></p>

    <p>Welcome to <?= e(CLUB_NAME) ?>. By creating an account or using this website you agree to these Terms &amp; Conditions and our <a href="privacy.php">Privacy Policy</a>. If you do not agree, please do not use the site.</p>

    <h2>1. Eligibility and accounts</h2>
    <ul>
      <li>You must give correct information when you register and keep your login details private. You are responsible for everything done through your account.</li>
      <li>One person, one account. Do not create accounts for others or use someone else's identity.</li>
      <li>We may suspend or delete accounts that give false information or break these terms.</li>
    </ul>

    <h2>2. Verification</h2>
    <ul>
      <li>To unlock bookings you must verify within <strong>48 hours</strong> of registering, by one of: a valid JMI email (@jmi.ac.in), a clear photo of your student ID card, or the one-time registration fee for people without a JMI email or ID card.</li>
      <li>Uploading a fake, edited or someone else's ID is not allowed and leads to removal from the club.</li>
      <li>Accounts not verified in time may be restricted or removed.</li>
    </ul>

    <h2>3. Registration fee</h2>
    <p>The one-time registration fee is <strong>&#8377;20</strong>. It is <strong>non-refundable</strong>, including if your account is not verified in time or is later closed for breaking these terms.</p>

    <h2>4. Bookings, tickets and check-in</h2>
    <ul>
      <li>A booking is confirmed only after successful payment (where the event is paid).</li>
      <li>QR tickets are released by the club admins for each event, are personal to you and must not be shared, copied or sold.</li>
      <li>Bookings close once an event is locked or a winner is announced.</li>
      <li>You must show your QR ticket at check-in. Entry may be refused if the ticket is invalid or already used.</li>
    </ul>

    <h2>5. Payments, refunds and donations</h2>
    <ul>
      <li>Payments are processed securely by Razorpay. We do not store your card or bank details.</li>
      <li>Event fees are refundable only if the club cancels the event, or if the event page says otherwise. Approved refunds go back to the original payment method and may take several working days.</li>
      <li>Donations are voluntary and non-refundable. A receipt is issued after a successful donation.</li>
      <li>If money is deducted but your booking or donation does not show, contact us with your payment ID and we will look into it.</li>
    </ul>

    <h2>6. Tournaments and results</h2>
    <p>Teams, brackets, points and winners are decided by the club admins and their decision is final. Cheating, hacking, abuse or unsportsmanlike behaviour can lead to disqualification and removal.</p>

    <h2>7. Acceptable use</h2>
    <p>You agree not to:</p>
    <ul>
      <li>break the law or harass, threaten or discriminate against others;</li>
      <li>try to hack, overload or bypass security of the site, including the ticket scanner and payment flow;</li>
      <li>manipulate polls or votes, or use fake accounts;</li>
      <li>upload harmful, offensive or unlawful content.</li>
    </ul>

    <h2>8. Notifications and polls</h2>
    <p>By registering you agree to receive club notifications and emails (such as OTPs, event updates and results) on this site and by email. Poll votes are visible to the admins.</p>

    <h2>9. Content and intellectual property</h2>
    <p>The site design, name, logo and clips belong to <?= e(CLUB_NAME) ?> or the respective owners. You may not copy or reuse them without permission. Game names and trademarks belong to their owners.</p>

    <h2>10. Disclaimer and limitation of liability</h2>
    <p>The site is provided "as is". We try to keep it available and accurate but do not promise that it will always be error-free or uninterrupted. To the extent allowed by law, the club and its members are not liable for indirect losses, or for losses caused by events outside our control. Attending events is at your own risk.</p>

    <h2>11. Suspension and termination</h2>
    <p>We may suspend or terminate your access at any time if you break these terms. You may stop using the site, or ask for your account to be deleted, by emailing us.</p>

    <h2>12. Changes to these terms</h2>
    <p>We may update these terms. The date above shows the latest version, and continued use means you accept the changes.</p>

    <h2>13. Governing law</h2>
    <p>These terms are governed by the laws of India. Any dispute is subject to the courts at New Delhi.</p>

    <h2>14. Contact</h2>
    <p>Questions: <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
  </div>
</div>
<style>
  .legal h2{font-size:1.15rem;margin:1.8rem 0 .5rem}
  .legal ul{padding-left:1.2rem;margin:.4rem 0}
  .legal li{margin:.35rem 0}
  .legal p{line-height:1.65}
</style>
<?php require 'includes/footer.php'; ?>