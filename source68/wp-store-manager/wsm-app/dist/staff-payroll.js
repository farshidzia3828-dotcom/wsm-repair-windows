/* WP Store Manager — کارمندان، حضور و غیاب (اثر انگشت/دستی) و حقوق ماهانه.
   ماژول افزودنی: فقط از REST API موجود استفاده می‌کند و به جریان‌های محافظت‌شده دست نمی‌زند. */
(() => {
  'use strict';
  if (window.__wsmStaffPayrollLoaded) { return; }
  window.__wsmStaffPayrollLoaded = true;

  const api = (route, options) => {
    if (typeof window.WSM_APP_API !== 'function') { return Promise.reject(new Error('سرویس اپ هنوز آماده نیست.')); }
    return window.WSM_APP_API(route, options || {});
  };
  const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  const faDigits = value => String(value == null ? '' : value).replace(/[0-9]/g, d => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
  const toNumber = value => { const n = Number(String(value == null ? '' : value).replace(/[,٬\s]/g, '')); return isFinite(n) ? n : 0; };
  const money = value => {
    const n = toNumber(value);
    try { return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(n) + ' تومان'; }
    catch (_) { return faDigits(String(value == null ? '0' : value)) + ' تومان'; }
  };
  const num = (value, digits) => {
    const n = Number(value || 0);
    try { return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: digits == null ? 2 : digits }).format(n); }
    catch (_) { return faDigits(String(n)); }
  };
  const hours = value => num(Number(value || 0), 2) + ' ساعت';
  const faDate = dateValue => {
    const raw = String(dateValue || '');
    if (!/^\d{4}-\d{2}-\d{2}/.test(raw)) { return ''; }
    const y = Number(raw.slice(0, 4)), m = Number(raw.slice(5, 7)), d = Number(raw.slice(8, 10));
    try {
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(y, m - 1, d, 12));
    } catch (_) { return raw.slice(0, 10); }
  };
  const faTime = dateValue => {
    const raw = String(dateValue || '');
    return raw.length >= 16 ? faDigits(raw.slice(11, 16)) : '';
  };
  const fmtDT = dateValue => {
    const raw = String(dateValue || '');
    if (!raw) { return '—'; }
    return faDate(raw) + (faTime(raw) ? ' · ' + faTime(raw) : '');
  };
  const faMonthLabel = month => {
    const raw = String(month || '');
    if (!/^\d{4}-\d{2}$/.test(raw)) { return raw; }
    try {
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: 'long' }).format(new Date(Number(raw.slice(0, 4)), Number(raw.slice(5, 7)) - 1, 15, 12));
    } catch (_) { return raw; }
  };
  const localMonth = () => {
    const now = new Date();
    return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
  };

  const state = {
    open: false,
    tab: 'today',
    month: localMonth(),
    data: null,
    loading: false,
    saving: false,
    error: '',
    notice: '',
    editing: null,
    deductions: {},
  };

  const SECTIONS = { men: 'آقایان', women: 'بانوان', general: 'عمومی' };
  const STATUS_LABELS = { preview: 'پیش‌نمایش', draft: 'پیش‌نویس', final: 'نهایی', paid: 'پرداخت‌شده', excluded: 'غیرفعال' };
  const SOURCE_LABELS = { 'manual': 'دستی', 'fingerprint': 'اثر انگشت', 'import': 'ورود داده' };

  /* ---------------------------------------------------------------- CSS */
  let cssDone = false;
  function ensureCss() {
    if (cssDone || document.getElementById('wsm-emp-style')) { cssDone = true; return; }
    cssDone = true;
    const style = document.createElement('style');
    style.id = 'wsm-emp-style';
    style.textContent = `
      #wsm-emp-launch{position:fixed;left:16px;bottom:16px;z-index:2147482000;display:none;align-items:center;gap:8px;min-height:46px;padding:10px 16px;border:1px solid rgba(129,140,248,.6);border-radius:14px;background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;font:700 13px/1.5 Tahoma,Arial,sans-serif;box-shadow:0 14px 30px rgba(0,0,0,.42);cursor:pointer}
      #wsm-emp-launch.show{display:inline-flex}
      #wsm-emp-overlay{position:fixed;inset:0;z-index:2147482500;background:#0b1220;color:#e5e7eb;direction:rtl;font:14px/1.7 Tahoma,Arial,sans-serif;display:flex;flex-direction:column;overflow:hidden}
      #wsm-emp-overlay[hidden]{display:none}
      .wsm-emp-head{display:flex;flex-wrap:wrap;align-items:center;gap:10px;justify-content:space-between;padding:12px 16px;background:#111a2e;border-bottom:1px solid #24304a}
      .wsm-emp-title{display:flex;align-items:center;gap:10px;font-size:17px;font-weight:800}
      .wsm-emp-title small{display:block;color:#93a4c3;font-weight:500;font-size:11px}
      .wsm-emp-head-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
      .wsm-emp-input,select.wsm-emp-input{min-height:40px;padding:8px 10px;border:1px solid #33415e;border-radius:10px;background:#0b1324;color:#e5e7eb;font:14px Tahoma,Arial,sans-serif}
      input.wsm-emp-input[type=month]{direction:ltr}
      .wsm-emp-btn{min-height:42px;padding:8px 14px;border:1px solid #33415e;border-radius:11px;background:#1c2740;color:#e5e7eb;font:700 13px Tahoma,Arial,sans-serif;cursor:pointer;white-space:nowrap}
      .wsm-emp-btn.primary{background:#4f46e5;border-color:#6366f1;color:#fff}
      .wsm-emp-btn.good{background:#047857;border-color:#059669;color:#fff}
      .wsm-emp-btn.warn{background:#b45309;border-color:#d97706;color:#fff}
      .wsm-emp-btn.danger{background:#991b1b;border-color:#b91c1c;color:#fff}
      .wsm-emp-btn.small{min-height:34px;padding:5px 10px;border-radius:9px;font-size:12px}
      .wsm-emp-btn:disabled{opacity:.45;cursor:not-allowed}
      .wsm-emp-tabs{display:flex;gap:6px;padding:10px 16px 0;background:#0f182b;border-bottom:1px solid #24304a;overflow-x:auto}
      .wsm-emp-tab{min-height:42px;padding:8px 14px;border:1px solid transparent;border-bottom:0;border-radius:12px 12px 0 0;background:transparent;color:#a9b7d0;font:700 13px Tahoma,Arial,sans-serif;cursor:pointer;white-space:nowrap}
      .wsm-emp-tab.active{background:#16213a;color:#fff;border-color:#2c3b59}
      .wsm-emp-body{flex:1 1 auto;overflow:auto;padding:14px 16px 90px}
      .wsm-emp-wrap{max-width:1260px;margin:0 auto;display:grid;gap:12px}
      .wsm-emp-chips{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
      .wsm-emp-chip{padding:11px 13px;border:1px solid #26334d;border-radius:13px;background:#111c31}
      .wsm-emp-chip small{display:block;color:#93a4c3;font-size:11px}
      .wsm-emp-chip b{font-size:16px;color:#fff}
      .wsm-emp-card{padding:14px;border:1px solid #26334d;border-radius:15px;background:#111c31}
      .wsm-emp-card h3{margin:0 0 8px;font-size:15px;color:#fff}
      .wsm-emp-muted{color:#93a4c3;font-size:12px}
      .wsm-emp-hint{display:block;color:#93a4c3;font-size:11.5px;line-height:1.85;margin-top:3px}
      .wsm-emp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}
      .wsm-emp-field{display:grid;gap:4px;font-size:12px;color:#b9c5db}
      .wsm-emp-field input[type=text],.wsm-emp-field input[type=tel],.wsm-emp-field input[type=number],.wsm-emp-field select,.wsm-emp-field textarea{width:100%;box-sizing:border-box;min-height:40px;padding:8px 10px;border:1px solid #33415e;border-radius:10px;background:#0b1324;color:#e5e7eb;font:14px Tahoma,Arial,sans-serif}
      .wsm-emp-field textarea{min-height:70px;resize:vertical}
      .wsm-emp-check{display:flex;align-items:center;gap:8px;min-height:36px;color:#e5e7eb;font-size:13px}
      .wsm-emp-check input{width:18px;height:18px}
      .wsm-emp-tablewrap{overflow:auto;border:1px solid #26334d;border-radius:13px;background:#0f182b}
      table.wsm-emp-table{width:100%;border-collapse:collapse;min-width:760px;font-size:13px}
      table.wsm-emp-table th,table.wsm-emp-table td{padding:9px 10px;border-bottom:1px solid #1f2b44;text-align:right;vertical-align:middle;white-space:nowrap}
      table.wsm-emp-table th{background:#15213a;color:#b9c5db;font-size:12px;position:sticky;top:0;z-index:1}
      table.wsm-emp-table tr:last-child td{border-bottom:0}
      table.wsm-emp-table td.wrap{white-space:normal;min-width:150px}
      .wsm-emp-badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;border:1px solid transparent}
      .wsm-emp-badge.in,.wsm-emp-badge.paid,.wsm-emp-badge.final{background:rgba(16,185,129,.15);color:#6ee7b7;border-color:rgba(16,185,129,.4)}
      .wsm-emp-badge.out,.wsm-emp-badge.preview{background:rgba(148,163,184,.14);color:#cbd5e1;border-color:rgba(148,163,184,.35)}
      .wsm-emp-badge.draft{background:rgba(245,158,11,.15);color:#fcd34d;border-color:rgba(245,158,11,.4)}
      .wsm-emp-badge.excluded{background:rgba(239,68,68,.14);color:#fca5a5;border-color:rgba(239,68,68,.35)}
      .wsm-emp-punch-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:10px}
      .wsm-emp-punch-card{padding:12px;border:1px solid #26334d;border-radius:14px;background:#0f1a30;display:grid;gap:8px}
      .wsm-emp-pc-head{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}
      .wsm-emp-pc-head b{display:block;color:#fff;font-size:14px}
      .wsm-emp-pc-head small{display:block;color:#93a4c3;font-size:11px;line-height:1.6}
      .wsm-emp-pc-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}
      .wsm-emp-pc-actions .wsm-emp-btn{width:100%}
      .wsm-emp-sections{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:10px}
      .wsm-emp-kv{display:flex;justify-content:space-between;gap:10px;padding:5px 0;border-bottom:1px dashed #24304a;font-size:13px}
      .wsm-emp-kv:last-child{border-bottom:0}
      .wsm-emp-kv span{color:#93a4c3}
      .wsm-emp-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
      .wsm-emp-footer{position:absolute;left:0;right:0;bottom:0;padding:10px 16px;background:linear-gradient(180deg,rgba(11,18,32,.4),#0b1220 40%);display:flex;justify-content:space-between;gap:10px;align-items:center;pointer-events:none}
      .wsm-emp-status{pointer-events:auto;max-width:min(900px,92%);padding:8px 12px;border-radius:11px;font-size:12px;border:1px solid transparent}
      .wsm-emp-status.ok{background:rgba(5,150,105,.2);color:#a7f3d0;border-color:rgba(16,185,129,.45)}
      .wsm-emp-status.err{background:rgba(185,28,28,.25);color:#fecaca;border-color:rgba(239,68,68,.5)}
      .wsm-emp-status.info{background:rgba(79,70,229,.2);color:#c7d2fe;border-color:rgba(99,102,241,.45)}
      .wsm-emp-users{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:6px;max-height:260px;overflow:auto;padding:8px;border:1px solid #26334d;border-radius:12px;background:#0b1324}
      .wsm-emp-user{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:9px;font-size:12px}
      .wsm-emp-user:hover{background:#131f36}
      .wsm-emp-user small{color:#93a4c3}
      .wsm-emp-ded{width:110px;box-sizing:border-box;min-height:36px;padding:6px 8px;border:1px solid #33415e;border-radius:9px;background:#0b1324;color:#e5e7eb;font:13px Tahoma;direction:ltr;text-align:left}
      details.wsm-emp-details summary{cursor:pointer;color:#a5b4fc;font-size:12px}
      .wsm-emp-sessions{display:grid;gap:3px;margin-top:6px;font-size:12px;color:#cbd5e1}
      .wsm-emp-empty{padding:22px;text-align:center;color:#93a4c3}
      @media (max-width:640px){.wsm-emp-head{padding:10px}.wsm-emp-body{padding:10px 10px 96px}.wsm-emp-title{font-size:15px}.wsm-emp-punch-grid{grid-template-columns:1fr}}
    `;
    document.head.appendChild(style);
  }

  /* ------------------------------------------------------------ Elements */
  let overlay = null;
  let launch = null;

  function ensureChrome() {
    ensureCss();
    if (!launch) {
      launch = document.createElement('button');
      launch.id = 'wsm-emp-launch';
      launch.type = 'button';
      launch.textContent = 'کارمندان و حقوق';
      launch.setAttribute('aria-label', 'مدیریت کارمندان، حضور و حقوق');
      launch.addEventListener('click', openPanel);
      launch.style.display = 'none';
      document.body.appendChild(launch);
    }
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'wsm-emp-overlay';
      overlay.hidden = true;
      overlay.setAttribute('dir', 'rtl');
      overlay.addEventListener('click', onOverlayClick);
      overlay.addEventListener('change', onOverlayChange);
      overlay.addEventListener('input', onOverlayInput);
      document.body.appendChild(overlay);
    }
    syncLaunch();
  }

  function syncLaunch() {
    // Floating launch button removed per user request; panel is opened from coaches/payroll tab.
    if (!launch) { return; }
    launch.classList.remove('show');
    launch.style.display = 'none';
    launch.setAttribute('aria-current', state.open ? 'page' : 'false');
  }

  function openPanel() {
    ensureChrome();
    state.open = true;
    overlay.hidden = false;
    state.error = '';
    state.notice = '';
    state.tab = state.tab || 'today';
    syncLaunch();
    loadOverview();
  }

  function closePanel() {
    state.open = false;
    state.routeOpened = false;
    if (overlay) { overlay.hidden = true; }
    syncLaunch();
  }

  /* ------------------------------------------------------------- Network */
  async function request(route, options, isLoad) {
    if (state.saving) { return; }
    state.saving = true;
    state.error = '';
    if (!isLoad) { state.notice = ''; }
    if (isLoad) { state.loading = true; }
    render();
    try {
      const res = await api(route, options);
      if (res && typeof res === 'object') {
        state.data = res;
        if (res.month) { state.month = res.month; }
        state.notice = res.notice || '';
        if (!isLoad || res.notice) { state.deductions = {}; }
        if (route === 'staff-payroll/employees' && state.editing) { state.editing = null; }
      }
    } catch (error) {
      state.error = (error && error.message) ? String(error.message) : 'درخواست انجام نشد.';
    } finally {
      state.saving = false;
      state.loading = false;
      render();
    }
  }

  function loadOverview() {
    return request('staff-payroll/overview', { query: { month: state.month }, __wsmRevalidate: true, __wsmForceRefresh: true }, true);
  }

  /* -------------------------------------------------------------- Render */
  function render() {
    if (!overlay) { return; }
    overlay.hidden = !state.open;
    if (!state.open) { return; }
    const d = state.data;
    const busy = state.saving || state.loading;
    const dis = busy ? 'disabled' : '';
    let content = '';
    if (!d) {
      content = state.loading
        ? '<div class="wsm-emp-card wsm-emp-empty">در حال دریافت اطلاعات کارمندان…</div>'
        : '<div class="wsm-emp-card wsm-emp-empty">اطلاعات دریافت نشد. دوباره تلاش کنید.<br><br><button type="button" class="wsm-emp-btn primary" data-action="refresh"' + dis + '>تلاش دوباره</button></div>';
    } else {
      content = `<div class="wsm-emp-wrap">
        ${summaryHtml(d)}
        ${state.tab === 'today' ? todayTab(d, dis) : ''}
        ${state.tab === 'month' ? monthTab(d) : ''}
        ${state.tab === 'salary' ? salaryTab(d, dis) : ''}
        ${state.tab === 'employees' ? employeesTab(d, dis) : ''}
        ${state.tab === 'rules' ? rulesTab(d, dis) : ''}
      </div>`;
    }
    const tabs = [
      ['today', 'حضور امروز'],
      ['month', 'گزارش ماهانهٔ حضور'],
      ['salary', 'حقوق و دستمزد'],
      ['employees', 'کارمندان'],
      ['rules', 'قوانین و مدیران حقوق'],
    ].map(([key, label]) => `<button type="button" class="wsm-emp-tab${state.tab === key ? ' active' : ''}" data-action="tab" data-tab="${key}">${label}</button>`).join('');
    const status = state.error
      ? `<div class="wsm-emp-status err" role="alert">${esc(state.error)}</div>`
      : (state.notice ? `<div class="wsm-emp-status ok" role="status">${esc(state.notice)}</div>` : (busy ? '<div class="wsm-emp-status info" role="status">در حال ارتباط با سرور…</div>' : ''));
    overlay.innerHTML = `
      <div class="wsm-emp-head">
        <div class="wsm-emp-title"><span aria-hidden="true">🕒</span><div>کارمندان، حضور و حقوق<small>ورود و خروج با اثر انگشت یا دستی · محاسبهٔ خودکار ماهانه</small></div></div>
        <div class="wsm-emp-head-tools">
          <label class="wsm-emp-muted" for="wsm-emp-month">ماه:</label>
          <input id="wsm-emp-month" class="wsm-emp-input" type="month" value="${esc(state.month)}" ${dis}>
          <button type="button" class="wsm-emp-btn" data-action="refresh" ${dis}>به‌روزرسانی</button>
          <button type="button" class="wsm-emp-btn danger" data-action="close">بستن</button>
        </div>
      </div>
      <div class="wsm-emp-tabs" role="tablist">${tabs}</div>
      <div class="wsm-emp-body">${content}</div>
      <div class="wsm-emp-footer"><div>${status}</div><div class="wsm-emp-muted" style="pointer-events:auto">${d ? esc(faMonthLabel(state.month)) + ' · امروز ' + esc(faDate(d.today)) : ''}</div></div>
    `;
  }

  function summaryHtml(d) {
    const t = d.totals || {};
    return `<div class="wsm-emp-chips">
      <div class="wsm-emp-chip"><small>کارمندان فعال</small><b>${num(t.active_employees, 0)} نفر</b></div>
      <div class="wsm-emp-chip"><small>حاضر در محل (الان)</small><b>${num(t.inside_now, 0)} نفر</b></div>
      <div class="wsm-emp-chip"><small>جمع حضور ماه</small><b>${hours(t.month_hours)}</b></div>
      <div class="wsm-emp-chip"><small>جمع خالص حقوق ماه</small><b>${money(t.net)}</b></div>
      <div class="wsm-emp-chip"><small>پرداخت‌شده / نهایی</small><b>${num(t.paid_count, 0)} / ${num(t.final_count, 0)} فیش</b></div>
    </div>`;
  }

  function todayTab(d, dis) {
    const active = (d.employees || []).filter(e => e.status === 'active');
    const punchAllowed = d.can && d.can.punch;
    const cards = active.length ? active.map(e => {
      const inside = e.attendance.state === 'inside';
      const canDelete = punchAllowed;
      return `<article class="wsm-emp-punch-card">
        <div class="wsm-emp-pc-head">
          <div><b>${esc(e.name)}</b><small>${esc(e.role || 'بدون سمت')} · ${esc(SECTIONS[e.section] || 'عمومی')}${e.device_user_id ? ' · اثر انگشت: ' + esc(faDigits(e.device_user_id)) : ' · بدون شناسهٔ اثر انگشت'}</small></div>
          <span class="wsm-emp-badge ${inside ? 'in' : 'out'}">${inside ? 'داخل' : 'خارج'}</span>
        </div>
        <div class="wsm-emp-muted">آخرین تردد: ${e.attendance.last_punch_at ? esc(fmtDT(e.attendance.last_punch_at)) : '—'} · حضور ماه: ${hours(e.attendance.hours)}</div>
        <div class="wsm-emp-pc-actions">
          <button type="button" class="wsm-emp-btn good" data-action="punch" data-id="${e.id}" data-dir="in" ${(!punchAllowed || inside || dis) ? 'disabled' : ''}>ثبت ورود</button>
          <button type="button" class="wsm-emp-btn warn" data-action="punch" data-id="${e.id}" data-dir="out" ${(!punchAllowed || !inside || dis) ? 'disabled' : ''}>ثبت خروج</button>
        </div>
      </article>`;
    }).join('') : '<div class="wsm-emp-card wsm-emp-empty">هنوز کارمند فعالی ثبت نشده است. از تب «کارمندان» کارمند اضافه کنید.</div>';
    const logs = (d.attendance_today && d.attendance_today.items) || [];
    const rows = logs.length ? logs.map(row => `<tr>
      <td><b>${esc(row.staff_name || 'کارمند')}</b></td>
      <td><span class="wsm-emp-badge ${row.direction === 'in' ? 'in' : 'out'}">${row.direction === 'in' ? 'ورود' : 'خروج'}</span></td>
      <td>${esc(faTime(row.occurred_at))}</td>
      <td>${esc(SOURCE_LABELS[row.source] || row.source)}</td>
      <td class="wrap">${esc(row.note || '—')}</td>
      <td>${(punchAllowed && (row.manual || (d.can && d.can.edit_managers))) ? `<button type="button" class="wsm-emp-btn danger small" data-action="del-punch" data-id="${row.id}" ${dis}>حذف</button>` : ''}</td>
    </tr>`).join('') : '<tr><td colspan="6"><div class="wsm-emp-empty">امروز هنوز ترددی ثبت نشده است.</div></td></tr>';
    return `<div class="wsm-emp-card">
        <h3>ثبت سریع ورود و خروج</h3>
        <div class="wsm-emp-muted" style="margin-bottom:10px">با دستگاه اثر انگشت، ترددها خودکار از پل محلی ثبت می‌شوند. اگر دستگاه ندارید، از دکمه‌های زیر استفاده کنید.${!punchAllowed ? ' (برای ثبت دستی مجوز لازم است)' : ''}</div>
        <div class="wsm-emp-punch-grid">${cards}</div>
      </div>
      <div class="wsm-emp-card">
        <h3>ترددهای امروز (${esc(faDate(d.today))})</h3>
        <div class="wsm-emp-tablewrap"><table class="wsm-emp-table"><thead><tr><th>کارمند</th><th>نوع</th><th>ساعت</th><th>منبع</th><th>یادداشت</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>
      </div>`;
  }

  function monthTab(d) {
    const employees = (d.employees || []);
    const rows = employees.length ? employees.map(e => {
      const a = e.attendance || {};
      const sessions = Array.isArray(a.sessions) ? a.sessions : [];
      const sessionHtml = sessions.length
        ? `<details class="wsm-emp-details"><summary>${num(sessions.length, 0)} جلسه</summary><div class="wsm-emp-sessions">${sessions.map(s => `<span>${esc(faTime(s.in))} ← ${s.out ? esc(faTime(s.out)) : 'در حال حضور'} · ${hours((Number(s.seconds) || 0) / 3600)}</span>`).join('')}</div></details>`
        : '<span class="wsm-emp-muted">—</span>';
      return `<tr>
        <td><b>${esc(e.name)}</b>${e.status !== 'active' ? ' <span class="wsm-emp-badge excluded">غیرفعال</span>' : ''}<div class="wsm-emp-muted">${esc(e.role || '')}</div></td>
        <td>${esc(SECTIONS[e.section] || 'عمومی')}</td>
        <td>${num(a.days, 0)} روز</td>
        <td><b>${hours(a.hours)}</b></td>
        <td>${sessionHtml}</td>
        <td>${e.device_user_id ? esc(faDigits(e.device_user_id)) : '—'}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="6"><div class="wsm-emp-empty">کارمندی ثبت نشده است.</div></td></tr>';
    return `<div class="wsm-emp-card">
      <h3>حضور ماه ${esc(faMonthLabel(state.month))}</h3>
      <div class="wsm-emp-muted" style="margin-bottom:10px">ساعت‌ها از جفت‌کردن ورود و خروج هر کارمند در همین ماه محاسبه می‌شود. سشن بازِ امروز تا لحظهٔ فعلی (حداکثر ۱۶ ساعت) نمایش داده می‌شود.</div>
      <div class="wsm-emp-tablewrap"><table class="wsm-emp-table"><thead><tr><th>کارمند</th><th>بخش</th><th>روزهای حضور</th><th>جمع ساعت</th><th>جزئیات ورود/خروج</th><th>شناسهٔ اثر انگشت</th></tr></thead><tbody>${rows}</tbody></table></div>
    </div>`;
  }

  function salaryStatusBadge(status) {
    const key = ['paid', 'final', 'draft', 'excluded', 'preview'].includes(status) ? status : 'preview';
    return `<span class="wsm-emp-badge ${key}">${esc(STATUS_LABELS[status] || status)}</span>`;
  }

  function sectionCard(key, section) {
    if (!section) { return ''; }
    return `<div class="wsm-emp-card">
      <h3>بخش ${esc(section.label || SECTIONS[key])}</h3>
      <div class="wsm-emp-kv"><span>ورودی تعرفه‌ها و ثبت‌نام این ماه</span><b>${money(section.revenue)}</b></div>
      <div class="wsm-emp-kv"><span>درصد سهم کارمندان</span><b>${esc(faDigits(section.pool_percent))}٪</b></div>
      <div class="wsm-emp-kv"><span>مبلغ استخر کارمندان</span><b>${money(section.pool_amount)}</b></div>
      <div class="wsm-emp-kv"><span>روش تقسیم بین کارمندان</span><b>${section.split_mode === 'weight' ? 'بر اساس ضریب هر کارمند' : 'مساوی'}</b></div>
      <div class="wsm-emp-kv"><span>سهم‌بران درصدی / کل کارمندان بخش</span><b>${num(section.eligible_count, 0)} / ${num(section.employee_count, 0)}</b></div>
    </div>`;
  }

  function salaryTab(d, dis) {
    const canManage = !!(d.can && d.can.manage_payroll);
    const active = (d.employees || []).filter(e => e.status === 'active');
    const rows = active.length ? active.map(e => {
      const s = e.salary || {};
      const locked = !!s.locked;
      const editable = canManage && !locked && !dis;
      const dedValue = state.deductions[e.id] !== undefined ? state.deductions[e.id] : String(Number(s.deductions) || 0);
      const dedCell = s.status === 'paid' || s.status === 'final'
        ? `<span>${money(s.deductions)}</span>`
        : `<input class="wsm-emp-ded" type="text" inputmode="decimal" dir="ltr" data-ded="${e.id}" value="${esc(dedValue)}" ${editable ? '' : 'disabled'} aria-label="کسورات ${esc(e.name)}">`;
      return `<tr>
        <td><b>${esc(e.name)}</b><div class="wsm-emp-muted">${esc(e.role || '')}</div></td>
        <td>${esc(SECTIONS[e.section] || 'عمومی')}</td>
        <td>${hours(s.work_hours)}<div class="wsm-emp-muted">${num(s.work_days, 0)} روز</div></td>
        <td>${money(s.fixed_amount)}</td>
        <td>${money(s.hourly_amount)}</td>
        <td>${money(s.percent_amount)}</td>
        <td><b>${money(s.gross)}</b></td>
        <td>${dedCell}</td>
        <td><b>${money(s.net)}</b></td>
        <td>${salaryStatusBadge(s.status)}${s.paid_at ? `<div class="wsm-emp-muted">${esc(fmtDT(s.paid_at))}</div>` : ''}</td>
        <td>${(s.status === 'final' && canManage) ? `<button type="button" class="wsm-emp-btn good small" data-action="paid" data-id="${e.id}" ${dis}>ثبت پرداخت</button>` : ''}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="11"><div class="wsm-emp-empty">کارمند فعالی برای محاسبهٔ حقوق وجود ندارد.</div></td></tr>';
    return `<div class="wsm-emp-sections">${sectionCard('men', d.sections && d.sections.men)}${sectionCard('women', d.sections && d.sections.women)}</div>
      <div class="wsm-emp-card">
        <h3>محاسبهٔ حقوق ${esc(faMonthLabel(state.month))}</h3>
        <div class="wsm-emp-muted" style="margin-bottom:10px">فرمول هر کارمند: حقوق ثابت + (نرخ ساعتی × ساعت حضور) + سهم درصدی از استخر بخش. مبالغ «پیش‌نمایش» زنده هستند؛ با «محاسبه و ذخیرهٔ پیش‌نویس» ذخیره می‌شوند و با «نهایی‌سازی ماه» قفل می‌شوند.</div>
        <div class="wsm-emp-actions" style="margin-bottom:12px">
          ${canManage ? `
            <button type="button" class="wsm-emp-btn primary" data-action="calc" ${dis}>محاسبه و ذخیرهٔ پیش‌نویس</button>
            <button type="button" class="wsm-emp-btn good" data-action="finalize" ${dis}>نهایی‌سازی ماه</button>
            <button type="button" class="wsm-emp-btn" data-action="reopen" ${dis}>بازگشایی نهایی‌سازی</button>` : '<span class="wsm-emp-muted">برای محاسبه و نهایی‌سازی حقوق، مجوز مدیر حقوق لازم است.</span>'}
        </div>
        <div class="wsm-emp-tablewrap"><table class="wsm-emp-table"><thead><tr><th>کارمند</th><th>بخش</th><th>حضور ماه</th><th>ثابت</th><th>ساعتی</th><th>درصدی</th><th>جمع ناخالص</th><th>کسورات</th><th>خالص</th><th>وضعیت</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>
      </div>`;
  }

  function employeesTab(d, dis) {
    const canManage = !!(d.can && d.can.manage_employees);
    const list = d.employees || [];
    let form = '';
    if (state.editing !== null) {
      const editing = state.editing === 'new' ? null : list.find(item => Number(item.id) === Number(state.editing));
      if (!editing && state.editing !== 'new') { state.editing = null; }
      else {
        const e = editing || { name: '', role: '', phone: '', status: 'active', section: 'general', gender: '', device_user_id: '', use_fixed: 0, fixed_amount: '0', use_hourly: 0, hourly_rate: '0', use_percent: 0, pool_weight: '1', percent_sections: '', notes: '' };
        const poolSections = e.percent_sections || '';
        const poolSectionAuto = e.section === 'men' ? 'آقایان' : (e.section === 'women' ? 'بانوان' : 'هیچ‌کدام (بخش عمومی)');
        form = `<div class="wsm-emp-card">
          <h3>${state.editing === 'new' ? 'افزودن کارمند' : 'ویرایش کارمند: ' + esc(e.name)}</h3>
          <div class="wsm-emp-grid">
            <label class="wsm-emp-field">نام و نام خانوادگی *<input id="emp-name" type="text" value="${esc(e.name)}" autocomplete="off"></label>
            <label class="wsm-emp-field">سمت / نقش<input id="emp-role" type="text" value="${esc(e.role)}" autocomplete="off"></label>
            <label class="wsm-emp-field">موبایل<input id="emp-phone" type="text" inputmode="tel" dir="ltr" value="${esc(e.phone)}" autocomplete="off"></label>
            <label class="wsm-emp-field">بخش<select id="emp-section">${Object.keys(SECTIONS).map(key => `<option value="${key}" ${e.section === key ? 'selected' : ''}>${esc(SECTIONS[key])}</option>`).join('')}</select></label>
            <label class="wsm-emp-field">جنسیت<select id="emp-gender"><option value="" ${e.gender === '' ? 'selected' : ''}>ثبت نشده</option><option value="male" ${e.gender === 'male' ? 'selected' : ''}>مرد</option><option value="female" ${e.gender === 'female' ? 'selected' : ''}>زن</option></select></label>
            <label class="wsm-emp-field">شناسهٔ اثر انگشت روی دستگاه<input id="emp-device" type="text" dir="ltr" value="${esc(e.device_user_id)}" autocomplete="off" placeholder="مثلاً 101"><span class="wsm-emp-muted">همان عددی که روی دستگاه ZKTeco برای این کارمند ثبت شده است.</span></label>
            <label class="wsm-emp-field">وضعیت<select id="emp-status"><option value="active" ${e.status === 'active' ? 'selected' : ''}>فعال</option><option value="inactive" ${e.status === 'inactive' ? 'selected' : ''}>غیرفعال</option></select></label>
          </div>
          <div class="wsm-emp-grid" style="margin-top:12px">
            <div class="wsm-emp-card" style="background:#0b1324">
              <label class="wsm-emp-check"><input id="emp-use-fixed" type="checkbox" ${e.use_fixed ? 'checked' : ''}> حقوق ثابت ماهانه</label>
              <label class="wsm-emp-field">مبلغ حقوق ثابت (تومان)<input id="emp-fixed" type="text" inputmode="decimal" dir="ltr" value="${esc(e.fixed_amount)}"></label>
            </div>
            <div class="wsm-emp-card" style="background:#0b1324">
              <label class="wsm-emp-check"><input id="emp-use-hourly" type="checkbox" ${e.use_hourly ? 'checked' : ''}> حقوق ساعتی (بر اساس حضور)</label>
              <label class="wsm-emp-field">نرخ هر ساعت (تومان)<input id="emp-hourly" type="text" inputmode="decimal" dir="ltr" value="${esc(e.hourly_rate)}"></label>
            </div>
            <div class="wsm-emp-card" style="background:#0b1324">
              <label class="wsm-emp-check"><input id="emp-use-percent" type="checkbox" ${e.use_percent ? 'checked' : ''}> سهم درصدی از استخر ورودی بخش</label>
              <span class="wsm-emp-hint">اگر این تیک را بزنید، این کارمند از استخر درصدی بخشی که پایین‌تر انتخاب می‌کنید سهم می‌گیرد. استخر هر بخش = ورودی همان ماه (پرداخت‌های موفق آقایان یا بانوان) × درصدی که در تب «قوانین» تعیین شده است.</span>
              <label class="wsm-emp-field" style="margin-top:8px">سهم درصدی را از ورودی کدام بخش بگیرد؟<select id="emp-pool-sections">
                <option value="" ${poolSections === '' ? 'selected' : ''}>همان بخش خود کارمند (پیش‌فرض: ${esc(poolSectionAuto)})</option>
                <option value="men" ${poolSections === 'men' ? 'selected' : ''}>آقایان</option>
                <option value="women" ${poolSections === 'women' ? 'selected' : ''}>بانوان</option>
                <option value="men,women" ${poolSections === 'men,women' ? 'selected' : ''}>هر دو (آقایان + بانوان)</option>
              </select></label>
              <span class="wsm-emp-hint">در حالت «هر دو»، کارمند از استخر آقایان و استخر بانوان جداگانه سهم می‌گیرد و جمع هر دو به حقوقش اضافه می‌شود. اگر بخش کارمند «عمومی» است و باید درصد بگیرد، اینجا آقایان، بانوان یا هر دو را انتخاب کنید.</span>
              <label class="wsm-emp-field" style="margin-top:8px">ضریب سهم در استخر بخش<input id="emp-weight" type="text" inputmode="decimal" dir="ltr" value="${esc(e.pool_weight)}" placeholder="۱"></label>
              <span class="wsm-emp-hint">فرمول سهم: استخر بخش × ضریب این کارمند ÷ مجموع ضریب‌های کارمندان درصدی همان بخش. ضریب ۱ (پیش‌فرض) یعنی سهم مساوی؛ ضریب ۲ یعنی دو برابر کارمند با ضریب ۱؛ ضریب ۰ یعنی بدون سهم از استخر. مثال: استخر ۱۰ میلیون و دو کارمند با ضریب ۱ و ۳ → سهم‌ها ۲٫۵ و ۷٫۵ میلیون. این ضریب فقط وقتی اثر دارد که در تب «قوانین» روش تقسیم روی «بر اساس ضریب» باشد؛ در حالت «مساوی» همه ضریب ۱ حساب می‌شوند.</span>
            </div>
          </div>
          <label class="wsm-emp-field" style="margin-top:10px">یادداشت<textarea id="emp-notes">${esc(e.notes)}</textarea></label>
          <div class="wsm-emp-actions" style="margin-top:12px">
            <button type="button" class="wsm-emp-btn primary" data-action="emp-save" ${dis}>ذخیرهٔ کارمند</button>
            <button type="button" class="wsm-emp-btn" data-action="emp-cancel" ${dis}>انصراف</button>
          </div>
        </div>`;
      }
    }
    const rows = list.length ? list.map(e => `<tr>
      <td><b>${esc(e.name)}</b>${e.status !== 'active' ? ' <span class="wsm-emp-badge excluded">غیرفعال</span>' : ''}<div class="wsm-emp-muted">${esc(e.role || '')}</div></td>
      <td>${esc(SECTIONS[e.section] || 'عمومی')}</td>
      <td>${e.device_user_id ? esc(faDigits(e.device_user_id)) : '<span class="wsm-emp-muted">—</span>'}</td>
      <td class="wrap">${[
        e.use_fixed ? 'ثابت ' + money(e.fixed_amount) : '',
        e.use_hourly ? 'ساعتی ' + money(e.hourly_rate) : '',
        e.use_percent ? 'درصدی ' + poolSectionsText(e) + ' (ضریب ' + esc(faDigits(e.pool_weight)) + ')' : '',
      ].filter(Boolean).join(' · ') || '<span class="wsm-emp-muted">بدون حقوق تنظیم‌شده</span>'}</td>
      <td>${e.phone ? esc(faDigits(e.phone)) : '—'}</td>
      <td>${canManage ? `<button type="button" class="wsm-emp-btn small" data-action="emp-edit" data-id="${e.id}" ${dis}>ویرایش</button> <button type="button" class="wsm-emp-btn danger small" data-action="emp-delete" data-id="${e.id}" data-name="${esc(e.name)}" ${dis}>حذف</button>` : ''}</td>
    </tr>`).join('') : '<tr><td colspan="6"><div class="wsm-emp-empty">هنوز کارمندی ثبت نشده است.</div></td></tr>';
    return `${form}
      <div class="wsm-emp-card">
        <div class="wsm-emp-actions" style="justify-content:space-between;margin-bottom:10px">
          <h3 style="margin:0">فهرست کارمندان</h3>
          ${canManage ? `<button type="button" class="wsm-emp-btn primary" data-action="emp-new" ${dis}>افزودن کارمند</button>` : '<span class="wsm-emp-muted">برای افزودن/ویرایش کارمند مجوز مدیریت کارکنان لازم است.</span>'}
        </div>
        <div class="wsm-emp-tablewrap"><table class="wsm-emp-table"><thead><tr><th>نام</th><th>بخش</th><th>شناسهٔ اثر انگشت</th><th>تنظیمات حقوق</th><th>موبایل</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>
      </div>`;
  }

  function poolSectionsText(e) {
    const key = e.percent_sections || '';
    const eff = key || (e.section === 'men' ? 'men' : (e.section === 'women' ? 'women' : ''));
    if (eff === 'men,women') { return 'آقایان + بانوان'; }
    if (eff === 'men') { return 'آقایان'; }
    if (eff === 'women') { return 'بانوان'; }
    return 'بدون بخش';
  }

  function rulesTab(d, dis) {
    const rules = d.rules || {};
    const sections = rules.sections || {};
    const managers = Array.isArray(rules.managers) ? rules.managers.map(Number) : [];
    const users = Array.isArray(d.users) ? d.users : [];
    const canEdit = !!(d.can && d.can.edit_rules);
    const canEditManagers = !!(d.can && d.can.edit_managers);
    const sectionForms = ['men', 'women'].map(key => {
      const s = sections[key] || { pool_percent: '0', split_mode: 'equal' };
      const summary = (d.sections && d.sections[key]) || {};
      return `<div class="wsm-emp-card">
        <h3>بخش ${esc(SECTIONS[key])}</h3>
        <div class="wsm-emp-muted" style="margin-bottom:8px">ورودی این ماه: ${money(summary.revenue)} · کارمندان مشمول استخر: ${esc(faDigits(summary.eligible_count || 0))} نفر</div>
        <label class="wsm-emp-field">سهم درصدی کارمندان از ورودی این بخش (٪)
          <input id="rule-percent-${key}" type="text" inputmode="decimal" dir="ltr" value="${esc(s.pool_percent)}" ${canEdit ? '' : 'disabled'}>
        </label>
        <span class="wsm-emp-hint">استخر بخش = ورودی این ماه × این درصد. ورودی یعنی جمع پرداخت‌های موفق اعضای همین بخش در همین ماه. مثال: ورودی ۱۰۰ میلیون تومان با ۱۰٪ → استخر ۱۰ میلیون تومان. این استخر فقط بین کارمندان فعالی تقسیم می‌شود که تیک «سهم درصدی» دارند و در تب «کارمندان» بخش سهمشان را روی همین بخش یا «هر دو» گذاشته‌اند.</span>
        <label class="wsm-emp-field" style="margin-top:8px">روش تقسیم استخر بین کارمندان درصدی این بخش
          <select id="rule-split-${key}" ${canEdit ? '' : 'disabled'}>
            <option value="equal" ${s.split_mode !== 'weight' ? 'selected' : ''}>مساوی بین همهٔ کارمندان درصدی بخش</option>
            <option value="weight" ${s.split_mode === 'weight' ? 'selected' : ''}>بر اساس ضریب هر کارمند</option>
          </select>
        </label>
        <span class="wsm-emp-hint"><b>مساوی:</b> استخر بین همهٔ کارمندان درصدی این بخش برابر تقسیم می‌شود و ضریب‌ها نادیده گرفته می‌شوند. <b>بر اساس ضریب:</b> سهم هر نفر = استخر × ضریب او ÷ مجموع ضریب‌ها؛ ضریب ۱ پیش‌فرض است و ضریب ۲ یعنی دو برابر. مثال: استخر ۱۰ میلیون و دو کارمند با ضریب ۱ و ۳ → سهم‌ها ۲٫۵ و ۷٫۵ میلیون تومان.</span>
      </div>`;
    }).join('');
    const userRows = users.length ? users.map(user => `<label class="wsm-emp-user" data-name="${esc((String(user.name || '') + ' ' + String(user.login || '')).toLowerCase())}"><input type="checkbox" class="wsm-emp-manager" value="${user.id}" ${managers.includes(Number(user.id)) ? 'checked' : ''} ${canEditManagers && canEdit ? '' : 'disabled'}><span><b>${esc(user.name)}</b> <small>${esc(user.role_label || (user.roles && user.roles.length ? user.roles.join(', ') : 'کارمند'))}${user.login ? ' · ' + esc(user.login) : ''}${user.status === 'inactive' ? ' · غیرفعال' : ''}</small></span></label>`).join('') : '<div class="wsm-emp-muted">هنوز کارمند افزونه ساخته نشده است. از بخش «کاربران» افزونه کارمند بسازید.</div>';
    return `<div class="wsm-emp-card">
        <h3>چطور کار می‌کند؟</h3>
        <div class="wsm-emp-muted" style="line-height:2">۱) کارمند را در تب «کارمندان» بسازید و شناسهٔ اثر انگشت او روی دستگاه ZKTeco را وارد کنید. ۲) پل محلی ترددها را می‌فرستد و ورود/خروج خودکار ثبت می‌شود؛ ثبت دستی هم ممکن است. ۳) در تب «حقوق و دستمزد» مبلغ ثابت، نرخ ساعتی و/یا درصد سهم را تنظیم کنید. ۴) هر ماه مبلغ ورودی بخش (پرداخت‌های تعرفه و ثبت‌نام ورزشکاران همان جنسیت) به‌صورت خودکار خوانده می‌شود و حقوق محاسبه می‌شود.</div>
      </div>
      <div class="wsm-emp-sections">${sectionForms}</div>
      <div class="wsm-emp-card">
        <h3>چه کسی حقوق را محاسبه و نهایی می‌کند؟</h3>
        <div class="wsm-emp-muted" style="margin-bottom:8px">اگر کاربری را انتخاب کنید، فقط همان کاربران (علاوه بر مدیر کل) می‌توانند پیش‌نویس حقوق را ذخیره، ماه را نهایی یا پرداخت را ثبت کنند. اگر هیچ‌کس انتخاب نشود، هر کاربر دارای مجوز مدیریت حقوق/کارکنان می‌تواند.${!canEditManagers ? ' تغییر این فهرست فقط با مدیر کل است.' : ''}</div>
        <div class="wsm-emp-muted" style="margin-bottom:8px">فقط کارمندان این افزونه (ساخته‌شده در بخش «کاربران») اینجا نمایش داده می‌شوند؛ اعضا و مشتریان سایت در این فهرست نیستند.</div>
        ${users.length > 1 ? '<input id="wsm-emp-user-search" class="wsm-emp-input" type="search" placeholder="جست‌وجوی کارمند…" style="width:100%;box-sizing:border-box;margin-bottom:8px">' : ''}
        <div class="wsm-emp-users">${userRows}</div>
      </div>
      <div class="wsm-emp-card">
        <div class="wsm-emp-actions">
          <button type="button" class="wsm-emp-btn primary" data-action="rules-save" ${(!canEdit || dis) ? 'disabled' : ''}>ذخیرهٔ قوانین</button>
          <span class="wsm-emp-muted">درصدها را بین ۰ تا ۱۰۰ وارد کنید.</span>
        </div>
      </div>`;
  }

  /* ------------------------------------------------------------- Actions */
  function onOverlayClick(event) {
    const target = event.target.closest('[data-action]');
    if (!target || target.disabled) { return; }
    const action = target.dataset.action;
    if (action === 'close') { event.preventDefault(); closePanel(); return; }
    if (action === 'refresh') { event.preventDefault(); loadOverview(); return; }
    if (action === 'tab') { event.preventDefault(); state.tab = target.dataset.tab || 'today'; state.error = ''; state.notice = ''; render(); return; }
    if (action === 'punch') {
      event.preventDefault();
      const staffId = Number(target.dataset.id || 0);
      const direction = target.dataset.dir === 'out' ? 'out' : 'in';
      request('staff-payroll/attendance', { method: 'POST', body: { staff_id: staffId, direction: direction, month: state.month } });
      return;
    }
    if (action === 'del-punch') {
      event.preventDefault();
      if (!window.confirm('این تردد حذف شود؟')) { return; }
      request('staff-payroll/attendance/' + Number(target.dataset.id || 0), { method: 'DELETE', query: { month: state.month } });
      return;
    }
    if (action === 'calc') {
      event.preventDefault();
      const deductions = {};
      overlay.querySelectorAll('.wsm-emp-ded').forEach(input => { deductions[input.dataset.ded] = input.value; });
      state.deductions = Object.assign({}, state.deductions, deductions);
      request('staff-payroll/calculate', { method: 'POST', body: { month: state.month, deductions: deductions } });
      return;
    }
    if (action === 'finalize') {
      event.preventDefault();
      if (!window.confirm('حقوق ماه ' + faMonthLabel(state.month) + ' نهایی شود؟ بعد از نهایی‌سازی، تغییر حضور مبالغ این ماه را عوض نمی‌کند.')) { return; }
      request('staff-payroll/finalize', { method: 'POST', body: { month: state.month } });
      return;
    }
    if (action === 'reopen') {
      event.preventDefault();
      if (!window.confirm('نهایی‌سازی این ماه بازگشایی شود و فیش‌های نهایی به پیش‌نویس برگردند؟')) { return; }
      request('staff-payroll/finalize', { method: 'POST', body: { month: state.month, action: 'reopen' } });
      return;
    }
    if (action === 'paid') {
      event.preventDefault();
      const staffId = Number(target.dataset.id || 0);
      const note = window.prompt('یادداشت پرداخت (اختیاری):', '');
      if (note === null) { return; }
      request('staff-payroll/paid', { method: 'POST', body: { month: state.month, staff_id: staffId, payment_note: note } });
      return;
    }
    if (action === 'emp-new') { event.preventDefault(); state.editing = 'new'; state.error = ''; render(); return; }
    if (action === 'emp-edit') { event.preventDefault(); state.editing = Number(target.dataset.id); state.error = ''; render(); return; }
    if (action === 'emp-cancel') { event.preventDefault(); state.editing = null; state.error = ''; render(); return; }
    if (action === 'emp-delete') {
      event.preventDefault();
      const delId = Number(target.dataset.id || 0);
      const delName = target.dataset.name || 'این کارمند';
      if (!delId) { return; }
      if (!window.confirm('کارمند «' + delName + '» با همهٔ ترددها، پروفایل و فیش‌های حقوقش برای همیشه حذف شود؟ این کار برگشت‌پذیر نیست.')) { return; }
      request('staff-payroll/employees/' + delId, { method: 'DELETE', query: { month: state.month, force: 1 } });
      return;
    }
    if (action === 'emp-save') {
      event.preventDefault();
      const get = id => { const el = overlay.querySelector('#' + id); return el ? el.value : ''; };
      const checked = id => { const el = overlay.querySelector('#' + id); return !!(el && el.checked); };
      const body = {
        month: state.month,
        id: state.editing && state.editing !== 'new' ? Number(state.editing) : 0,
        name: get('emp-name').trim(),
        role: get('emp-role').trim(),
        phone: get('emp-phone').trim(),
        section: get('emp-section'),
        gender: get('emp-gender'),
        device_user_id: get('emp-device').trim(),
        status: get('emp-status'),
        notes: get('emp-notes'),
        use_fixed: checked('emp-use-fixed') ? 1 : 0,
        fixed_amount: get('emp-fixed').trim() || '0',
        use_hourly: checked('emp-use-hourly') ? 1 : 0,
        hourly_rate: get('emp-hourly').trim() || '0',
        use_percent: checked('emp-use-percent') ? 1 : 0,
        pool_weight: get('emp-weight').trim() || '1',
        percent_sections: get('emp-pool-sections'),
      };
      if (!body.name) { state.error = 'نام کارمند را وارد کنید.'; render(); return; }
      request('staff-payroll/employees', { method: 'POST', body: body });
      return;
    }
    if (action === 'rules-save') {
      event.preventDefault();
      const get = id => { const el = overlay.querySelector('#' + id); return el ? el.value : ''; };
      const body = {
        month: state.month,
        sections: {
          men: { pool_percent: get('rule-percent-men').trim() || '0', split_mode: get('rule-split-men') || 'equal' },
          women: { pool_percent: get('rule-percent-women').trim() || '0', split_mode: get('rule-split-women') || 'equal' },
        },
      };
      const managerBoxes = overlay.querySelectorAll('.wsm-emp-manager');
      if (managerBoxes.length && !managerBoxes[0].disabled) {
        body.managers = Array.from(managerBoxes).filter(box => box.checked).map(box => Number(box.value));
      }
      request('staff-payroll/rules', { method: 'PUT', body: body });
      return;
    }
  }

  function onOverlayChange(event) {
    if (event.target && event.target.id === 'wsm-emp-month') {
      const value = String(event.target.value || '');
      if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(value)) { return; }
      state.month = value;
      state.editing = null;
      state.deductions = {};
      loadOverview();
    }
  }

  function onOverlayInput(event) {
    const target = event.target;
    if (target && target.id === 'wsm-emp-user-search') {
      const q = String(target.value || '').trim().toLowerCase();
      overlay.querySelectorAll('.wsm-emp-user').forEach(label => {
        label.style.display = (!q || String(label.dataset.name || '').includes(q)) ? '' : 'none';
      });
      return;
    }
    if (target && target.classList && target.classList.contains('wsm-emp-ded')) {
      state.deductions[target.dataset.ded] = target.value;
    }
  }

  /* --------------------------------------------------------------- Mount */
  function mount() {
    if (!document.body) { return; }
    ensureChrome();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
  } else {
    mount();
  }
  try {
    new MutationObserver(() => { ensureChrome(); syncLaunch(); }).observe(document.documentElement, { childList: true, subtree: true });
  } catch (_) {}
  function staffRouteActive() {
    return /(?:[?&])club=staff(?:&|$)/.test(String(location.hash || ''));
  }
  function syncRoute() {
    ensureChrome();
    syncLaunch();
    if (staffRouteActive()) {
      if (!state.open) { state.routeOpened = true; openPanel(); }
    } else if (state.open && state.routeOpened) {
      closePanel();
    }
  }
  window.WSM_OPEN_STAFF_PAYROLL = openPanel;
  window.addEventListener('hashchange', syncRoute);
  try { syncRoute(); } catch (_) {}
  window.WSMStaffPayrollUI = { open: openPanel, close: closePanel };
})();
