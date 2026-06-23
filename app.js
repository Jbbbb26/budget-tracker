const API = 'api';
let currentUser = null;
let categories = [];
let currentMonth = new Date().toISOString().slice(0, 7);

// ── INIT ──
async function init() {
  try {
    const res = await fetch(`${API}/auth.php?action=me`);
    const data = await res.json();
    if (data.user) {
      currentUser = data.user;
      showApp();
    } else {
      showAuth();
    }
  } catch {
    showAuth();
  }
}

function showAuth() {
  document.getElementById('auth-screen').classList.remove('hidden');
  document.getElementById('app').classList.add('hidden');
}

async function showApp() {
  document.getElementById('auth-screen').classList.add('hidden');
  document.getElementById('app').classList.remove('hidden');

  document.getElementById('sidebar-name').textContent = currentUser.name;
  document.getElementById('sidebar-avatar').textContent = currentUser.name.charAt(0).toUpperCase();

  categories = await loadCategories();
  populateCategorySelects();
  showPage('dashboard', document.querySelector('.nav-item.active'));
}

// ── AUTH ──
function switchTab(tab) {
  document.querySelectorAll('.tab-btn').forEach((b, i) => {
    b.classList.toggle('active', (i === 0 && tab === 'login') || (i === 1 && tab === 'register'));
  });
  document.getElementById('login-form').classList.toggle('hidden', tab !== 'login');
  document.getElementById('register-form').classList.toggle('hidden', tab !== 'register');
}

