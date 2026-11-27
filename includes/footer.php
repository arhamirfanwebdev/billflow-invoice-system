<?php
/**
 * InvoQuick — includes/footer.php
 * App footer + Bootstrap JS + custom app.js.
 */
?>

<!-- ── Footer ─────────────────────────────────────────── -->
<footer class="app-footer mt-auto">
  <div class="container">
    <div class="row align-items-center py-4 gy-3">

      <!-- Brand -->
      <div class="col-12 col-md-4 text-center text-md-start">
        <a href="<?= APP_URL ?>/" class="brand-logo text-decoration-none">
          <span class="brand-icon brand-icon-sm"><i class="bi bi-lightning-fill"></i></span>
          <span class="brand-text fw-bold"><?= APP_NAME ?></span>
        </a>
        <p class="text-muted small mt-1 mb-0">
          Professional invoicing for freelancers &amp; small businesses.
        </p>
      </div>

      <!-- Links -->
      <div class="col-12 col-md-4">
        <ul class="list-inline text-center mb-0">
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/" class="footer-link">Home</a>
          </li>
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/pricing.php" class="footer-link">Pricing</a>
          </li>
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/register.php" class="footer-link">Sign Up</a>
          </li>
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/login.php" class="footer-link">Login</a>
          </li>
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/privacy.php" class="footer-link">Privacy Policy</a>
          </li>
          <li class="list-inline-item">
            <a href="<?= APP_URL ?>/feedback.php" class="footer-link">Support &amp; Feedback</a>
          </li>
        </ul>
      </div>

      <!-- Copyright -->
      <div class="col-12 col-md-4 text-center text-md-end">
        <p class="text-muted small mb-0">
          &copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.
        </p>
        <p class="text-muted small mb-0">
          Cards &amp; Wallets via <strong>Stripe</strong> &bull; <strong>PayFast</strong> &bull; <strong>Payoneer</strong>
        </p>
        <!-- PWA Install prompt trigger if available -->
        <button id="pwaInstallBtn" class="btn btn-sm btn-outline-primary mt-2 d-none" style="font-size: .75rem;">
          <i class="bi bi-phone me-1"></i>Install App on Device
        </button>
      </div>

    </div>
  </div>
</footer>
<!-- ── /Footer ────────────────────────────────────────── -->

<!-- Bootstrap 5.3.3 JS Bundle (Latest) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- App JavaScript -->
<script src="<?= APP_URL ?>/assets/js/app.js"></script>

<!-- Service Worker Registration for PWA -->
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('<?= APP_URL ?>/sw.js')
      .then(reg => {
        console.log('InvoQuick PWA ServiceWorker registered with scope:', reg.scope);
      })
      .catch(err => {
        console.log('ServiceWorker registration failed:', err);
      });
  });
}

// PWA Install prompt handling
let deferredPrompt;
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  deferredPrompt = e;
  const installBtn = document.getElementById('pwaInstallBtn');
  if (installBtn) {
    installBtn.classList.remove('d-none');
    installBtn.addEventListener('click', () => {
      installBtn.classList.add('d-none');
      deferredPrompt.prompt();
      deferredPrompt.userChoice.then((choiceResult) => {
        if (choiceResult.outcome === 'accepted') {
          console.log('User installed the InvoQuick PWA');
        }
        deferredPrompt = null;
      });
    });
  }
});
</script>

<?= isset($extraScripts) ? $extraScripts : '' ?>

</body>
</html>
