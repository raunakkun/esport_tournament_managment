<?php
require_once 'config.php';
if (!isLoggedIn() || isAdmin()) redirect('login.php');
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$stmt = $pdo->prepare("SELECT full_name, email FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$u = $stmt->fetch();

// Public "wall of supporters" (non-anonymous, last 8)
$wall = $pdo->query("SELECT donor_name, amount, message, paid_at FROM donations
                     WHERE payment_status='success' AND is_anonymous=0 ORDER BY paid_at DESC LIMIT 8")->fetchAll();
$totalRaised = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM donations WHERE payment_status='success'")->fetchColumn();

$pageTitle = 'Donate'; $active = 'donate';
require 'includes/header.php';
?>
<div class="container" style="padding:2rem 0;max-width:760px">
  <span class="eyebrow">Support the club</span>
  <h1 style="margin:.2rem 0">Make a donation</h1>
  <p class="muted">Every rupee goes towards tournaments, equipment and community events. You get an instant receipt after paying.
    So far raised: <strong>&#8377;<?= e(number_format($totalRaised, 0)) ?></strong></p>

  <section class="card" style="padding:1.5rem">
    <div id="donErr" class="alert alert-danger" style="display:none;margin-bottom:1rem"></div>

    <label class="label" for="amount">Amount (&#8377;)</label>
    <div class="row" style="gap:.5rem;flex-wrap:wrap;margin:.5rem 0">
      <?php foreach ([100, 250, 500, 1000, 2500] as $p): ?>
        <button type="button" class="btn btn-sm chip" data-amt="<?= $p ?>">&#8377;<?= $p ?></button>
      <?php endforeach; ?>
    </div>
    <input class="input" id="amount" type="number" min="10" max="100000" step="1" placeholder="Enter amount (min 10)" required>

    <label class="label" for="message" style="margin-top:1rem;display:block">Message (optional)</label>
    <textarea class="input" id="message" maxlength="500" rows="3" placeholder="Say something nice"></textarea>

    <label style="display:flex;gap:.5rem;align-items:center;margin:1rem 0">
      <input type="checkbox" id="anon"> Hide my name on the public supporters list
    </label>

    <button class="btn btn-primary" id="payBtn" type="button"><?= icon('heart', 18) ?> Donate now</button>
  </section>

  <?php if ($wall): ?>
  <h2 style="margin-top:2rem">Recent supporters</h2>
  <div class="card" style="padding:1rem 1.5rem">
    <?php foreach ($wall as $w): ?>
      <div style="padding:.6rem 0;border-bottom:1px solid rgba(255,255,255,.08)">
        <strong><?= e($w['donor_name']) ?></strong> donated &#8377;<?= e(number_format($w['amount'], 0)) ?>
        <?php if ($w['message']): ?><br><span class="muted small">&ldquo;<?= e($w['message']) ?>&rdquo;</span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <p style="margin-top:1.5rem"><a href="my_donations.php">View my donations &rarr;</a></p>
</div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
  const csrf = <?= json_encode($_SESSION['csrf']) ?>;
  const amt  = document.getElementById('amount');
  const btn  = document.getElementById('payBtn');
  const err  = document.getElementById('donErr');

  const readJson = async r => {
    const t = await r.text();
    try { return JSON.parse(t); }
    catch (e) { throw new Error('Server sent an unexpected response (HTTP ' + r.status + ').'); }
  };
  const showErr = m => { err.textContent = m; err.style.display = 'block'; btn.disabled = false; };

  document.querySelectorAll('.chip').forEach(c =>
    c.addEventListener('click', () => { amt.value = c.dataset.amt; })
  );

  btn.addEventListener('click', async () => {
    err.style.display = 'none';
    const amount = parseInt(amt.value, 10);
    if (!amount || amount < 10 || amount > 100000) return showErr('Enter an amount between 10 and 100000.');
    btn.disabled = true;

    let order;
    try {
      const r = await fetch('donate_create.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          csrf,
          amount,
          message: document.getElementById('message').value,
          anon: document.getElementById('anon').checked
        })
      });
      order = await readJson(r);
      if (!r.ok || !order.order_id) throw new Error(order.error || 'Could not start payment');
    } catch (e) { return showErr(e.message); }

    const rzp = new Razorpay({
      key: order.key,
      amount: order.amount,
      currency: 'INR',
      order_id: order.order_id,
      name: order.club,
      description: 'Donation ' + order.donation_no,
      prefill: { name: order.name, email: order.email },
      theme: { color: '#4f46e5' },
      handler: async function (resp) {
        try {
          const r = await fetch('donate_verify.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              csrf,
              donation_id: order.donation_id,
              razorpay_payment_id: resp.razorpay_payment_id,
              razorpay_order_id: resp.razorpay_order_id,
              razorpay_signature: resp.razorpay_signature
            })
          });
          const j = await readJson(r);
          if (!r.ok || !j.redirect) throw new Error(j.error || 'Verification failed');
          location.href = j.redirect;
        } catch (e) {
          showErr(e.message + ' If money was deducted, contact us with payment ID ' + resp.razorpay_payment_id);
        }
      },
      modal: { ondismiss: () => { btn.disabled = false; } }
    });
    rzp.on('payment.failed', r =>
      showErr('Payment failed: ' + ((r.error && r.error.description) || 'try again'))
    );
    rzp.open();
  });
})();
</script>
<?php require 'includes/footer.php'; ?>