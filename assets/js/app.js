/**
 * InvoQuick — assets/js/app.js
 * Invoice Builder + UI utilities
 */

'use strict';

/* ═══════════════════════════════════════════════════════
   INVOICE BUILDER (IB)
   ═══════════════════════════════════════════════════════ */
const IB = {

  currency: 'USD',
  taxRate: 0,
  discountType: 'percent',
  discountValue: 0,

  currencySymbols: {
    USD: '$', EUR: '€', GBP: '£', PKR: 'Rs. ',
    CAD: 'CA$ ', AUD: 'A$ ', AED: 'AED ', SAR: 'SAR ',
    INR: '₹ ', SGD: 'SG$ ', CHF: 'CHF ', JPY: '¥',
    HKD: 'HK$ ', MYR: 'RM ', NZD: 'NZ$ ', SEK: 'SEK ',
    NOK: 'NOK ', ZAR: 'ZAR ',
  },

  /** Initialise the invoice builder if form exists */
  init() {
    const form = document.getElementById('invoiceBuilderForm');
    if (!form) return;

    this.currency = document.getElementById('currency')?.value || 'USD';

    // Currency change
    document.getElementById('currency')?.addEventListener('change', e => {
      this.currency = e.target.value;
      this.recalc();
    });

    // Tax rate change
    document.getElementById('tax_rate')?.addEventListener('input', () => this.recalc());

    // Discount changes
    document.getElementById('discount_type')?.addEventListener('change', () => this.recalc());
    document.getElementById('discount_value')?.addEventListener('input', () => this.recalc());

    // Notes / dates / number changes → update preview
    ['invoice_number', 'invoice_date', 'due_date', 'notes', 'payment_terms', 'client_id', 'client_ntn']
      .forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => this.updatePreview());
        document.getElementById(id)?.addEventListener('input', () => this.updatePreview());
      });

    // Auto-fetch client NTN when client is selected
    document.getElementById('client_id')?.addEventListener('change', async (e) => {
      const clientId = e.target.value;
      if (clientId) {
        const appUrl = document.body.dataset.appUrl || '';
        try {
          const res = await fetch(`${appUrl}/get_client.php?id=${clientId}`);
          const data = await res.json();
          if (data && !data.error) {
            const ntnInput = document.getElementById('client_ntn');
            if (ntnInput) {
              ntnInput.value = data.ntn || '';
            }
            // Auto-suggest WHT rate based on ATL status
            const whtInput = document.getElementById('wht_rate');
            const buyerTypeSelect = document.getElementById('buyer_type');
            if (data.atl_status === 'filer') {
              if (whtInput && (!whtInput.value || parseFloat(whtInput.value) === 0)) whtInput.value = '4.5';
              if (buyerTypeSelect) buyerTypeSelect.value = 'Registered';
            } else if (data.atl_status === 'non_filer') {
              if (whtInput && (!whtInput.value || parseFloat(whtInput.value) === 0)) whtInput.value = '8.0';
              if (buyerTypeSelect) buyerTypeSelect.value = 'Unregistered';
            }
            if (typeof updateWhtSummary === 'function') updateWhtSummary();
            this.updatePreview();
          }
        } catch(err) {}
      }
    });

    // Add-item button
    document.getElementById('addItemBtn')?.addEventListener('click', () => {
      this.addItemRow('', 1, 0);
    });

    // Item container delegation
    document.getElementById('itemsContainer')?.addEventListener('input', e => {
      if (e.target.matches('.item-desc, .item-qty, .item-price')) {
        this.recalc();
      }
    });

    document.getElementById('itemsContainer')?.addEventListener('click', e => {
      if (e.target.closest('.remove-item-btn')) {
        const row = e.target.closest('.item-row');
        if (row) {
          row.remove();
          this.recalc();
        }
      }
    });

    this.recalc();
  },

  /** Append a new line-item row */
  addItemRow(desc = '', qty = 1, price = 0) {
    const container = document.getElementById('itemsContainer');
    if (!container) return;

    const idx = Date.now();
    const html = `
      <div class="item-row" id="row_${idx}">
        <div class="row g-2 align-items-center">
          <div class="col-12 col-md-5">
            <input type="text" class="form-control item-desc"
                   name="item_desc[]" placeholder="Description / service"
                   value="${this.esc(desc)}" required>
          </div>
          <div class="col-6 col-md-2">
            <input type="number" class="form-control item-qty"
                   name="item_qty[]" placeholder="Qty"
                   value="${qty}" min="0.01" step="0.01" required>
          </div>
          <div class="col-6 col-md-2">
            <input type="number" class="form-control item-price"
                   name="item_price[]" placeholder="Unit Price"
                   value="${price}" min="0" step="0.01" required>
          </div>
          <div class="col-10 col-md-2 text-end">
            <span class="item-total fw-bold" style="font-family:var(--font-mono);color:var(--primary)">
              ${this.fmt(qty * price)}
            </span>
          </div>
          <div class="col-2 col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-light remove-item-btn"
                    title="Remove item">
              <i class="bi bi-trash3 text-danger"></i>
            </button>
          </div>
        </div>
      </div>`;
    container.insertAdjacentHTML('beforeend', html);
    this.recalc();
  },

  /** Recalculate totals, update hidden inputs, refresh preview */
  recalc() {
    let subtotal = 0;
    const rows = document.querySelectorAll('.item-row');

    rows.forEach(row => {
      const qty   = parseFloat(row.querySelector('.item-qty')?.value)   || 0;
      const price = parseFloat(row.querySelector('.item-price')?.value) || 0;
      const total = qty * price;
      subtotal += total;

      const span = row.querySelector('.item-total');
      if (span) span.textContent = this.fmt(total);
    });

    this.taxRate      = parseFloat(document.getElementById('tax_rate')?.value)      || 0;
    this.discountType  = document.getElementById('discount_type')?.value  || 'percent';
    this.discountValue = parseFloat(document.getElementById('discount_value')?.value) || 0;

    let discountAmount = 0;
    if (this.discountType === 'percent') {
      discountAmount = subtotal * (this.discountValue / 100);
    } else {
      discountAmount = Math.min(this.discountValue, subtotal);
    }

    const taxableAmount = subtotal - discountAmount;
    const taxAmount     = taxableAmount * (this.taxRate / 100);
    const total         = taxableAmount + taxAmount;

    // Update hidden fields
    this._setVal('calc_subtotal',     subtotal.toFixed(2));
    this._setVal('calc_tax_amount',   taxAmount.toFixed(2));
    this._setVal('calc_disc_amount',  discountAmount.toFixed(2));
    this._setVal('calc_total',        total.toFixed(2));

    // Update summary display
    this._setHtml('summary_subtotal', this.fmt(subtotal));
    this._setHtml('summary_discount', discountAmount > 0 ? `- ${this.fmt(discountAmount)}` : this.fmt(0));
    this._setHtml('summary_tax',      this.fmt(taxAmount));
    this._setHtml('summary_total',    this.fmt(total));

    this.updatePreview();
  },

  /** Render the live invoice HTML into #invoicePreview */
  updatePreview() {
    const preview = document.getElementById('invoicePreview');
    if (!preview) return;

    const invNum    = document.getElementById('invoice_number')?.value  || 'INV-0000';
    const invDate   = document.getElementById('invoice_date')?.value    || '';
    const dueDate   = document.getElementById('due_date')?.value        || '';
    const notes     = document.getElementById('notes')?.value           || '';
    const currency  = this.currency;

    const subtotal      = parseFloat(document.getElementById('calc_subtotal')?.value)    || 0;
    const taxAmount     = parseFloat(document.getElementById('calc_tax_amount')?.value)   || 0;
    const discAmount    = parseFloat(document.getElementById('calc_disc_amount')?.value)  || 0;
    const total         = parseFloat(document.getElementById('calc_total')?.value)        || 0;
    const taxRate       = parseFloat(document.getElementById('tax_rate')?.value)          || 0;
    const companyName   = document.getElementById('company_name_preview')?.value || 'Your Company';
    const issuerNtn     = document.getElementById('issuer_ntn_preview')?.value.trim() || 'N/A';
    const clientNtn     = document.getElementById('client_ntn')?.value.trim() || 'N/A';
    const statusVal     = document.getElementById('status_field')?.value || 'draft';

    // Client info
    const clientSel     = document.getElementById('client_id');
    const selectedOpt   = clientSel?.options[clientSel.selectedIndex];
    const clientName    = selectedOpt && clientSel.value ? selectedOpt.text : 'Client / Customer';

    // Build items rows with enhanced larger numbers
    let itemRows = '';
    document.querySelectorAll('.item-row').forEach(row => {
      const desc  = row.querySelector('.item-desc')?.value  || '';
      const qty   = parseFloat(row.querySelector('.item-qty')?.value)   || 0;
      const price = parseFloat(row.querySelector('.item-price')?.value) || 0;
      const total = qty * price;
      itemRows += `
        <tr>
          <td style="padding:10px 14px;border-bottom:1px solid #E2E8F0">
            <div style="font-weight:700;color:#0F172A">${this.esc(desc) || 'Item description'}</div>
          </td>
          <td style="text-align:center;padding:10px 14px;border-bottom:1px solid #E2E8F0;font-family:var(--font-mono);font-size:15px;font-weight:700;color:#1E293B">
            ${qty}
          </td>
          <td style="text-align:right;padding:10px 14px;border-bottom:1px solid #E2E8F0;font-family:var(--font-mono);font-size:15px;font-weight:700;color:#334155">
            ${this.fmt(price)}
          </td>
          <td style="text-align:right;padding:10px 14px;border-bottom:1px solid #E2E8F0;font-family:var(--font-mono);font-size:16px;font-weight:800;color:#312E81">
            ${this.fmt(total)}
          </td>
        </tr>`;
    });

    if (!itemRows) {
      itemRows = `<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:1.5rem">
        No items added yet. Click &quot;Add Item&quot; to begin.</td></tr>`;
    }

    // Totals rows
    let totalsRows = `
      <div style="display:flex;justify-content:space-between;align-items:baseline;padding:9px 14px;border-bottom:1px solid #E2E8F0;font-size:13px;color:#334155">
        <span style="font-weight:600">Subtotal</span>
        <strong style="font-family:var(--font-mono);font-size:15px;color:#0F172A">${this.fmt(subtotal)}</strong>
      </div>`;
    if (discAmount > 0) {
      totalsRows += `
      <div style="display:flex;justify-content:space-between;align-items:baseline;padding:9px 14px;border-bottom:1px solid #E2E8F0;font-size:13px;color:#DC2626">
        <span style="font-weight:600">Discount</span>
        <strong style="font-family:var(--font-mono);font-size:15px">- ${this.fmt(discAmount)}</strong>
      </div>`;
    }
    if (taxRate > 0) {
      totalsRows += `
      <div style="display:flex;justify-content:space-between;align-items:baseline;padding:9px 14px;border-bottom:1px solid #E2E8F0;font-size:13px;color:#334155">
        <span style="font-weight:600">Tax (${taxRate}%)</span>
        <strong style="font-family:var(--font-mono);font-size:15px;color:#0F172A">${this.fmt(taxAmount)}</strong>
      </div>`;
    }
    totalsRows += `
      <div style="background:#312E81;color:#FFFFFF;display:flex;justify-content:space-between;align-items:center;padding:13px 16px">
        <span style="font-size:12px;font-weight:800;letter-spacing:0.8px;text-transform:uppercase">TOTAL DUE</span>
        <strong style="font-family:var(--font-mono);font-size:22px;font-weight:800;letter-spacing:-0.5px">${this.fmt(total)}</strong>
      </div>`;

    preview.innerHTML = `
      <div style="border:1px solid #CBD5E1;border-radius:12px;overflow:hidden;background:#FFFFFF;box-shadow:0 4px 15px rgba(0,0,0,0.04);font-family:var(--font-body)">
        <!-- 1. Gradient Purple Header Bar -->
        <div style="background:linear-gradient(135deg,#4338CA 0%,#6366F1 50%,#7C3AED 100%);color:#FFFFFF;padding:22px 26px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
          <div>
            <div style="font-size:22px;font-weight:800;letter-spacing:-0.5px;display:flex;align-items:center;gap:6px">
              <svg style="width:20px;height:20px;fill:#FDE047" viewBox="0 0 24 24"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
              InvoQuick
            </div>
            <div style="font-size:11px;opacity:0.85;margin-top:2px">Smart Invoicing &amp; Billing Platform</div>
          </div>
          <div style="text-align:right">
            <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;font-weight:700;opacity:0.85">Tax Invoice</div>
            <div style="font-family:var(--font-mono);font-size:24px;font-weight:800;letter-spacing:-0.5px;margin-top:1px">#${this.esc(invNum)}</div>
          </div>
        </div>

        <!-- 2. Meta Bar -->
        <div style="background:#FAF5FF;border-bottom:1px solid #E9D5FF;padding:10px 24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
          <div style="font-size:12px">
            <span style="color:#64748B;font-weight:600;font-size:10.5px;text-transform:uppercase;letter-spacing:0.5px">Date:</span>
            <span style="color:#0F172A;font-family:var(--font-mono);font-weight:700;font-size:13px;margin-left:4px">${this.esc(invDate) || '—'}</span>
          </div>
          <div style="font-size:12px">
            <span style="color:#64748B;font-weight:600;font-size:10.5px;text-transform:uppercase;letter-spacing:0.5px">Due:</span>
            <span style="color:#0F172A;font-family:var(--font-mono);font-weight:700;font-size:13px;margin-left:4px">${this.esc(dueDate) || '—'}</span>
          </div>
          <div>
            <span class="status-pill ${this.esc(statusVal)}" style="padding:4px 10px;border-radius:9999px;font-size:11px;font-weight:700;text-transform:uppercase">
              ${this.esc(statusVal)}
            </span>
          </div>
        </div>

        <!-- 3. Side-by-Side Cards (Bill To & From) with NTN -->
        <div style="padding:16px 24px;display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <!-- Bill To -->
          <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:14px;display:flex;flex-direction:column;justify-content:space-between">
            <div>
              <div style="font-size:10.5px;font-weight:800;color:var(--primary);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:4px">Bill To / Customer</div>
              <div style="font-size:14.5px;font-weight:800;color:#0F172A">${this.esc(clientName)}</div>
            </div>
            <div style="margin-top:10px;padding-top:8px;border-top:1px dashed #CBD5E1;display:flex;justify-content:space-between;align-items:center;font-size:11px">
              <span style="font-weight:700;color:#64748B;text-transform:uppercase">National Tax No:</span>
              <span style="font-family:var(--font-mono);font-weight:800;font-size:13px;color:#312E81;background:#EDE9FE;padding:2px 8px;border-radius:4px;border:1px solid #DDD6FE">${this.esc(clientNtn)}</span>
            </div>
          </div>

          <!-- From -->
          <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:14px;display:flex;flex-direction:column;justify-content:space-between">
            <div>
              <div style="font-size:10.5px;font-weight:800;color:var(--primary);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:4px">From / Issued By</div>
              <div style="font-size:14.5px;font-weight:800;color:#0F172A">${this.esc(companyName)}</div>
            </div>
            <div style="margin-top:10px;padding-top:8px;border-top:1px dashed #CBD5E1;display:flex;justify-content:space-between;align-items:center;font-size:11px">
              <span style="font-weight:700;color:#64748B;text-transform:uppercase">National Tax No:</span>
              <span style="font-family:var(--font-mono);font-weight:800;font-size:13px;color:#312E81;background:#EDE9FE;padding:2px 8px;border-radius:4px;border:1px solid #DDD6FE">${this.esc(issuerNtn)}</span>
            </div>
          </div>
        </div>

        <!-- 4. Items Table -->
        <div style="padding:4px 24px 16px">
          <table style="width:100%;border-collapse:separate;border-spacing:0;border:1px solid #E2E8F0;border-radius:8px;overflow:hidden">
            <thead>
              <tr style="background:#1E1B4B;color:#F8FAFC">
                <th style="padding:10px 14px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;width:50%">Item &amp; Description</th>
                <th style="padding:10px 14px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;text-align:center;width:12%">Qty</th>
                <th style="padding:10px 14px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;text-align:right;width:18%">Price</th>
                <th style="padding:10px 14px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.6px;text-align:right;width:20%">Total</th>
              </tr>
            </thead>
            <tbody>
              ${itemRows}
            </tbody>
          </table>
        </div>

        <!-- 5. Totals Box -->
        <div style="padding:0 24px 18px;display:flex;justify-content:flex-end">
          <div style="width:330px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,0.03)">
            ${totalsRows}
          </div>
        </div>

        ${notes ? `
        <div style="margin:0 24px 16px;padding:12px 16px;background:#F8FAFC;border-left:4px solid var(--primary);border-radius:0 8px 8px 0;font-size:12px;color:#475569">
          <div style="font-weight:700;text-transform:uppercase;font-size:10.5px;letter-spacing:0.5px;color:var(--primary);margin-bottom:3px">Notes / Payment Terms</div>
          <div>${this.esc(notes)}</div>
        </div>` : ''}

        <!-- 6. Footer -->
        <div style="border-top:1px solid #E2E8F0;padding:14px 24px;background:#FAFAFC;text-align:center">
          <div style="font-size:14px;font-weight:800;color:#312E81">Thank you for your business!</div>
        </div>
      </div>`;
  },

  /** Format a number as currency */
  fmt(n) {
    const sym = this.currencySymbols[this.currency] || this.currency + ' ';
    return sym + parseFloat(n || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  },

  /** Escape HTML in JS strings */
  esc(s) {
    return String(s || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  },

  _setVal(id, val) {
    const el = document.getElementById(id);
    if (el) el.value = val;
  },

  _setHtml(id, html) {
    const el = document.getElementById(id);
    if (el) el.innerHTML = html;
  },
};

/* ═══════════════════════════════════════════════════════
   NAVBAR SCROLL SHADOW
   ═══════════════════════════════════════════════════════ */
function initNavbarScroll() {
  const navbar = document.getElementById('appNavbar');
  if (!navbar) return;

  const handler = () => {
    navbar.classList.toggle('scrolled', window.scrollY > 10);
  };
  window.addEventListener('scroll', handler, { passive: true });
  handler();
}

/* ═══════════════════════════════════════════════════════
   CONFIRM DELETE
   ═══════════════════════════════════════════════════════ */
function confirmDelete(msg, formId) {
  if (window.confirm(msg || 'Are you sure you want to delete this?')) {
    document.getElementById(formId)?.submit();
  }
}

/* ═══════════════════════════════════════════════════════
   COPY LINK TO CLIPBOARD
   ═══════════════════════════════════════════════════════ */
function copyLink(url) {
  navigator.clipboard.writeText(url).then(() => {
    const btn = document.getElementById('copyLinkBtn');
    if (btn) {
      const original = btn.innerHTML;
      btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
      btn.classList.add('btn-success');
      btn.classList.remove('btn-outline-secondary');
      setTimeout(() => {
        btn.innerHTML = original;
        btn.classList.remove('btn-success');
        btn.classList.add('btn-outline-secondary');
      }, 2500);
    }
  }).catch(() => {
    // Fallback
    const ta = document.createElement('textarea');
    ta.value = url;
    ta.style.position = 'fixed';
    ta.style.opacity  = '0';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
  });
}

/* ═══════════════════════════════════════════════════════
   PASSWORD STRENGTH
   ═══════════════════════════════════════════════════════ */
function initPasswordStrength() {
  const pwd  = document.getElementById('password');
  const fill = document.getElementById('strengthFill');
  const text = document.getElementById('strengthText');
  if (!pwd || !fill) return;

  pwd.addEventListener('input', () => {
    const v = pwd.value;
    let score = 0;

    if (v.length >= 8)              score++;
    if (/[A-Z]/.test(v))            score++;
    if (/[0-9]/.test(v))            score++;
    if (/[^A-Za-z0-9]/.test(v))     score++;

    fill.className = 'strength-fill';
    if (v.length === 0) {
      fill.style.width = '0%';
      if (text) text.textContent = '';
    } else if (score <= 1) {
      fill.classList.add('weak');
      if (text) { text.textContent = 'Weak'; text.style.color = 'var(--danger)'; }
    } else if (score === 2 || score === 3) {
      fill.classList.add('medium');
      if (text) { text.textContent = 'Medium'; text.style.color = 'var(--warning)'; }
    } else {
      fill.classList.add('strong');
      if (text) { text.textContent = 'Strong'; text.style.color = 'var(--accent)'; }
    }
  });
}

/* ═══════════════════════════════════════════════════════
   PRICING TOGGLE (monthly / yearly)
   ═══════════════════════════════════════════════════════ */
function initPricingToggle() {
  const toggle = document.getElementById('billingToggle');
  if (!toggle) return;

  toggle.addEventListener('change', () => {
    const isYearly = toggle.checked;
    document.querySelectorAll('[data-monthly]').forEach(el => {
      el.textContent = isYearly ? el.dataset.yearly : el.dataset.monthly;
    });
    document.querySelectorAll('[data-monthly-url]').forEach(el => {
      el.href = isYearly ? el.dataset.yearlyUrl : el.dataset.monthlyUrl;
    });
    document.querySelectorAll('.billing-label-m').forEach(el => {
      el.classList.toggle('fw-bold', !isYearly);
      el.classList.toggle('text-muted', isYearly);
    });
    document.querySelectorAll('.billing-label-y').forEach(el => {
      el.classList.toggle('fw-bold', isYearly);
      el.classList.toggle('text-muted', !isYearly);
    });
  });
}

/* ═══════════════════════════════════════════════════════
   BULK ACTIONS (invoice list)
   ═══════════════════════════════════════════════════════ */
function initBulkActions() {
  const selectAll = document.getElementById('selectAll');
  if (!selectAll) return;

  selectAll.addEventListener('change', () => {
    document.querySelectorAll('.row-check').forEach(cb => {
      cb.checked = selectAll.checked;
    });
    updateBulkBar();
  });

  document.querySelectorAll('.row-check').forEach(cb => {
    cb.addEventListener('change', updateBulkBar);
  });
}

function updateBulkBar() {
  const checked = document.querySelectorAll('.row-check:checked');
  const bar     = document.getElementById('bulkActionBar');
  const cnt     = document.getElementById('bulkCount');
  if (!bar) return;

  if (checked.length > 0) {
    bar.classList.remove('d-none');
    if (cnt) cnt.textContent = checked.length;
  } else {
    bar.classList.add('d-none');
  }
}

function bulkAction(action) {
  const checked = [...document.querySelectorAll('.row-check:checked')];
  if (!checked.length) return;

  if (action === 'delete' && !confirm(`Delete ${checked.length} selected invoice(s)? This cannot be undone.`)) {
    return;
  }

  const form = document.getElementById('bulkForm');
  if (!form) return;

  // Clear previous id inputs
  form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());

  checked.forEach(cb => {
    const input = document.createElement('input');
    input.type  = 'hidden';
    input.name  = 'ids[]';
    input.value = cb.value;
    form.appendChild(input);
  });

  form.querySelector('input[name="bulk_action"]').value = action;
  form.submit();
}

