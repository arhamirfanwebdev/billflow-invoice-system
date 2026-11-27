<?php
/**
 * InvoQuick — index.php
 * Landing page with hero, features, pricing, testimonials, FAQ.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Redirect logged-in users to dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$currentUser = null;
$pageTitle   = 'Professional Invoice Generator for Freelancers';
$metaDesc    = 'InvoQuick — Create professional invoices in seconds. Send invoices, get paid faster. Used by 1,000+ freelancers and small businesses.';

require_once __DIR__ . '/includes/header.php';
?>

<!-- ── Hero ──────────────────────────────────────────────── -->
<section class="land-hero">
  <div class="container position-relative" style="z-index:2">
    <div class="row align-items-center g-5">

      <!-- Text -->
      <div class="col-12 col-lg-6">
        <span class="badge mb-3 px-3 py-2" style="background:rgba(255,255,255,.12);color:#fff;border-radius:20px;font-size:.8rem;font-weight:600;backdrop-filter:blur(10px)">
          <i class="bi bi-stars me-1" style="color:var(--warning)"></i>
          Trusted by 1,000+ freelancers worldwide
        </span>
        <h1 class="hero-headline mb-3">
          Create Professional<br>
          <span style="background:linear-gradient(135deg,#a78bfa,#34d399);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text">
            Invoices in Seconds
          </span>
        </h1>
        <p class="hero-sub mb-4">
          Send stunning invoices, track payments, and get paid faster.
          Built for freelancers and small businesses who mean business.
        </p>
        <div class="hero-cta-wrap mb-4">
          <a href="<?= APP_URL ?>/register.php" class="btn btn-hero-primary">
            <i class="bi bi-rocket-takeoff-fill me-2"></i>Start Free — No Credit Card
          </a>
          <a href="#features" class="btn btn-hero-ghost">
            See How It Works <i class="bi bi-arrow-right ms-1"></i>
          </a>
        </div>
        <div class="d-flex align-items-center gap-3 flex-wrap">
          <div class="d-flex align-items-center gap-1" style="color:rgba(255,255,255,.7);font-size:.82rem">
            <i class="bi bi-shield-fill-check text-success"></i> No credit card required
          </div>
          <div class="d-flex align-items-center gap-1" style="color:rgba(255,255,255,.7);font-size:.82rem">
            <i class="bi bi-lightning-fill" style="color:var(--warning)"></i> Setup in 2 minutes
          </div>
          <div class="d-flex align-items-center gap-1" style="color:rgba(255,255,255,.7);font-size:.82rem">
            <i class="bi bi-globe2" style="color:var(--accent)"></i> Multi-currency support
          </div>
        </div>
      </div>

      <!-- Mini Invoice Preview -->
      <div class="col-12 col-lg-6 d-flex justify-content-center justify-content-lg-end">
        <div class="hero-invoice-preview" style="transform:rotate(2deg)">
          <div class="hero-inv-header">
            <div>
              <div class="hero-inv-title">INVOICE</div>
              <div style="font-size:.72rem;color:var(--text-muted);font-family:var(--font-mono)">#INV-2024</div>
            </div>
            <span class="hero-badge"><i class="bi bi-check-circle-fill me-1"></i>PAID</span>
          </div>

          <div style="display:flex;justify-content:space-between;font-size:.75rem;color:var(--text-muted);margin-bottom:1rem;gap:1rem;flex-wrap:wrap">
            <div><strong style="display:block;color:var(--text);font-size:.8rem">Acme Corp Ltd.</strong>New York, USA</div>
            <div style="text-align:right">
              <div><strong>Date:</strong> Jun 20, 2024</div>
              <div><strong>Due:</strong> Jul 20, 2024</div>
            </div>
          </div>

          <table class="hero-inv-table">
            <thead>
              <tr><th>Description</th><th style="text-align:right">Amount</th></tr>
            </thead>
            <tbody>
              <tr><td>UI/UX Design — Website</td><td style="text-align:right;font-family:var(--font-mono)">$1,200.00</td></tr>
              <tr><td>Frontend Development</td><td style="text-align:right;font-family:var(--font-mono)">$2,400.00</td></tr>
              <tr><td>Consulting (5 hrs)</td><td style="text-align:right;font-family:var(--font-mono)">$500.00</td></tr>
            </tbody>
          </table>

          <div class="hero-inv-total">
            Total: $4,100.00
          </div>

          <div style="margin-top:.75rem;display:flex;align-items:center;gap:.5rem;font-size:.72rem;color:var(--text-muted)">
            <i class="bi bi-credit-card-fill" style="color:var(--primary)"></i>
            Pay via Payoneer or Bank Transfer
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- ── Trust Bar ─────────────────────────────────────────── -->
<section style="background:var(--surface);border-bottom:1px solid var(--border);padding:1.5rem 0">
  <div class="container">
    <div class="row align-items-center text-center gy-3">
      <div class="col-6 col-md-3">
        <div style="font-family:var(--font-display);font-size:1.75rem;font-weight:800;color:var(--primary)">1,000+</div>
        <div style="font-size:.8rem;color:var(--text-muted)">Freelancers</div>
      </div>
      <div class="col-6 col-md-3">
        <div style="font-family:var(--font-display);font-size:1.75rem;font-weight:800;color:var(--accent)">$2M+</div>
        <div style="font-size:.8rem;color:var(--text-muted)">Invoiced</div>
      </div>
      <div class="col-6 col-md-3">
        <div style="font-family:var(--font-display);font-size:1.75rem;font-weight:800;color:var(--warning)">18</div>
        <div style="font-size:.8rem;color:var(--text-muted)">Currencies</div>
      </div>
      <div class="col-6 col-md-3">
        <div style="font-family:var(--font-display);font-size:1.75rem;font-weight:800;color:var(--danger)">4.9★</div>
        <div style="font-size:.8rem;color:var(--text-muted)">User Rating</div>
      </div>
    </div>
  </div>
</section>

<!-- ── Features ──────────────────────────────────────────── -->
<section id="features" class="py-5 py-lg-6" style="background:var(--bg)">
  <div class="container">
    <h2 class="section-heading">Everything You Need to Get Paid</h2>
    <p class="section-sub">Built for freelancers who want professional tools without the complexity.</p>

    <div class="row g-4">

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon"><i class="bi bi-eye-fill"></i></div>
          <div class="feat-title">Live Invoice Preview</div>
          <p class="feat-desc">See your invoice update in real-time as you type. No surprises — what you see is exactly what your client receives.</p>
        </div>
      </div>

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon" style="background:var(--accent-light);color:var(--accent)"><i class="bi bi-file-earmark-pdf-fill"></i></div>
          <div class="feat-title">PDF Export & Print</div>
          <p class="feat-desc">Print or save as PDF instantly with browser's native print. Clean, professional A4 layout that impresses every client.</p>
        </div>
      </div>

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon" style="background:var(--warning-light);color:var(--warning)"><i class="bi bi-people-fill"></i></div>
          <div class="feat-title">Client Management</div>
          <p class="feat-desc">Store all your client details once. Select any client when creating an invoice and their info fills automatically.</p>
        </div>
      </div>

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon" style="background:var(--danger-light);color:var(--danger)"><i class="bi bi-currency-exchange"></i></div>
          <div class="feat-title">Multi-Currency</div>
          <p class="feat-desc">Invoice in USD, EUR, GBP, PKR, AED and 13 more currencies. Perfect for international freelancers and remote workers.</p>
        </div>
      </div>

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon"><i class="bi bi-cash-coin"></i></div>
          <div class="feat-title">Payment Tracking</div>
          <p class="feat-desc">Mark invoices as paid, track outstanding amounts, and see overdue invoices at a glance on your dashboard.</p>
        </div>
      </div>

      <div class="col-12 col-md-6 col-lg-4">
        <div class="feat-card">
          <div class="feat-icon" style="background:var(--accent-light);color:var(--accent)"><i class="bi bi-link-45deg"></i></div>
          <div class="feat-title">Shareable Links</div>
          <p class="feat-desc">Generate a unique public link for each invoice. Your client opens it in their browser — no login required.</p>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- ── How It Works ──────────────────────────────────────── -->
<section style="background:var(--surface);padding:5rem 0">
  <div class="container">
    <h2 class="section-heading">How InvoQuick Works</h2>
    <p class="section-sub">From signup to payment in minutes. No technical knowledge required.</p>

    <div class="row g-4 justify-content-center">
      <?php
      $steps = [
        ['1', 'bi-person-plus-fill', 'Create Free Account', 'Sign up in seconds. No credit card required. Start invoicing immediately with the free plan.'],
        ['2', 'bi-building-fill', 'Set Up Your Business', 'Add your company name, logo, Payoneer email, and bank details. They appear on every invoice automatically.'],
        ['3', 'bi-file-earmark-plus-fill', 'Create Your Invoice', 'Pick a client, add your services, set the price. Live preview updates as you type.'],
        ['4', 'bi-send-fill', 'Send & Get Paid', 'Email the invoice directly or share a link. Track when it\'s viewed and mark it paid when money arrives.'],
      ];
      foreach ($steps as [$num, $icon, $title, $desc]):
      ?>
      <div class="col-12 col-sm-6 col-lg-3 text-center">
        <div style="position:relative;margin-bottom:1.5rem">
          <div style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--primary),#7C3AED);
                      color:#fff;display:flex;align-items:center;justify-content:center;
                      font-size:1.6rem;margin:0 auto;box-shadow:0 4px 20px rgba(79,70,229,.3)">
            <i class="bi <?= $icon ?>"></i>
          </div>
          <span style="position:absolute;top:-6px;right:calc(50% - 48px);background:var(--warning);
                        color:#fff;font-size:.7rem;font-weight:800;
                        width:22px;height:22px;border-radius:50%;
                        display:flex;align-items:center;justify-content:center">
            <?= $num ?>
          </span>
        </div>
        <h3 style="font-size:1rem;font-weight:700;margin-bottom:.5rem"><?= e($title) ?></h3>
        <p style="font-size:.875rem;color:var(--text-muted);line-height:1.6"><?= e($desc) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ── Pricing ────────────────────────────────────────────── -->
<section id="pricing" class="py-5 py-lg-6" style="background:var(--bg)">
  <div class="container">
    <h2 class="section-heading">Simple, Transparent Pricing</h2>
    <p class="section-sub">Start free. Upgrade when you're ready. Cancel anytime.</p>

    <!-- Billing toggle -->
    <div class="d-flex align-items-center justify-content-center gap-3 mb-5">
      <span class="billing-label-m fw-bold" style="font-size:.95rem">Monthly</span>
      <div class="form-check form-switch m-0">
        <input class="form-check-input" type="checkbox" role="switch" id="billingToggle" style="width:48px;height:26px;cursor:pointer">
      </div>
      <span class="billing-label-y text-muted" style="font-size:.95rem">
        Yearly
        <span class="badge ms-1" style="background:var(--accent-light);color:var(--accent);font-size:.7rem;font-weight:700">Save 30%</span>
      </span>
    </div>

    <div class="row g-4 justify-content-center align-items-stretch">

      <!-- FREE -->
      <div class="col-12 col-md-6 col-lg-4">
        <div class="pricing-card h-100">
          <div class="pricing-plan-name">Free</div>
          <div class="pricing-desc">Perfect to try InvoQuick</div>
          <div class="pricing-price mb-3">
            <sup>$</sup>0<span class="per">/mo</span>
          </div>
          <hr style="border-color:var(--border)">
          <ul class="check-list my-3">
            <li><i class="bi bi-check-circle-fill"></i> Up to 5 invoices total</li>
            <li><i class="bi bi-check-circle-fill"></i> Client management</li>
            <li><i class="bi bi-check-circle-fill"></i> PDF via browser print</li>
            <li><i class="bi bi-check-circle-fill"></i> Multi-currency support</li>
            <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Custom branding / logo</span></li>
            <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Email invoices to clients</span></li>
            <li class="no"><i class="bi bi-x-circle text-muted"></i> <span class="text-muted">Shareable invoice links</span></li>
          </ul>
          <a href="<?= APP_URL ?>/register.php" class="btn btn-outline-primary w-100 mt-auto">
            Get Started Free
          </a>
        </div>
      </div>

      <!-- PRO -->
      <div class="col-12 col-md-6 col-lg-4">
        <div class="pricing-card popular h-100">
          <div class="pricing-popular-badge"><i class="bi bi-stars me-1"></i>Most Popular</div>
          <div class="pricing-plan-name" style="color:var(--primary)">Pro</div>
          <div class="pricing-desc">For serious freelancers</div>
          <div class="pricing-price mb-3">
            <sup>$</sup>
            <span data-monthly="9" data-yearly="6.58">9</span>
            <span class="per">/<span data-monthly="mo" data-yearly="mo">mo</span></span>
          </div>
          <div class="text-muted small mb-3" style="min-height:1.2rem">
            <span class="yearly-note d-none">Billed as $79/year</span>
          </div>
          <hr style="border-color:var(--border)">
          <ul class="check-list my-3">
            <li><i class="bi bi-check-circle-fill"></i> <strong>Unlimited</strong> invoices</li>
            <li><i class="bi bi-check-circle-fill"></i> Custom logo & branding</li>
            <li><i class="bi bi-check-circle-fill"></i> Email invoices to clients</li>
            <li><i class="bi bi-check-circle-fill"></i> Shareable invoice links</li>
            <li><i class="bi bi-check-circle-fill"></i> Payment tracking</li>
            <li><i class="bi bi-check-circle-fill"></i> Tax & discount support</li>
            <li><i class="bi bi-check-circle-fill"></i> All currencies (18+)</li>
          </ul>
          <a href="<?= APP_URL ?>/upgrade.php?plan=pro&billing=monthly"
             data-monthly-url="<?= APP_URL ?>/upgrade.php?plan=pro&billing=monthly"
             data-yearly-url="<?= APP_URL ?>/upgrade.php?plan=pro&billing=yearly"
             class="btn btn-primary w-100 mt-auto">
            <i class="bi bi-lightning-fill me-1"></i>Upgrade to Pro
          </a>
        </div>
      </div>

      <!-- BUSINESS -->
      <div class="col-12 col-md-6 col-lg-4">
        <div class="pricing-card h-100">
          <div class="pricing-plan-name">Business</div>
          <div class="pricing-desc">For growing businesses</div>
          <div class="pricing-price mb-3">
            <sup>$</sup>
            <span data-monthly="19" data-yearly="12.42">19</span>
            <span class="per">/<span data-monthly="mo" data-yearly="mo">mo</span></span>
          </div>
          <div class="text-muted small mb-3" style="min-height:1.2rem">
            <span class="yearly-note d-none">Billed as $149/year</span>
          </div>
          <hr style="border-color:var(--border)">
          <ul class="check-list my-3">
            <li><i class="bi bi-check-circle-fill"></i> Everything in Pro</li>
            <li><i class="bi bi-check-circle-fill"></i> Priority email support</li>
            <li><i class="bi bi-check-circle-fill"></i> Bulk invoice export</li>
            <li><i class="bi bi-check-circle-fill"></i> Advanced reporting</li>
            <li><i class="bi bi-check-circle-fill"></i> Multiple payment methods</li>
            <li><i class="bi bi-check-circle-fill"></i> Early access to features</li>
          </ul>
          <a href="<?= APP_URL ?>/upgrade.php?plan=business&billing=monthly"
             data-monthly-url="<?= APP_URL ?>/upgrade.php?plan=business&billing=monthly"
             data-yearly-url="<?= APP_URL ?>/upgrade.php?plan=business&billing=yearly"
             class="btn btn-outline-primary w-100 mt-auto">
            Get Business
          </a>
        </div>
      </div>

    </div>

    <p class="text-center text-muted small mt-4">
      <i class="bi bi-shield-check me-1 text-success"></i>
      Cards &amp; Apple Pay via Stripe &nbsp;&bull;&nbsp;
      Direct Habib Metro Bank Transfer &nbsp;&bull;&nbsp;
      JazzCash &amp; Easypaisa &nbsp;&bull;&nbsp; Payoneer
    </p>
  </div>
</section>

<!-- ── Testimonials ───────────────────────────────────────── -->
<section style="background:var(--surface);padding:5rem 0">
  <div class="container">
    <h2 class="section-heading">Loved by Freelancers</h2>
    <p class="section-sub">Real reviews from real people using InvoQuick every day.</p>

    <div class="row g-4">

      <div class="col-12 col-md-4">
        <div class="testimonial-card">
          <div class="testimonial-stars">★★★★★</div>
          <p class="testimonial-text">"I used to spend hours making invoices in Word. Now I create one in under 2 minutes. My clients love the professional look — they pay faster too!"</p>
          <div class="d-flex align-items-center gap-3">
            <div class="testimonial-avatar" style="background:linear-gradient(135deg,#F59E0B,#EF4444)">S</div>
            <div>
              <div class="testimonial-name">Sarah Johnson</div>
              <div class="testimonial-role">Freelance Graphic Designer, USA</div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="testimonial-card">
          <div class="testimonial-stars">★★★★★</div>
          <p class="testimonial-text">"As a Pakistani freelancer, the Payoneer + bank details on invoices is exactly what I needed. International clients know exactly how to pay me."</p>
          <div class="d-flex align-items-center gap-3">
            <div class="testimonial-avatar" style="background:linear-gradient(135deg,#10B981,#059669)">A</div>
            <div>
              <div class="testimonial-name">Ahmed Raza</div>
              <div class="testimonial-role">Web Developer, Lahore</div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="testimonial-card">
          <div class="testimonial-stars">★★★★★</div>
          <p class="testimonial-text">"The shareable invoice link is brilliant. I just send my client a link and they can view and print it. No attachments, no fuss. Game changer."</p>
          <div class="d-flex align-items-center gap-3">
            <div class="testimonial-avatar" style="background:linear-gradient(135deg,#8B5CF6,#6D28D9)">M</div>
            <div>
              <div class="testimonial-name">Marcus Chen</div>
              <div class="testimonial-role">Marketing Consultant, UK</div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</section>

<!-- ── FAQ ────────────────────────────────────────────────── -->
<section id="faq" class="py-5 py-lg-6" style="background:var(--bg)">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-12 col-lg-8">
        <h2 class="section-heading">Frequently Asked Questions</h2>
        <p class="section-sub">Everything you need to know about InvoQuick.</p>

        <div class="accordion" id="faqAccordion">

          <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
            <h2 class="accordion-header">
              <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                Is InvoQuick really free to start?
              </button>
            </h2>
            <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
              <div class="accordion-body text-muted">
                Yes! The free plan lets you create up to 5 invoices with no credit card required. You can manage clients, use all currencies, and export PDFs. Upgrade to Pro for unlimited invoices and advanced features.
              </div>
            </div>
          </div>

          <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                How do international clients pay me?
              </button>
            </h2>
            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body text-muted">
                Add your Payoneer email in Settings → Payment Details. It automatically appears on every invoice you send. International clients (USA, UK, Canada, etc.) can pay to your Payoneer account, and you withdraw to your Pakistani bank (HBL, UBL, MCB, Meezan) every 2 weeks.
              </div>
            </div>
          </div>

          <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                Can my clients view invoices without logging in?
              </button>
            </h2>
            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body text-muted">
                Yes! Every invoice gets a unique shareable link (Pro plan). You can share this link with your client and they can view and print the invoice without creating an account — no friction for them.
              </div>
            </div>
          </div>

          <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                What currencies are supported?
              </button>
            </h2>
            <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body text-muted">
                InvoQuick supports 18+ currencies including USD, EUR, GBP, PKR, AED, SAR, INR, CAD, AUD, SGD, CHF, JPY, and more. The correct currency symbol is shown on the invoice automatically.
              </div>
            </div>
          </div>

          <div class="accordion-item border mb-2" style="border-radius:var(--radius-sm)!important;overflow:hidden">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq5">
                Can I cancel my subscription anytime?
              </button>
            </h2>
            <div id="faq5" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body text-muted">
                Absolutely. You can cancel anytime from Settings → Billing or via the LemonSqueezy customer portal. Your access continues until the end of the billing period. No hidden fees, no questions asked.
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
</section>

<!-- ── Final CTA ──────────────────────────────────────────── -->
<section style="background:linear-gradient(135deg,var(--primary),#7C3AED);padding:5rem 0">
  <div class="container text-center text-white">
    <h2 style="font-family:var(--font-display);font-size:2.2rem;font-weight:800;color:#fff;margin-bottom:.75rem">
      Ready to Get Paid Faster?
    </h2>
    <p style="color:rgba(255,255,255,.8);font-size:1.05rem;margin-bottom:2rem;max-width:480px;margin-left:auto;margin-right:auto">
      Join 1,000+ freelancers using InvoQuick to look professional and get paid on time.
    </p>
    <div class="hero-cta-wrap justify-content-center">
      <a href="<?= APP_URL ?>/register.php" class="btn btn-hero-primary">
        <i class="bi bi-rocket-takeoff-fill me-2"></i>Start Free Today
      </a>
      <a href="#pricing" class="btn btn-hero-ghost">View Pricing</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
