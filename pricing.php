<?php
/**
 * InvoQuick — pricing.php
 * Public pricing page. If logged in, highlights current plan.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$currentUser = getCurrentUser();
$userPlan    = $currentUser['plan'] ?? '';
$userEmail   = $currentUser['email'] ?? '';

// Pre-fill checkout email helper
function checkoutUrl(string $base, string $email): string {
    if ($email === '') return $base;
    return $base . (str_contains($base, '?') ? '&' : '?') . 'checkout[email]=' . urlencode($email);
}

$pageTitle = 'Pricing — Simple, Transparent Plans';
$metaDesc  = 'InvoQuick pricing: Free forever, Pro Rs. 999/mo, Business Rs. 1,999/mo. FBR-ready, NTN, STRN & WHT calculator built-in. Zero setup fee.';
require_once __DIR__ . '/includes/header.php';
?>

<main>

  <!-- Hero -->
  <section style="background:linear-gradient(135deg,#0F0C29 0%,#302B63 60%,#24243e 100%);
                  padding:4.5rem 0 3.5rem;color:#fff;text-align:center">
    <div class="container">
      <h1 style="font-family:var(--font-display);font-size:clamp(2rem,5vw,3rem);font-weight:800;color:#fff;margin-bottom:.75rem">
        Simple, Transparent Pricing
      </h1>
      <p style="color:rgba(255,255,255,.75);font-size:1.05rem;max-width:500px;margin:0 auto 2rem">
        Start free. Upgrade when you need more. Cancel anytime — no questions asked.
      </p>

      <!-- Billing toggle -->
      <div class="d-flex align-items-center justify-content-center gap-3">
        <span class="billing-label-m fw-bold" style="color:#fff">Monthly</span>
        <div class="form-check form-switch m-0">
          <input class="form-check-input" type="checkbox" role="switch"
                 id="billingToggle" style="width:48px;height:26px;cursor:pointer">
        </div>
        <span class="billing-label-y" style="color:rgba(255,255,255,.7)">
          Yearly
          <span class="badge ms-1" style="background:var(--accent);color:#fff;font-size:.7rem;font-weight:700">
            Save 30%
          </span>
        </span>
      </div>
    </div>
  </section>

  <!-- Pricing Cards -->
  <section style="background:var(--bg);padding:3rem 0 5rem">
    <div class="container">
      <div class="row g-4 justify-content-center align-items-stretch">

        <!-- FREE -->
        <div class="col-12 col-md-6 col-lg-4">
          <div class="pricing-card h-100 <?= $userPlan === 'free' ? 'popular' : '' ?>">
            <?php if ($userPlan === 'free'): ?>
            <div class="pricing-popular-badge">
              <i class="bi bi-check-circle-fill me-1"></i>Your Current Plan
            </div>
            <?php endif; ?>

            <div class="pricing-plan-name">Free</div>
            <div class="pricing-desc">Perfect to try InvoQuick. No time limit.</div>
            <div class="pricing-price mb-1">
              <sup>$</sup>0<span class="per">/mo</span>
            </div>
            <div class="text-muted small mb-3">Free forever</div>
            <hr style="border-color:var(--border)">
            <ul class="check-list my-3">
              <li><i class="bi bi-check-circle-fill"></i> Up to <?= FREE_INVOICE_LIMIT ?> invoices</li>
              <li><i class="bi bi-check-circle-fill"></i> Unlimited clients</li>
              <li><i class="bi bi-check-circle-fill"></i> PDF via browser print</li>
              <li><i class="bi bi-check-circle-fill"></i> Multi-currency (18+)</li>
              <li><i class="bi bi-check-circle-fill"></i> Tax &amp; discount support</li>
              <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Custom logo / branding</span></li>
              <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Email invoices to clients</span></li>
              <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Shareable invoice links</span></li>
            </ul>

            <?php if ($userPlan === 'free'): ?>
            <button class="btn btn-outline-secondary w-100 disabled" disabled>
              <i class="bi bi-check2 me-1"></i>Current Plan
            </button>
            <?php elseif ($currentUser): ?>
            <button class="btn btn-outline-secondary w-100 disabled" disabled>
              Already on Pro / Business
            </button>
            <?php else: ?>
            <a href="<?= APP_URL ?>/register.php" class="btn btn-outline-primary w-100">
              Get Started Free
            </a>
            <?php endif; ?>
          </div>
        </div>

        <!-- PRO -->
        <div class="col-12 col-md-6 col-lg-4">
          <div class="pricing-card popular h-100">
            <div class="pricing-popular-badge">
              <?php if ($userPlan === 'pro'): ?>
              <i class="bi bi-check-circle-fill me-1"></i>Your Current Plan
              <?php else: ?>
              <i class="bi bi-stars me-1"></i>Most Popular
              <?php endif; ?>
            </div>

            <div class="pricing-plan-name" style="color:var(--primary)">Pro</div>
            <div class="pricing-desc">For freelancers &amp; consultants. FBR-ready with WHT calculator.</div>
            <div class="pricing-price mb-1">
              <span style="font-size:1.5rem;font-weight:800">Rs. 999</span>
              <span class="per" style="font-size:.9rem">/mo</span>
            </div>
            <div class="text-muted small mb-3" style="min-height:1.3rem">
              <span id="proYearlyNote" class="d-none">Billed as Rs. 8,999/yr (Save 25%)</span>
              <span id="proMonthlyNote">Billed monthly</span>
            </div>
            <hr style="border-color:var(--border)">
            <ul class="check-list my-3">
              <li><i class="bi bi-check-circle-fill"></i> <strong>Unlimited</strong> invoices</li>
              <li><i class="bi bi-check-circle-fill"></i> Custom logo &amp; branding</li>
              <li><i class="bi bi-check-circle-fill"></i> Email invoices to clients</li>
              <li><i class="bi bi-check-circle-fill"></i> Shareable invoice links</li>
              <li><i class="bi bi-check-circle-fill"></i> Payment tracking</li>
              <li><i class="bi bi-check-circle-fill"></i> Tax &amp; discount support</li>
              <li><i class="bi bi-check-circle-fill"></i> All 18+ currencies</li>
              <li><i class="bi bi-check-circle-fill"></i> Dashboard analytics</li>
            </ul>

            <?php if ($userPlan === 'pro'): ?>
            <button class="btn btn-primary w-100 disabled" disabled>
              <i class="bi bi-check2 me-1"></i>Current Plan
            </button>
            <a href="<?= APP_URL ?>/settings.php?tab=billing"
               class="btn btn-outline-secondary w-100 mt-2 btn-sm">
              Manage Subscription <i class="bi bi-gear-fill ms-1"></i>
            </a>
            <?php elseif ($userPlan === 'business'): ?>
            <button class="btn btn-outline-secondary w-100 disabled" disabled>
              You're on Business Plan
            </button>
            <?php else: ?>
            <a href="<?= APP_URL ?>/upgrade.php?plan=pro&billing=monthly"
               id="proUpgradeBtn"
               data-monthly-url="<?= APP_URL ?>/upgrade.php?plan=pro&billing=monthly"
               data-yearly-url="<?= APP_URL ?>/upgrade.php?plan=pro&billing=yearly"
               class="btn btn-primary w-100">
              <i class="bi bi-lightning-fill me-1"></i>Upgrade to Pro
            </a>
            <?php endif; ?>
          </div>
        </div>

        <!-- BUSINESS -->
        <div class="col-12 col-md-6 col-lg-4">
          <div class="pricing-card h-100 <?= $userPlan === 'business' ? 'popular' : '' ?>">
            <?php if ($userPlan === 'business'): ?>
            <div class="pricing-popular-badge">
              <i class="bi bi-check-circle-fill me-1"></i>Your Current Plan
            </div>
            <?php endif; ?>

            <div class="pricing-plan-name">Business</div>
            <div class="pricing-desc">For growing SMEs, agencies &amp; high-volume billing.</div>
            <div class="pricing-price mb-1">
              <span style="font-size:1.5rem;font-weight:800">Rs. 1,999</span>
              <span class="per" style="font-size:.9rem">/mo</span>
            </div>
            <div class="text-muted small mb-3" style="min-height:1.3rem">
              <span id="bizYearlyNote" class="d-none">Billed as Rs. 17,999/yr (Save 25%)</span>
              <span id="bizMonthlyNote">Billed monthly</span>
            </div>
            <hr style="border-color:var(--border)">
            <ul class="check-list my-3">
              <li><i class="bi bi-check-circle-fill"></i> Everything in Pro</li>
              <li><i class="bi bi-check-circle-fill"></i> Priority email support</li>
              <li><i class="bi bi-check-circle-fill"></i> Bulk invoice export</li>
              <li><i class="bi bi-check-circle-fill"></i> Advanced reporting</li>
              <li><i class="bi bi-check-circle-fill"></i> Multiple payment methods</li>
              <li><i class="bi bi-check-circle-fill"></i> Early access to new features</li>
              <li><i class="bi bi-check-circle-fill"></i> Dedicated onboarding</li>
            </ul>

            <?php if ($userPlan === 'business'): ?>
            <button class="btn btn-outline-primary w-100 disabled" disabled>
              <i class="bi bi-check2 me-1"></i>Current Plan
            </button>
            <a href="<?= APP_URL ?>/settings.php?tab=billing"
               class="btn btn-outline-secondary w-100 mt-2 btn-sm">
              Manage Subscription <i class="bi bi-gear-fill ms-1"></i>
            </a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/upgrade.php?plan=business&billing=monthly"
               id="bizUpgradeBtn"
               data-monthly-url="<?= APP_URL ?>/upgrade.php?plan=business&billing=monthly"
               data-yearly-url="<?= APP_URL ?>/upgrade.php?plan=business&billing=yearly"
               class="btn btn-outline-primary w-100">
              Get Business
            </a>
            <?php endif; ?>
          </div>
        </div>

      </div><!-- /row -->

      <!-- Trust line -->
      <p class="text-center text-muted small mt-4 mb-0">
        <i class="bi bi-shield-check me-1 text-success"></i>
        Cards &amp; Apple Pay via Stripe &nbsp;&bull;&nbsp;
        <i class="bi bi-bank2 me-1 text-primary"></i>Direct Habib Metro Bank Transfer &nbsp;&bull;&nbsp;
        <i class="bi bi-phone-fill me-1 text-danger"></i>JazzCash &amp; Easypaisa &nbsp;&bull;&nbsp;
        <i class="bi bi-globe2 me-1"></i>Payoneer
      </p>
    </div>
  </section>

  <!-- Feature comparison table -->
  <section style="background:var(--surface);padding:4rem 0;border-top:1px solid var(--border)">
    <div class="container">
      <h2 class="section-heading mb-4">Full Feature Comparison</h2>
      <div class="table-responsive">
        <table class="table" style="font-size:.9rem">
          <thead>
            <tr>
              <th style="width:40%">Feature</th>
              <th class="text-center">Free</th>
              <th class="text-center" style="color:var(--primary)">Pro</th>
              <th class="text-center">Business</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $features = [
              ['Invoices', '5 total', 'Unlimited', 'Unlimited'],
              ['Clients', 'Unlimited', 'Unlimited', 'Unlimited'],
              ['PDF Export (browser print)', '✓', '✓', '✓'],
              ['Multi-currency + PKR default', '✓', '✓', '✓'],
              ['NTN + STRN on invoice', '✓', '✓', '✓'],
              ['WHT Calculator (Section 153)', '—', '✓', '✓'],
              ['Invoice Type (B2B / B2C / Export)', '—', '✓', '✓'],
              ['Client ATL / Filer status', '—', '✓', '✓'],
              ['PSEB 0.25% export tax mode', '—', '✓', '✓'],
              ['Tax & discount support', '✓', '✓', '✓'],
              ['Custom logo & branding', '—', '✓', '✓'],
              ['Email invoices to clients', '—', '✓', '✓'],
              ['Shareable invoice links', '—', '✓', '✓'],
              ['Payment tracking', '—', '✓', '✓'],
              ['Bank / JazzCash / Easypaisa on invoice', '✓', '✓', '✓'],
              ['Priority support', '—', '—', '✓'],
              ['Bulk invoice export', '—', '—', '✓'],
              ['Advanced reporting', '—', '—', '✓'],
              ['Early FBR PRAL digital API access', '—', '—', '✓'],
            ];
            foreach ($features as [$feat, $free, $pro, $biz]):
            ?>
            <tr>
              <td><?= e($feat) ?></td>
              <td class="text-center <?= $free === '—' ? 'text-muted' : ($free === '✓' ? 'text-success' : '') ?>">
                <?= $free === '✓' ? '<i class="bi bi-check-circle-fill text-success"></i>' : ($free === '—' ? '<i class="bi bi-dash text-muted"></i>' : e($free)) ?>
              </td>
              <td class="text-center <?= $pro === '—' ? 'text-muted' : '' ?>" style="<?= $pro !== '—' ? 'background:var(--primary-light)' : '' ?>">
                <?= $pro === '✓' ? '<i class="bi bi-check-circle-fill text-primary"></i>' : ($pro === '—' ? '<i class="bi bi-dash text-muted"></i>' : '<strong>' . e($pro) . '</strong>') ?>
              </td>
              <td class="text-center <?= $biz === '—' ? 'text-muted' : 'text-success' ?>">
                <?= $biz === '✓' ? '<i class="bi bi-check-circle-fill text-success"></i>' : ($biz === '—' ? '<i class="bi bi-dash text-muted"></i>' : e($biz)) ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section style="background:var(--bg);padding:4rem 0">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-12 col-lg-7">
          <h2 class="section-heading mb-4">Questions About Billing</h2>
          <div class="accordion" id="pricingFaq">

            <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
              <h2 class="accordion-header">
                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#pf1">
                  How does the free plan work?
                </button>
              </h2>
              <div id="pf1" class="accordion-collapse collapse show" data-bs-parent="#pricingFaq">
                <div class="accordion-body text-muted">
                  The free plan lets you create up to 5 invoices with no expiry and no credit card. It's a lifetime free tier — not a trial. Upgrade to Pro when you need more.
                </div>
              </div>
            </div>

            <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#pf2">
                  How do I receive payments in Pakistan?
                </button>
              </h2>
              <div id="pf2" class="accordion-collapse collapse" data-bs-parent="#pricingFaq">
                <div class="accordion-body text-muted">
                  Add your Payoneer email in Settings → Payment Details. Your clients (USA, UK, Canada) pay you via Payoneer. Payoneer pays out to your Pakistani bank (HBL, UBL, MCB, Meezan) every 2 weeks. Our plan payments are also processed via LemonSqueezy which supports Payoneer payouts.
                </div>
              </div>
            </div>

            <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#pf3">
                  Can I cancel my subscription anytime?
                </button>
              </h2>
              <div id="pf3" class="accordion-collapse collapse" data-bs-parent="#pricingFaq">
                <div class="accordion-body text-muted">
                  Yes. Cancel anytime from Settings → Billing or via the LemonSqueezy customer portal. You keep access until the end of your paid period, then automatically downgrade to Free.
                </div>
              </div>
            </div>

            <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#pf4">
                  What payment methods are accepted for subscriptions?
                </button>
              </h2>
              <div id="pf4" class="accordion-collapse collapse" data-bs-parent="#pricingFaq">
                <div class="accordion-body text-muted">
                  LemonSqueezy accepts all major credit/debit cards (Visa, Mastercard, Amex) and PayPal. Payments are secure and encrypted.
                </div>
              </div>
            </div>

            <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
              <h2 class="accordion-header">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#pf5">
                  Does InvoQuick calculate Withholding Tax (WHT Section 153)?
                </button>
              </h2>
              <div id="pf5" class="accordion-collapse collapse" data-bs-parent="#pricingFaq">
                <div class="accordion-body text-muted">
                  Yes! Pro and Business plans include an automated WHT calculator. Simply enter your client's deduction rate (e.g. 4.5% for active filers, 8% for non-filers). InvoQuick automatically calculates the deducted tax and highlights the final Net Payable amount on your invoice.
                </div>
              </div>
            </div>

          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:linear-gradient(135deg,var(--primary),#7C3AED);padding:4rem 0;text-align:center">
    <div class="container text-white">
      <h2 style="font-family:var(--font-display);font-size:2rem;font-weight:800;color:#fff;margin-bottom:.75rem">
        Pakistan ka Smartest Invoicing Tool — Free Forever
      </h2>
      <p style="color:rgba(255,255,255,.8);margin-bottom:1.75rem">
        FBR-ready. NTN + STRN + WHT calculation built-in. Zero setup fee.
      </p>
      <?php if (!$currentUser): ?>
      <a href="<?= APP_URL ?>/register.php" class="btn btn-hero-primary me-2">
        <i class="bi bi-rocket-takeoff-fill me-1"></i>Create Free Account
      </a>
      <a href="<?= APP_URL ?>/login.php" class="btn btn-hero-ghost">Already have an account?</a>
      <?php else: ?>
      <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-hero-primary">
        <i class="bi bi-plus-lg me-1"></i>Create New Invoice
      </a>
      <?php endif; ?>
    </div>
  </section>

</main>

<script>
// Extended pricing toggle to also update note spans
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.getElementById('billingToggle');
  if (!toggle) return;

  toggle.addEventListener('change', () => {
    const yearly = toggle.checked;

    // Yearly notes
    ['proYearlyNote','bizYearlyNote'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.classList.toggle('d-none', !yearly);
    });
    ['proMonthlyNote','bizMonthlyNote'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.classList.toggle('d-none', yearly);
    });

    // Update upgrade button URLs
    ['proUpgradeBtn','bizUpgradeBtn'].forEach(id => {
      const btn = document.getElementById(id);
      if (!btn) return;
      btn.href = yearly ? btn.dataset.yearlyUrl : btn.dataset.monthlyUrl;
    });
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