/* ═══════════════════════════════════════════════════════
   CLIENT MODAL (AJAX)
   ═══════════════════════════════════════════════════════ */
function initClientModal() {
  const saveBtn = document.getElementById('saveClientBtn');
  if (!saveBtn) return;

  saveBtn.addEventListener('click', async () => {
    const form    = document.getElementById('clientModalForm');
    const data    = new FormData(form);
    const appUrl  = document.body.dataset.appUrl || '';

    saveBtn.disabled = true;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving…';

    try {
      const res = await fetch(appUrl + '/save_client.php', {
        method: 'POST',
        body: data,
      });
      const json = await res.json();

      if (json.success) {
        // Add to client select
        const sel = document.getElementById('client_id');
        if (sel) {
          const opt = new Option(json.name, json.id, true, true);
          sel.add(opt);
          sel.dispatchEvent(new Event('change'));
        }

        if (json.ntn) {
          const ntnInput = document.getElementById('client_ntn');
          if (ntnInput) {
            ntnInput.value = json.ntn;
            if (typeof IB !== 'undefined') IB.updatePreview();
          }
        }

        // Close modal
        const modal = bootstrap.Modal.getInstance(document.getElementById('clientModal'));
        modal?.hide();
        form.reset();
        showToast('Client saved successfully!', 'success');
      } else {
        showToast(json.error || 'Failed to save client.', 'danger');
      }
    } catch (err) {
      showToast('Network error. Please try again.', 'danger');
    } finally {
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Save Client';
    }
  });
}