async function login() {
  const email = document.getElementById('login-email').value.trim();
  const password = document.getElementById('login-password').value;
  const errEl = document.getElementById('login-error');
  errEl.classList.add('hidden');

  const res = await fetch(`${API}/auth.php?action=login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password })
  });
  const data = await res.json();
  if (data.error) { errEl.textContent = data.error; errEl.classList.remove('hidden'); return; }
  currentUser = data.user;
  showApp();
}

async function register() {
  const name = document.getElementById('reg-name').value.trim();
  const email = document.getElementById('reg-email').value.trim();
  const password = document.getElementById('reg-password').value;
  const monthly_budget = parseFloat(document.getElementById('reg-budget').value) || 0;
  const errEl = document.getElementById('reg-error');
  errEl.classList.add('hidden');

  const res = await fetch(`${API}/auth.php?action=register`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ name, email, password, monthly_budget })
  });
  const data = await res.json();
  if (data.error) { errEl.textContent = data.error; errEl.classList.remove('hidden'); return; }
  currentUser = data.user;
  showApp();
}

async function logout() {
  await fetch(`${API}/auth.php?action=logout`);
  currentUser = null;
  showAuth();
}

// ── NAV ──
function showPage(name, linkEl) {
  document.querySelectorAll('.page').forEach(p => p.classList.add('hidden'));
  document.getElementById(`page-${name}`).classList.remove('hidden');

  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  if (linkEl) linkEl.classList.add('active');

  if (name === 'dashboard') loadDashboard();
  else if (name === 'expenses') loadExpenses();
  else if (name === 'settings') loadSettings();
}

function toggleMobileMenu() {
  document.getElementById('mobile-nav').classList.toggle('hidden');
}

// ── CATEGORIES ──
async function loadCategories() {
  const res = await fetch(`${API}/categories.php`);
  const data = await res.json();
  return data.categories || [];
}

function populateCategorySelects() {
  const selects = ['exp-category', 'filter-category'];
  selects.forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    const isFilter = id === 'filter-category';
    if (isFilter) el.innerHTML = '<option value="">All categories</option>';
    else el.innerHTML = '<option value="">Select category...</option>';

    categories.forEach(c => {
      const opt = document.createElement('option');
      opt.value = c.id;
      opt.textContent = c.name;
      el.appendChild(opt);
    });
  });
}

// ── DASHBOARD ──
async function loadDashboard() {
  const hour = new Date().getHours();
  const greet = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
  document.getElementById('dash-greeting').textContent = `${greet}, ${currentUser.name.split(' ')[0]}!`;
  document.getElementById('dash-month').textContent = new Date().toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });

  const [summaryRes, recentRes] = await Promise.all([
    fetch(`${API}/expenses.php?action=summary&month=${currentMonth}`),
    fetch(`${API}/expenses.php?action=recent&limit=5`)
  ]);

  const summary = await summaryRes.json();
  const recent = await recentRes.json();

  updateBudgetRing(summary.total_spent, summary.monthly_budget);
  renderCategoryBars(summary.categories, summary.total_spent);
  renderExpenseList('recent-list', recent.expenses);
}

function updateBudgetRing(spent, budget) {
  const pct = budget > 0 ? Math.min((spent / budget) * 100, 100) : 0;
  const circumference = 326.7;
  const offset = circumference - (pct / 100) * circumference;
  const ring = document.getElementById('ring-progress');
  ring.style.strokeDashoffset = offset;

  const color = pct >= 90 ? '#ef4444' : pct >= 70 ? '#f59e0b' : '#6366f1';
  ring.style.stroke = color;

  document.getElementById('ring-pct').textContent = Math.round(pct) + '%';
  document.getElementById('stat-budget').textContent = '₱' + formatNum(budget);
  document.getElementById('stat-spent').textContent = '₱' + formatNum(spent);
  const remaining = budget - spent;
  const remEl = document.getElementById('stat-remaining');
  remEl.textContent = '₱' + formatNum(Math.abs(remaining));
  remEl.className = 'stat-value ' + (remaining < 0 ? 'danger' : 'success');
}

function renderCategoryBars(cats, totalSpent) {
  const container = document.getElementById('category-bars');
  const withData = cats.filter(c => parseFloat(c.total) > 0);

  if (!withData.length) {
    container.innerHTML = '<div class="empty-state"><i class="ti ti-chart-bar"></i><p>No expenses this month yet</p></div>';
    return;
  }

  const max = Math.max(...withData.map(c => parseFloat(c.total)));
  container.innerHTML = withData.map(c => {
    const total = parseFloat(c.total);
    const pct = max > 0 ? (total / max * 100).toFixed(1) : 0;
    const bgColor = c.color + '22';
    return `
    <div class="cat-bar-item">
      <div class="cat-bar-top">
        <div class="cat-bar-name">
          <div class="cat-icon" style="background:${bgColor};color:${c.color}">
            <i class="ti ${c.icon}" aria-hidden="true"></i>
          </div>
          ${escHtml(c.name)}
        </div>
        <span class="cat-bar-amount">₱${formatNum(total)}</span>
      </div>
      <div class="bar-track">
        <div class="bar-fill" style="width:${pct}%;background:${c.color}"></div>
      </div>
    </div>`;
  }).join('');
}

function renderExpenseList(containerId, expenses) {
  const container = document.getElementById(containerId);
  if (!expenses || !expenses.length) {
    container.innerHTML = '<div class="empty-state"><i class="ti ti-receipt-off"></i><p>No expenses to show</p></div>';
    return;
  }

  container.innerHTML = expenses.map(e => {
    const cat = categories.find(c => c.id == e.category_id) || {};
    const color = e.color || cat.color || '#6366f1';
    const icon = e.icon || cat.icon || 'ti-tag';
    const bgColor = color + '22';
    const dateStr = new Date(e.expense_date + 'T00:00').toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
    return `
    <div class="expense-item">
      <div class="exp-icon" style="background:${bgColor};color:${color}">
        <i class="ti ${icon}" aria-hidden="true"></i>
      </div>
      <div class="exp-info">
        <div class="exp-desc">${escHtml(e.description || e.category_name)}</div>
        <div class="exp-meta">${escHtml(e.category_name)} · ${dateStr}</div>
      </div>
      <span class="exp-amount">₱${formatNum(e.amount)}</span>
      <button class="delete-btn" onclick="deleteExpense(${e.id})" aria-label="Delete expense">
        <i class="ti ti-trash" aria-hidden="true"></i>
      </button>
    </div>`;
  }).join('');
}

// ── EXPENSES PAGE ──
async function loadExpenses() {
  const monthEl = document.getElementById('expenses-month');
  if (!monthEl.value) monthEl.value = currentMonth;
  const month = monthEl.value;
  const catId = document.getElementById('filter-category').value;

  let url = `${API}/expenses.php?action=list&month=${month}`;
  if (catId) url += `&category=${catId}`;

  const res = await fetch(url);
  const data = await res.json();
  renderExpenseList('expenses-list', data.expenses);
}

// ── ADD EXPENSE ──
function openAddExpense() {
  document.getElementById('exp-date').value = new Date().toISOString().split('T')[0];
  document.getElementById('exp-amount').value = '';
  document.getElementById('exp-description').value = '';
  document.getElementById('exp-category').value = '';
  document.getElementById('modal-error').classList.add('hidden');
  document.getElementById('modal-overlay').classList.remove('hidden');
}

function closeModal() {
  document.getElementById('modal-overlay').classList.add('hidden');
}

async function addExpense() {
  const category_id = document.getElementById('exp-category').value;
  const amount = document.getElementById('exp-amount').value;
  const description = document.getElementById('exp-description').value;
  const expense_date = document.getElementById('exp-date').value;
  const errEl = document.getElementById('modal-error');

  if (!category_id || !amount || !expense_date) {
    errEl.textContent = 'Please fill in category, amount, and date.';
    errEl.classList.remove('hidden');
    return;
  }

  const res = await fetch(`${API}/expenses.php?action=add`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ category_id, amount: parseFloat(amount), description, expense_date })
  });

  const data = await res.json();
  if (data.error) { errEl.textContent = data.error; errEl.classList.remove('hidden'); return; }

  closeModal();
  const activePage = document.querySelector('.page:not(.hidden)');
  if (activePage?.id === 'page-dashboard') loadDashboard();
  else if (activePage?.id === 'page-expenses') loadExpenses();
}

async function deleteExpense(id) {
  if (!confirm('Delete this expense?')) return;

  const res = await fetch(`${API}/expenses.php?action=delete`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ id })
  });

  const data = await res.json();
  if (data.success) {
    const activePage = document.querySelector('.page:not(.hidden)');
    if (activePage?.id === 'page-dashboard') loadDashboard();
    else loadExpenses();
  }
}

// ── AI TIPS ──
async function loadAITips() {
  const container = document.getElementById('ai-tips-container');
  container.innerHTML = `<div class="ai-prompt-box">
    <i class="ti ti-loader-2" style="font-size:2rem;color:#6366f1;animation:spin 1s linear infinite"></i>
    <p>Analyzing your spending habits...</p>
  </div>
  <style>@keyframes spin{to{transform:rotate(360deg)}}</style>`;

  const res = await fetch(`${API}/ai_tips.php`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ month: currentMonth })
  });

  const data = await res.json();

  if (data.error || !data.tips?.length) {
    container.innerHTML = `<div class="ai-prompt-box">
      <i class="ti ti-alert-circle" style="font-size:2rem;color:#ef4444"></i>
      <p>Could not load tips. Make sure your API key is set in config.php</p>
    </div>`;
    return;
  }

  container.innerHTML = `<div class="ai-tips-grid">
    ${data.tips.map(tip => `
    <div class="tip-card ${tip.type || 'info'}">
      <div class="tip-icon"><i class="ti ${tip.icon || 'ti-bulb'}" aria-hidden="true"></i></div>
      <div>
        <div class="tip-title">${escHtml(tip.title)}</div>
        <div class="tip-message">${escHtml(tip.message)}</div>
      </div>
    </div>`).join('')}
  </div>`;
}

// ── SETTINGS ──
function loadSettings() {
  document.getElementById('settings-name').value = currentUser.name;
  document.getElementById('settings-email').value = currentUser.email;
  document.getElementById('settings-budget').value = currentUser.monthly_budget || '';
}

async function saveBudget() {
  const budget = parseFloat(document.getElementById('settings-budget').value) || 0;
  const res = await fetch(`${API}/auth.php?action=update_budget`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ monthly_budget: budget })
  });
  const data = await res.json();
  if (data.success) {
    currentUser.monthly_budget = budget;
    const msg = document.getElementById('settings-msg');
    msg.classList.remove('hidden');
    setTimeout(() => msg.classList.add('hidden'), 2500);
  }
}

// ── UTILS ──
function formatNum(n) {
  return parseFloat(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escHtml(str) {
  const d = document.createElement('div');
  d.textContent = str || '';
  return d.innerHTML;
}

// ── START ──
init();
