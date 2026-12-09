<?php
require_once 'config.php';

$pageTitle = 'Privacy Policy'; $active = '';
$contactEmail = defined('CLUB_EMAIL') ? CLUB_EMAIL : 'club@example.com';   // set CLUB_EMAIL in config.php
$updated = '8 December 2026';
require 'includes/header.php';
?>
<div class="container auth">
  <div class="card legal" style="max-width:820px;margin:0 auto">
    <span class="eyebrow">Legal</span>
    <h1>Privacy Policy</h1>
    <p class="muted">Last updated: <?= e($updated) ?></p>

    <p>This Privacy Policy explains what personal data <?= e(CLUB_NAME) ?> ("we", "us", "the club") collects when you use this website, why we collect it, and the choices you have. By creating an account you confirm that you have read it.</p>

    <h2>1. Data we collect</h2>
    <ul>
      <li><strong>Account details:</strong> full name, email address and a password. Your password is stored only as a secure hash, we cannot read it.</li>
      <li><strong>Verification details:</strong> depending on the method you choose, your JMI email address (@jmi.ac.in), a photo of your student ID card (JPG/PNG), or confirmation of the one-time registration fee.</li>
      <li><strong>Activity on the site:</strong> event bookings, QR tickets and check-in records, tournament participation, poll votes, notifications sent to you and donations you make.</li>
      <li><strong>Payment information:</strong> payments are processed by Razorpay. We receive only the payment status, amount, order/payment IDs and the details needed to issue your invoice or receipt. We never see or store your card, UPI PIN or net-banking credentials.</li>
      <li><strong>Technical data:</strong> session cookies and basic server logs (such as IP address and browser type) used to keep you logged in and keep the site secure.</li>
    </ul>

    <h2>2. How we use your data</h2>
    <ul>
      <li>To create and verify your account, including sending one-time codes (OTP) to your email.</li>
      <li>To manage event bookings, issue QR tickets, run check-in and announce winners.</li>
      <li>To process payments and generate invoices and receipts.</li>
      <li>To send you notifications about events, results and club activity.</li>
      <li>To run polls and show results to club admins.</li>
      <li>To protect the site against fraud, abuse and unauthorised access.</li>
    </ul>

    <h2>3. Who can see your data</h2>
    <p>Your data is visible to club administrators who need it to run the club. We use these service providers to operate the site: <strong>Razorpay</strong> (payments) and an <strong>email provider</strong> (SMTP) for OTPs and messages. Your winner name or participation may be shown publicly on an event page. We do not sell your personal data, and we do not share it with advertisers.</p>

    <h2>4. ID card photos</h2>
    <p>If you verify with an ID card photo, the image is used only to confirm that you are a student, and is accessible only to administrators. Please do not upload anything other than your student ID. We may delete the photo once verification is complete.</p>

    <h2>5. Cookies</h2>
    <p>We use only essential cookies, such as the session cookie that keeps you logged in. We do not use advertising or cross-site tracking cookies.</p>

    <h2>6. How long we keep data</h2>
    <p>We keep your data while your account is active and as long as needed to run the club and meet legal or accounting obligations (for example, payment and invoice records). Unverified accounts may be removed after the verification period ends.</p>

    <h2>7. Security</h2>
    <p>We use reasonable safeguards, including hashed passwords, access limited to admins and encrypted connections (HTTPS). No system is perfectly secure, so we cannot guarantee absolute security.</p>

    <h2>8. Your rights</h2>
    <p>In line with the Digital Personal Data Protection Act, 2023 (India), you may ask us to access, correct or delete your personal data, and to withdraw consent, by emailing <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>. Deleting your data may mean we can no longer provide your account, bookings or tickets. Records we must keep by law may be retained.</p>

    <h2>9. Children</h2>
    <p>This site is intended for college students and adults. If you are under 18, please use it only with a parent or guardian's consent.</p>

    <h2>10. Changes to this policy</h2>
    <p>We may update this policy from time to time. The date above shows the latest version. Continued use of the site after a change means you accept the updated policy.</p>

    <h2>11. Contact</h2>
    <p>Questions or requests: <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>. See also our <a href="terms.php">Terms &amp; Conditions</a>.</p>
  </div>
</div>
<style>
  .legal h2{font-size:1.15rem;margin:1.8rem 0 .5rem}
  .legal ul{padding-left:1.2rem;margin:.4rem 0}
  .legal li{margin:.35rem 0}
  .legal p{line-height:1.65}
</style>
<?php require 'includes/footer.php'; ?>