/* Load client into edit modal */
async function editClient(id) {
  const appUrl = document.body.dataset.appUrl || '';
  try {
    const res  = await fetch(`${appUrl}/get_client.php?id=${id}`);
    const data = await res.json();

    if (data.error) { showToast(data.error, 'danger'); return; }

    const form = document.getElementById('clientModalForm');
    if (!form) return;

    form.querySelector('[name="client_id"]').value  = data.id      || '';
    form.querySelector('[name="name"]').value        = data.name    || '';
    form.querySelector('[name="company"]').value     = data.company || '';
    form.querySelector('[name="email"]').value       = data.email   || '';
    form.querySelector('[name="phone"]').value       = data.phone   || '';
    form.querySelector('[name="address"]').value     = data.address || '';
    form.querySelector('[name="city"]').value        = data.city    || '';
    form.querySelector('[name="country"]').value     = data.country || '';
    if (form.querySelector('[name="ntn"]')) {
      form.querySelector('[name="ntn"]').value       = data.ntn     || '';
    }

    const modal = new bootstrap.Modal(document.getElementById('clientModal'));
    modal.show();
  } catch (err) {
    showToast('Failed to load client data.', 'danger');
  }
}

/* ═══════════════════════════════════════════════════════
   TOAST NOTIFICATIONS
   ═══════════════════════════════════════════════════════ */
