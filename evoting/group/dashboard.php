<?php
require_once __DIR__ . '/../src/bootstrap.php';
$GLOBALS['icon_base'] = '../assets/icons.svg';
$user = require_login(2, false, '../index.php');
$adminName = $user['name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Group Admin Dashboard — E-Voting</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/ui.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f0f2f8; --card: #fff;
      --blue: #1a56db; --blue2: #1e40af; --blue-light: rgba(26,86,219,.07);
      --green: #047857; --green-light: rgba(5,150,105,.09);
      --red: #b91c1c; --amber: #b45309;
      --muted: #4b5563; --border: #e5e7eb; --radius: 14px;
      --sidebar: 260px;
    }
    body { font-family: 'Outfit', sans-serif; background: var(--paper); color: var(--ink); display: flex; min-height: 100vh; }

    /* Sidebar */
    .sidebar {
      width: var(--sidebar); background: linear-gradient(175deg, #1a3260 0%, #0d1f42 100%);
      display: flex; flex-direction: column; padding: 28px 0;
      position: fixed; top: 0; bottom: 0; left: 0; z-index: 200;
      overflow-y: auto;
    }
    .sidebar-brand { padding: 0 24px 28px; border-bottom: 1px solid rgba(255,255,255,.12); }
    .sidebar-brand .logo { color: #fff; display: block; }
    .sidebar-brand .logo .icon { width: 28px; height: 28px; vertical-align: 0; }
    .sidebar-brand h2 { color: #fff; font-size: 16px; font-weight: 700; margin-top: 8px; }
    .sidebar-brand p  { color: rgba(255,255,255,.75); font-size: 12px; }
    .sidebar-nav { padding: 20px 12px; flex: 1; }
    .nav-item {
      display: flex; align-items: center; gap: 12px;
      width: 100%; min-height: 44px;
      padding: 11px 16px; border: none; background: none; text-align: left;
      border-radius: 10px; cursor: pointer;
      font-family: inherit;
      color: rgba(255,255,255,.82); font-size: 14px; font-weight: 500;
      transition: background .2s, color .2s; margin-bottom: 4px;
    }
    .nav-item:hover  { background: rgba(255,255,255,.09); color: #fff; }
    .nav-item.active { background: rgba(26,86,219,.65); color: #fff; }
    .nav-item .icon  { width: 18px; height: 18px; vertical-align: 0; }
    .nav-item:focus-visible { outline-color: #fff; }
    .sidebar-footer {
      padding: 16px 12px; border-top: 1px solid rgba(255,255,255,.12);
    }
    .sidebar-user { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: rgba(255,255,255,.07); border-radius: 10px; }
    .sidebar-avatar {
      width: 38px; height: 38px; border-radius: 50%; background: rgba(255,255,255,.15);
      display: flex; align-items: center; justify-content: center; color: #fff; flex-shrink: 0;
    }
    .sidebar-avatar .icon { width: 20px; height: 20px; vertical-align: 0; }
    .sidebar-user .name { color: #fff; font-size: 13px; font-weight: 600; overflow-wrap: anywhere; }
    .sidebar-user .sub { color: rgba(255,255,255,.75); font-size: 11px; }

    .sidebar-overlay {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,.45); z-index: 150;
    }
    .sidebar-overlay.show { display: block; }

    /* Main */
    .main { margin-left: var(--sidebar); flex: 1; padding: 32px; min-width: 0; }
    .topbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 28px; }
    .topbar-left { display: flex; align-items: center; gap: 10px; }
    .topbar h1 { font-size: 22px; font-weight: 700; }
    .btn.menu-btn { display: none; }

    .btn {
      min-height: 40px;
      padding: 9px 18px; border-radius: 10px; font-family: inherit; font-size: 14px; font-weight: 600;
      cursor: pointer; border: none; transition: background .2s, border-color .2s, color .2s;
      display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    }
    .btn .icon { width: 17px; height: 17px; vertical-align: 0; }
    .btn-primary { background: var(--blue); color: #fff; }
    .btn-primary:hover { background: var(--blue2); }
    .btn-outline { background: #fff; border: 1.5px solid #d1d5db; color: var(--ink); }
    .btn-outline:hover { border-color: var(--blue); color: var(--blue); }
    .btn-sm { padding: 6px 14px; font-size: 13px; min-height: 34px; }
    .btn:disabled { opacity: .65; cursor: not-allowed; }

    /* Stats */
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px,1fr)); gap: 16px; margin-bottom: 28px; }
    .stat-card { background: var(--card); border-radius: var(--radius); padding: 20px; border: 1px solid var(--border); }
    .stat-card .stat-icon { color: var(--blue); margin-bottom: 8px; display: block; }
    .stat-card .stat-icon .icon { width: 26px; height: 26px; vertical-align: 0; }
    .stat-card .stat-val  { font-size: 24px; font-weight: 700; }
    .stat-card .stat-lbl  { font-size: 12px; color: var(--muted); margin-top: 4px; }

    /* Views */
    .view { display: none; }
    .view.active { display: block; }

    /* Cards */
    .content-card { background: var(--card); border-radius: 20px; border: 1px solid var(--border); padding: 28px; margin-bottom: 24px; }
    .content-card h2 { font-size: 17px; font-weight: 700; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
    .content-card h2 .icon { color: var(--blue); width: 20px; height: 20px; vertical-align: 0; }
    .content-card p.lead { color: var(--muted); font-size: 14px; line-height: 1.7; }

    /* Form */
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .field { margin-bottom: 16px; }
    .field label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    .field input, .field select, .field textarea {
      width: 100%; padding: 11px 14px; border: 1.5px solid #d1d5db;
      border-radius: 12px; font-family: inherit; font-size: 15px; color: var(--ink);
      background: #fff; outline: none; transition: border-color .2s, box-shadow .2s;
    }
    .field input:focus, .field select:focus, .field textarea:focus {
      border-color: var(--blue); box-shadow: 0 0 0 3px rgba(26,86,219,.1);
    }
    .field input[type=file] { padding: 9px 12px; }

    /* Table */
    .table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
    table { width: 100%; border-collapse: collapse; min-width: 420px; }
    th { text-align: left; font-size: 12px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; padding: 0 16px 12px; white-space: nowrap; }
    td { padding: 12px 16px; border-top: 1px solid var(--border); font-size: 14px; }
    tr:hover td { background: var(--blue-light); }
    .candidate-row-photo { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; background: #e5e7eb; }
    .avatar-fallback { color: var(--muted); display: inline-flex; }
    .avatar-fallback .icon { width: 24px; height: 24px; vertical-align: 0; }

    /* Result bars */
    .result-wrap { margin-bottom: 14px; }
    .result-head { display: flex; justify-content: space-between; gap: 8px 14px; flex-wrap: wrap; font-size: 14px; font-weight: 500; margin-bottom: 6px; }
    .result-name { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .rank-icon { color: var(--amber); width: 18px; height: 18px; vertical-align: 0; }
    .result-meta { font-size: 12px; color: var(--muted); font-weight: 400; }
    .result-bar  { height: 8px; background: #e5e7eb; border-radius: 8px; overflow: hidden; }
    .result-fill { height: 100%; background: linear-gradient(90deg, var(--blue), #60a5fa); border-radius: 8px; transition: width 1.2s ease; }

    .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
    .badge-blue  { background: var(--blue-light); color: var(--blue); }
    .badge-green { background: var(--green-light); color: var(--green); }
    .badge-amber { background: #fffbeb; color: var(--amber); }

    .results-select { max-width: 100%; padding: 10px 14px; border-radius: 10px; border: 1.5px solid #d1d5db; font-family: inherit; font-size: 15px; outline: none; background: #fff; color: var(--ink); }
    .results-select:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(26,86,219,.1); }
    .muted-text { color: var(--muted); font-size: 14px; line-height: 1.6; }

    /* Toast */
    .toast {
      position: fixed; top: 20px; right: 20px; z-index: 600;
      max-width: min(360px, calc(100vw - 32px));
      display: flex; align-items: flex-start; gap: 10px;
      padding: 13px 16px; border-radius: 12px; font-size: 14px; line-height: 1.5;
      box-shadow: 0 8px 28px rgba(0,0,0,.16);
    }
    .toast .icon { margin-top: 2px; }
    .toast.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: var(--green); }
    .toast.error { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); }

    @media (max-width: 900px) {
      .sidebar { transform: translateX(-100%); transition: transform .25s ease; }
      .sidebar.open { transform: none; }
      .main { margin-left: 0; }
      .btn.menu-btn { display: inline-flex; }
    }
    @media (max-width: 600px) {
      .main { padding: 18px 14px 24px; }
      .topbar { margin-bottom: 20px; }
      .topbar h1 { font-size: 20px; }
      .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
      .stat-card { padding: 15px; }
      .stat-card .stat-val { font-size: 20px; }
      .content-card { padding: 18px 14px; border-radius: 16px; }
      .form-row { grid-template-columns: 1fr; gap: 0; }
      .field input, .field select, .field textarea { font-size: 16px; }
      .toast { top: auto; bottom: 16px; right: 16px; left: 16px; }
    }
    @media (max-width: 420px) {
      .stats { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body data-icon-base="../assets/icons.svg">

<!-- Sidebar -->
<aside class="sidebar" id="sidebar" aria-label="Main menu">
  <div class="sidebar-brand">
    <div class="logo"><?= icon('shield') ?></div>
    <h2>E-Voting System</h2>
    <p>Group Admin Portal</p>
  </div>
  <nav class="sidebar-nav">
    <button type="button" class="nav-item active" aria-current="page" onclick="showView('dashView', this)">
      <?= icon('dashboard') ?><span>Dashboard</span>
    </button>
    <button type="button" class="nav-item" onclick="showView('groupView', this)">
      <?= icon('users') ?><span>My Group</span>
    </button>
    <button type="button" class="nav-item" onclick="showView('candidatesView', this)">
      <?= icon('briefcase') ?><span>Candidates</span>
    </button>
    <button type="button" class="nav-item" onclick="showView('resultsView', this)">
      <?= icon('chart') ?><span>Results</span>
    </button>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar"><?= icon('user') ?></div>
      <div>
        <div class="name"><?= e($adminName) ?></div>
        <div class="sub">Group Admin</div>
      </div>
    </div>
    <form action="../api/logout.php" method="POST" style="margin-top:12px;">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline" style="width:100%"><?= icon('logout') ?><span>Logout</span></button>
    </form>
  </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true" onclick="closeSidebar()"></div>

<!-- Main -->
<main class="main">
  <div class="topbar">
    <div class="topbar-left">
      <button type="button" class="btn btn-outline menu-btn" id="menuBtn" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
        <?= icon('menu') ?>
      </button>
      <h1 id="pageTitle">Dashboard</h1>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card">
      <div class="stat-icon"><?= icon('briefcase') ?></div>
      <div class="stat-val" id="statCandidates">—</div>
      <div class="stat-lbl">My Candidates</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon"><?= icon('vote') ?></div>
      <div class="stat-val" id="statVotes">—</div>
      <div class="stat-lbl">Total Votes Received</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon"><?= icon('list') ?></div>
      <div class="stat-val" id="statElections">—</div>
      <div class="stat-lbl">Active Elections</div>
    </div>
  </div>

  <!-- ── Dashboard View ── -->
  <div class="view active" id="dashView">
    <div class="content-card">
      <h2><?= icon('dashboard') ?><span>Quick Overview</span></h2>
      <p class="lead">
        Welcome to your Group Admin dashboard. Use the sidebar to manage your group, add candidates, and view results after an election closes.
      </p>
    </div>
    <div class="content-card">
      <h2><?= icon('chart') ?><span>Election Results</span></h2>
      <div id="quickResults"><p class="muted-text">Loading results…</p></div>
    </div>
  </div>

  <!-- ── Group View ── -->
  <div class="view" id="groupView">
    <div class="content-card">
      <h2><?= icon('users') ?><span>My Group Information</span></h2>
      <form id="groupForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="save_group">
        <div class="form-row">
          <div class="field">
            <label for="gName">Group / Party Name *</label>
            <input type="text" name="name" id="gName" placeholder="e.g. Progressive Alliance" required>
          </div>
          <div class="field">
            <label for="groupSymbol">Party Symbol (Image)</label>
            <input type="file" name="symbol" id="groupSymbol" accept="image/*">
          </div>
        </div>
        <div class="field">
          <label for="gDesc">Description</label>
          <textarea name="description" id="gDesc" rows="3" placeholder="Brief description of your group or party…"></textarea>
        </div>
        <button type="button" class="btn btn-primary" onclick="saveGroup()"><?= icon('save') ?><span>Save Group</span></button>
      </form>
    </div>
  </div>

  <!-- ── Candidates View ── -->
  <div class="view" id="candidatesView">
    <div class="content-card">
      <h2><?= icon('plus') ?><span>Add Candidate</span></h2>
      <form id="candidateForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="add_candidate">
        <div class="form-row">
          <div class="field">
            <label for="candName">Candidate Name *</label>
            <input type="text" id="candName" name="name" placeholder="Full name" required>
          </div>
          <div class="field">
            <label for="electionSelect">Election *</label>
            <select name="election_id" id="electionSelect" required></select>
          </div>
        </div>
        <div class="field">
          <label for="candPhoto">Photo</label>
          <input type="file" name="photo" id="candPhoto" accept="image/*">
        </div>
        <div class="field">
          <label for="candManifesto">Manifesto / Bio</label>
          <textarea name="manifesto" id="candManifesto" rows="3" placeholder="Candidate's key promises or background…"></textarea>
        </div>
        <button type="button" class="btn btn-primary" onclick="addCandidate()"><?= icon('plus') ?><span>Add Candidate</span></button>
      </form>
    </div>

    <div class="content-card">
      <h2><?= icon('briefcase') ?><span>My Candidates</span></h2>
      <div class="table-wrap">
        <table>
          <caption class="sr-only">My candidates</caption>
          <thead><tr><th scope="col">Photo</th><th scope="col">Name</th><th scope="col">Election</th><th scope="col">Votes</th></tr></thead>
          <tbody id="candidatesTable"><tr><td colspan="4" class="muted-text" style="text-align:center;padding:24px">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ── Results View ── -->
  <div class="view" id="resultsView">
    <div class="content-card">
      <h2><?= icon('chart') ?><span>Election Results</span></h2>
      <div style="margin-bottom:20px">
        <label for="resultElectionSelect" style="font-size:13px;font-weight:600;display:block;margin-bottom:8px">Select Election</label>
        <select id="resultElectionSelect" class="results-select" onchange="loadResults(this.value)"></select>
      </div>
      <div id="resultsContainer"><p class="muted-text">Select an election to view results.</p></div>
    </div>
  </div>

</main>

<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

<script src="../assets/ui.js"></script>
<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let myGroup    = null;
let elections  = [];
let myCandidates = [];
let toastTimer = null;

function apiFetch(url, options = {}) {
  const opts = Object.assign({}, options);
  opts.headers = Object.assign({ 'X-CSRF-Token': CSRF_TOKEN }, options.headers || {});
  return fetch(url, opts);
}

function isClosed(e) {
  return Number(e.status) === 2 || new Date(String(e.end_time).replace(' ', 'T')) < new Date();
}

function showToast(message, success) {
  const box = document.getElementById('toast');
  box.className = 'toast ' + (success ? 'success' : 'error');
  box.innerHTML = icon(success ? 'check-circle' : 'alert-circle') + '<span>' + esc(message) + '</span>';
  box.hidden = false;
  if (toastTimer) clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { box.hidden = true; }, 4500);
}

document.addEventListener('DOMContentLoaded', init);

async function init() {
  await Promise.all([loadElections(), loadMyGroup(), loadMyCandidates()]);
  loadQuickResults();
}

async function loadElections() {
  try {
    const res = await fetch('../api/group_actions.php?action=elections');
    const data = await res.json();
    elections = Array.isArray(data) ? data : [];
  } catch (e) {
    elections = [];
  }
  document.getElementById('statElections').textContent = elections.filter(e => e.status == 1).length;

  const upcoming = elections.filter(e => new Date(String(e.start_time).replace(' ', 'T')) > new Date());
  const sel = document.getElementById('electionSelect');
  sel.innerHTML = upcoming.length
    ? upcoming.map(e => `<option value="${Number(e.id)}">${esc(e.title)}</option>`).join('')
    : '<option value="">No upcoming election</option>';

  const resSel = document.getElementById('resultElectionSelect');
  resSel.innerHTML = elections.length
    ? elections.map(e => `<option value="${Number(e.id)}">${esc(e.title)}</option>`).join('')
    : '<option value="">No elections yet</option>';
  if (elections.length) loadResults(elections[0].id);
}

async function loadMyGroup() {
  try {
    const res = await fetch('../api/group_actions.php?action=my_group');
    myGroup = await res.json();
  } catch (e) {
    myGroup = null;
  }
  if (myGroup && myGroup.id) {
    document.getElementById('gName').value = myGroup.name;
    document.getElementById('gDesc').value = myGroup.description || '';
  }
}

async function loadMyCandidates() {
  try {
    const res = await fetch('../api/group_actions.php?action=my_candidates');
    const data = await res.json();
    myCandidates = Array.isArray(data) ? data : [];
  } catch (e) {
    myCandidates = [];
  }

  document.getElementById('statCandidates').textContent = myCandidates.length;
  const hasCounts = myCandidates.some(c => c.vote_count !== null && c.vote_count !== undefined);
  const totalVotes = myCandidates.reduce((s, c) => s + (Number(c.vote_count) || 0), 0);
  document.getElementById('statVotes').textContent = hasCounts ? totalVotes : '—';

  const tbody = document.getElementById('candidatesTable');
  if (!myCandidates.length) {
    tbody.innerHTML = '<tr><td colspan="4" class="muted-text" style="text-align:center;padding:24px">No candidates added yet.</td></tr>';
    return;
  }
  tbody.innerHTML = myCandidates.map(c => `
    <tr>
      <td>${c.photo && c.photo !== 'default.png'
        ? `<img src="../uploads/${esc(encodeURIComponent(c.photo))}" class="candidate-row-photo" alt="">`
        : `<span class="avatar-fallback">${icon('user')}</span>`}</td>
      <td><strong>${esc(c.name)}</strong></td>
      <td><span class="badge badge-blue">${esc(c.election_title || '—')}</span></td>
      <td><strong>${c.vote_count === null || c.vote_count === undefined ? '—' : Number(c.vote_count)}</strong></td>
    </tr>
  `).join('');
}

function resultsMessage(container, text) {
  container.textContent = '';
  const p = document.createElement('p');
  p.className = 'muted-text';
  p.textContent = text;
  container.appendChild(p);
}

async function loadResults(electionId) {
  const container = document.getElementById('resultsContainer');
  const election = elections.find(e => Number(e.id) === Number(electionId));
  if (!election) {
    resultsMessage(container, 'Select an election to view results.');
    return;
  }
  if (!isClosed(election)) {
    resultsMessage(container, 'Results appear after this election closes.');
    return;
  }

  let res, data;
  try {
    res  = await fetch(`../api/group_actions.php?action=results&election_id=${Number(electionId)}`);
    data = await res.json();
  } catch (e) {
    resultsMessage(container, 'Could not load results. Check your connection and try again.');
    return;
  }

  if (!res.ok || !Array.isArray(data)) {
    resultsMessage(container, (data && (data.message || data.error)) || 'Results are not available yet.');
    return;
  }
  if (!data.length) {
    resultsMessage(container, 'No candidates or votes yet.');
    return;
  }

  const total = data.reduce((s, c) => s + Number(c.vote_count), 0);
  container.innerHTML = data.map((c, i) => {
    const pct = total > 0 ? Math.round((Number(c.vote_count) / total) * 100) : 0;
    const rank = i < 3 ? icon('award', 'rank-icon') : '';
    return `
      <div class="result-wrap">
        <div class="result-head">
          <span class="result-name">${rank}<span>${esc(c.name)}</span>${c.group_name ? `<span class="result-meta">· ${esc(c.group_name)}</span>` : ''}</span>
          <span style="color:var(--blue);font-weight:700">${Number(c.vote_count)} votes (${pct}%)</span>
        </div>
        <div class="result-bar"><div class="result-fill" style="width:${pct}%"></div></div>
      </div>`;
  }).join('');
}

async function loadQuickResults() {
  const container = document.getElementById('quickResults');
  if (!elections.length) { resultsMessage(container, 'No elections yet.'); return; }
  const closed = elections.find(e => isClosed(e));
  if (!closed) {
    resultsMessage(container, 'Results appear after an election closes.');
    return;
  }
  let res, data;
  try {
    res  = await fetch(`../api/group_actions.php?action=results&election_id=${Number(closed.id)}`);
    data = await res.json();
  } catch (e) {
    resultsMessage(container, 'Could not load results. Check your connection and try again.');
    return;
  }
  if (!res.ok || !Array.isArray(data)) {
    resultsMessage(container, (data && (data.message || data.error)) || 'Results are not available yet.');
    return;
  }
  const total = data.reduce((s, c) => s + Number(c.vote_count), 0);
  if (!data.length) { resultsMessage(container, 'No data yet.'); return; }
  container.innerHTML = data.slice(0,5).map((c,i) => {
    const pct = total > 0 ? Math.round((Number(c.vote_count) / total) * 100) : 0;
    const rank = i < 3 ? icon('award', 'rank-icon') : '';
    return `<div class="result-wrap">
      <div class="result-head"><span class="result-name">${rank}<span>${esc(c.name)}</span></span><span>${Number(c.vote_count)} votes</span></div>
      <div class="result-bar"><div class="result-fill" style="width:${pct}%"></div></div>
    </div>`;
  }).join('');
}

async function saveGroup() {
  const form = document.getElementById('groupForm');
  const fd   = new FormData(form);
  try {
    const res  = await apiFetch('../api/group_actions.php', { method: 'POST', body: fd });
    const data = await res.json();
    showToast(data.message || (data.success ? 'Group saved.' : 'Could not save group.'), !!data.success);
    if (data.success) loadMyGroup();
  } catch (e) {
    showToast('Could not save group. Check your connection and try again.', false);
  }
}

async function addCandidate() {
  const form = document.getElementById('candidateForm');
  const fd   = new FormData(form);
  if (!fd.get('name') || !fd.get('election_id')) {
    showToast('Name and election are required.', false);
    document.getElementById('candName').focus();
    return;
  }
  try {
    const res  = await apiFetch('../api/group_actions.php', { method: 'POST', body: fd });
    const data = await res.json();
    showToast(data.message || (data.success ? 'Candidate added.' : 'Could not add candidate.'), !!data.success);
    if (data.success) { form.reset(); loadMyCandidates(); loadElections(); }
  } catch (e) {
    showToast('Could not add candidate. Check your connection and try again.', false);
  }
}

function showView(id, el) {
  const titles = { dashView:'Dashboard', groupView:'My Group', candidatesView:'Candidates', resultsView:'Results' };
  document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  document.querySelectorAll('.nav-item').forEach(n => {
    n.classList.remove('active');
    n.removeAttribute('aria-current');
  });
  if (el) {
    el.classList.add('active');
    el.setAttribute('aria-current', 'page');
  }
  document.getElementById('pageTitle').textContent = titles[id] || '';
  closeSidebar();
}

function toggleSidebar(force) {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const menuBtn = document.getElementById('menuBtn');
  const open = typeof force === 'boolean' ? force : !sidebar.classList.contains('open');
  sidebar.classList.toggle('open', open);
  overlay.classList.toggle('show', open);
  menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  menuBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
  if (open) {
    const first = sidebar.querySelector('.nav-item');
    if (first) first.focus();
  }
}

function closeSidebar() {
  const sidebar = document.getElementById('sidebar');
  if (!sidebar.classList.contains('open')) return;
  const menuBtn = document.getElementById('menuBtn');
  sidebar.classList.remove('open');
  document.getElementById('sidebarOverlay').classList.remove('show');
  menuBtn.setAttribute('aria-expanded', 'false');
  menuBtn.setAttribute('aria-label', 'Open menu');
}

document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') closeSidebar();
});

function esc(s) {
  return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
</script>
</body>
</html>