function showToast(message, type = 'info') {
  const colors = {
    success: 'var(--accent)',
    danger:  'var(--danger)',
    warning: 'var(--warning)',
    info:    'var(--primary)',
  };

  const toast = document.createElement('div');
  toast.style.cssText = `
    position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;
    background:#fff;border-left:4px solid ${colors[type] || colors.info};
    border-radius:var(--radius-sm);box-shadow:var(--shadow-lg);
    padding:.85rem 1.25rem;font-size:.875rem;font-weight:500;
    max-width:320px;color:var(--text);
    animation:slideInRight .25s ease;
  `;
  toast.textContent = message;

  if (!document.getElementById('toastStyle')) {
    const style = document.createElement('style');
    style.id = 'toastStyle';
    style.textContent = `@keyframes slideInRight{from{opacity:0;transform:translateX(2rem)}to{opacity:1;transform:translateX(0)}}`;
    document.head.appendChild(style);
  }

  document.body.appendChild(toast);
  setTimeout(() => toast.remove(), 3500);
}

/* ═══════════════════════════════════════════════════════
   LOGO PREVIEW
   ═══════════════════════════════════════════════════════ */
function initLogoPreview() {
  const input = document.getElementById('logo_input');
  const img   = document.getElementById('logoPreview');
  if (!input || !img) return;

  input.addEventListener('change', () => {
    const file = input.files[0];
    if (!file) return;

    if (file.size > 2 * 1024 * 1024) {
      showToast('Logo must be under 2 MB.', 'danger');
      input.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = e => { img.src = e.target.result; img.style.display = 'block'; };
    reader.readAsDataURL(file);
  });
}

/* ═══════════════════════════════════════════════════════
   DELETE ACCOUNT CONFIRM
   ═══════════════════════════════════════════════════════ */
function initDeleteAccount() {
  const confirmInput = document.getElementById('deleteConfirmInput');
  const deleteBtn    = document.getElementById('deleteAccountBtn');
  if (!confirmInput || !deleteBtn) return;

  confirmInput.addEventListener('input', () => {
    deleteBtn.disabled = confirmInput.value.trim() !== 'DELETE';
  });
}

/* ═══════════════════════════════════════════════════════
   DOMContentLoaded — BOOT
   ═══════════════════════════════════════════════════════ */
document.addEventListener('DOMContentLoaded', () => {
  // Bootstrap tooltips
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
    new bootstrap.Tooltip(el, { trigger: 'hover' });
  });

  initNavbarScroll();
  initPasswordStrength();
  initPricingToggle();
  initBulkActions();
  initClientModal();
  initLogoPreview();
  initDeleteAccount();

  // Invoice builder
  IB.init();
});
