<?php
require_once __DIR__ . '/../src/bootstrap.php';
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
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f0f2f8; --card: #fff;
      --blue: #1a56db; --blue2: #1e40af; --blue-light: rgba(26,86,219,.07);
      --green: #059669; --green-light: rgba(5,150,105,.09);
      --red: #dc2626; --amber: #d97706;
      --muted: #6b7280; --border: #e5e7eb; --radius: 14px;
      --sidebar: 260px;
    }
    body { font-family: 'Outfit', sans-serif; background: var(--paper); color: var(--ink); display: flex; min-height: 100vh; }

    /* Sidebar */
    .sidebar {
      width: var(--sidebar); background: linear-gradient(175deg, #1a3260 0%, #0d1f42 100%);
      display: flex; flex-direction: column; padding: 28px 0;
      position: fixed; top: 0; bottom: 0; z-index: 100;
    }
    .sidebar-brand { padding: 0 24px 28px; border-bottom: 1px solid rgba(255,255,255,.08); }
    .sidebar-brand .logo { font-size: 28px; }
    .sidebar-brand h2 { color: #fff; font-size: 16px; font-weight: 700; margin-top: 8px; }
    .sidebar-brand p  { color: rgba(255,255,255,.4); font-size: 12px; }
    .sidebar-nav { padding: 20px 12px; flex: 1; }
    .nav-item {
      display: flex; align-items: center; gap: 12px;
      padding: 11px 16px; border-radius: 10px; cursor: pointer;
      color: rgba(255,255,255,.6); font-size: 14px; font-weight: 500;
      transition: all .2s; margin-bottom: 4px;
    }
    .nav-item:hover  { background: rgba(255,255,255,.07); color: #fff; }
    .nav-item.active { background: rgba(26,86,219,.5); color: #fff; }
    .nav-item .icon  { width: 20px; text-align: center; font-size: 16px; }
    .sidebar-footer {
      padding: 16px 12px; border-top: 1px solid rgba(255,255,255,.08);
    }
    .sidebar-user { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: rgba(255,255,255,.06); border-radius: 10px; }
    .sidebar-avatar { width: 38px; height: 38px; border-radius: 50%; background: rgba(255,255,255,.15); display: flex; align-items: center; justify-content: center; font-size: 18px; }

    /* Main */
    .main { margin-left: var(--sidebar); flex: 1; padding: 32px; }
    .topbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px; }
    .topbar h1 { font-size: 22px; font-weight: 700; }

    .btn { padding: 9px 18px; border-radius: 10px; font-family: inherit; font-size: 14px; font-weight: 600; cursor: pointer; border: none; transition: all .2s; }
    .btn-primary { background: var(--blue); color: #fff; }
    .btn-primary:hover { background: var(--blue2); }
    .btn-outline { background: #fff; border: 1.5px solid var(--border); color: var(--ink); }
    .btn-outline:hover { border-color: var(--blue); color: var(--blue); }
    .btn-sm { padding: 6px 14px; font-size: 13px; }

    /* Stats */
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px,1fr)); gap: 16px; margin-bottom: 28px; }
    .stat-card { background: var(--card); border-radius: var(--radius); padding: 20px; border: 1px solid var(--border); }
    .stat-card .stat-icon { font-size: 28px; margin-bottom: 8px; }
    .stat-card .stat-val  { font-size: 24px; font-weight: 700; }
    .stat-card .stat-lbl  { font-size: 12px; color: var(--muted); margin-top: 2px; }

    /* Views */
    .view { display: none; }
    .view.active { display: block; }

    /* Cards */
    .content-card { background: var(--card); border-radius: 20px; border: 1px solid var(--border); padding: 28px; margin-bottom: 24px; }
    .content-card h2 { font-size: 17px; font-weight: 700; margin-bottom: 20px; }

    /* Form */
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .field { margin-bottom: 16px; }
    .field label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    .field input, .field select, .field textarea {
      width: 100%; padding: 11px 14px; border: 1.5px solid var(--border);
      border-radius: 12px; font-family: inherit; font-size: 14px; color: var(--ink);
      outline: none; transition: border-color .2s, box-shadow .2s;
    }
    .field input:focus, .field select:focus, .field textarea:focus {
      border-color: var(--blue); box-shadow: 0 0 0 3px rgba(26,86,219,.1);
    }

    /* Table */
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 12px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; padding: 0 16px 12px; }
    td { padding: 12px 16px; border-top: 1px solid var(--border); font-size: 14px; }
    tr:hover td { background: var(--blue-light); }
    .candidate-row-photo { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; background: #e5e7eb; }

    /* Result bars */
    .result-wrap { margin-bottom: 14px; }
    .result-head { display: flex; justify-content: space-between; font-size: 14px; font-weight: 500; margin-bottom: 6px; }
    .result-bar  { height: 8px; background: #e5e7eb; border-radius: 8px; overflow: hidden; }
    .result-fill { height: 100%; background: linear-gradient(90deg, var(--blue), #60a5fa); border-radius: 8px; transition: width 1.2s ease; }

    .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
    .badge-blue  { background: var(--blue-light); color: var(--blue); }
    .badge-green { background: var(--green-light); color: var(--green); }
    .badge-amber { background: #fffbeb; color: var(--amber); }
  </style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="logo">🏛️</div>
    <h2>E-Voting System</h2>
    <p>Group Admin Portal</p>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-item active" onclick="showView('dashView', this)">
      <span class="icon">📊</span> Dashboard
    </div>
    <div class="nav-item" onclick="showView('groupView', this)">
      <span class="icon">👥</span> My Group
    </div>
    <div class="nav-item" onclick="showView('candidatesView', this)">
      <span class="icon">🧑‍💼</span> Candidates
    </div>
    <div class="nav-item" onclick="showView('resultsView', this)">
      <span class="icon">📈</span> Results
    </div>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar">👤</div>
      <div>
        <div style="color:#fff;font-size:13px;font-weight:600"><?= e($adminName) ?></div>
        <div style="color:rgba(255,255,255,.4);font-size:11px">Group Admin</div>
      </div>
    </div>
    <form action="../api/logout.php" method="POST" style="margin-top:12px;">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline" style="width:100%">↩ Logout</button>
    </form>
  </div>
</aside>

<!-- Main -->
<main class="main">
  <div class="topbar">
    <h1 id="pageTitle">Dashboard</h1>
  </div>

  <!-- Stats -->
  <div class="stats">
    <div class="stat-card">
      <div class="stat-icon">🧑‍💼</div>
      <div class="stat-val" id="statCandidates">—</div>
      <div class="stat-lbl">My Candidates</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">🗳️</div>
      <div class="stat-val" id="statVotes">—</div>
      <div class="stat-lbl">Total Votes Received</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">📋</div>
      <div class="stat-val" id="statElections">—</div>
      <div class="stat-lbl">Active Elections</div>
    </div>
  </div>

  <!-- ── Dashboard View ── -->
  <div class="view active" id="dashView">
    <div class="content-card">
      <h2>📊 Quick Overview</h2>
      <p style="color:var(--muted);font-size:14px;line-height:1.7">
        Welcome to your Group Admin dashboard. Use the sidebar to manage your group, register candidates, and track live election results.
      </p>
    </div>
    <div class="content-card">
      <h2>📈 Live Results Preview</h2>
      <div id="quickResults"><p style="color:var(--muted);font-size:14px">Loading results…</p></div>
    </div>
  </div>

  <!-- ── Group View ── -->
  <div class="view" id="groupView">
    <div class="content-card">
      <h2>👥 My Group Information</h2>
      <form id="groupForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="save_group">
        <div class="form-row">
          <div class="field">
            <label>Group / Party Name *</label>
            <input type="text" name="name" id="gName" placeholder="e.g. Progressive Alliance" required>
          </div>
          <div class="field">
            <label>Party Symbol (Image)</label>
            <input type="file" name="symbol" accept="image/*">
          </div>
        </div>
        <div class="field">
          <label>Description</label>
          <textarea name="description" id="gDesc" rows="3" placeholder="Brief description of your group or party…"></textarea>
        </div>
        <button type="button" class="btn btn-primary" onclick="saveGroup()">💾 Save Group</button>
      </form>
    </div>
  </div>

  <!-- ── Candidates View ── -->
  <div class="view" id="candidatesView">
    <div class="content-card">
      <h2>➕ Add Candidate</h2>
      <form id="candidateForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="add_candidate">
        <div class="form-row">
          <div class="field">
            <label>Candidate Name *</label>
            <input type="text" name="name" placeholder="Full name" required>
          </div>
          <div class="field">
            <label>Election *</label>
            <select name="election_id" id="electionSelect" required></select>
          </div>
        </div>
        <div class="field">
          <label>Photo</label>
          <input type="file" name="photo" accept="image/*">
        </div>
        <div class="field">
          <label>Manifesto / Bio</label>
          <textarea name="manifesto" rows="3" placeholder="Candidate's key promises or background…"></textarea>
        </div>
        <button type="button" class="btn btn-primary" onclick="addCandidate()">➕ Add Candidate</button>
      </form>
    </div>

    <div class="content-card">
      <h2>🧑‍💼 My Candidates</h2>
      <table>
        <thead><tr><th>Photo</th><th>Name</th><th>Election</th><th>Votes</th></tr></thead>
        <tbody id="candidatesTable"><tr><td colspan="4" style="color:var(--muted);text-align:center;padding:24px">Loading…</td></tr></tbody>
      </table>
    </div>
  </div>

  <!-- ── Results View ── -->
  <div class="view" id="resultsView">
    <div class="content-card">
      <h2>📈 Election Results</h2>
      <div style="margin-bottom:20px">
        <label style="font-size:13px;font-weight:600;display:block;margin-bottom:8px">Select Election</label>
        <select id="resultElectionSelect" onchange="loadResults(this.value)" style="padding:10px 14px;border-radius:10px;border:1.5px solid var(--border);font-family:inherit;font-size:14px;outline:none"></select>
      </div>
      <div id="resultsContainer"><p style="color:var(--muted);font-size:14px">Select an election to view results.</p></div>
    </div>
  </div>

</main>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let myGroup    = null;
let elections  = [];
let myCandidates = [];

function apiFetch(url, options = {}) {
  const opts = Object.assign({}, options);
  opts.headers = Object.assign({ 'X-CSRF-Token': CSRF_TOKEN }, options.headers || {});
  return fetch(url, opts);
}

function isClosed(e) {
  return Number(e.status) === 2 || new Date(String(e.end_time).replace(' ', 'T')) < new Date();
}

document.addEventListener('DOMContentLoaded', init);

async function init() {
  await Promise.all([loadElections(), loadMyGroup(), loadMyCandidates()]);
  loadQuickResults();
}

async function loadElections() {
  const res = await fetch('../api/group_actions.php?action=elections');
  elections  = await res.json();
  document.getElementById('statElections').textContent = elections.filter(e => e.status == 1).length;

  const upcoming = elections.filter(e => new Date(String(e.start_time).replace(' ', 'T')) > new Date());
  const sel = document.getElementById('electionSelect');
  sel.innerHTML = upcoming.length
    ? upcoming.map(e => `<option value="${Number(e.id)}">${esc(e.title)}</option>`).join('')
    : '<option value="">No upcoming election</option>';

  const resSel = document.getElementById('resultElectionSelect');
  resSel.innerHTML = elections.map(e => `<option value="${Number(e.id)}">${esc(e.title)}</option>`).join('');
  if (elections.length) loadResults(elections[0].id);
}

async function loadMyGroup() {
  const res = await fetch('../api/group_actions.php?action=my_group');
  myGroup   = await res.json();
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
  const totalVotes = myCandidates.reduce((s, c) => s + (c.vote_count || 0), 0);
  document.getElementById('statVotes').textContent = totalVotes;

  const tbody = document.getElementById('candidatesTable');
  if (!myCandidates.length) {
    tbody.innerHTML = '<tr><td colspan="4" style="color:var(--muted);text-align:center;padding:24px">No candidates added yet.</td></tr>';
    return;
  }
  tbody.innerHTML = myCandidates.map(c => `
    <tr>
      <td>${c.photo && c.photo !== 'default.png'
        ? `<img src="../uploads/${esc(encodeURIComponent(c.photo))}" class="candidate-row-photo" alt="">`
        : '<span style="font-size:22px">👤</span>'}</td>
      <td><strong>${esc(c.name)}</strong></td>
      <td><span class="badge badge-blue">${esc(c.election_title || '—')}</span></td>
      <td><strong>${c.vote_count === null || c.vote_count === undefined ? '—' : Number(c.vote_count)}</strong></td>
    </tr>
  `).join('');
}

function resultsMessage(container, text) {
  container.textContent = '';
  const p = document.createElement('p');
  p.style.color = 'var(--muted)';
  p.style.fontSize = '14px';
  p.textContent = text;
  container.appendChild(p);
}

async function loadResults(electionId) {
  const container = document.getElementById('resultsContainer');
  let res, data;
  try {
    res  = await fetch(`../api/group_actions.php?action=results&election_id=${Number(electionId)}`);
    data = await res.json();
  } catch (e) {
    resultsMessage(container, 'Could not load results.');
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
    const medal = i === 0 ? '🥇' : i === 1 ? '🥈' : i === 2 ? '🥉' : '';
    return `
      <div class="result-wrap">
        <div class="result-head">
          <span>${medal} ${esc(c.name)} <span style="font-size:12px;color:var(--muted);font-weight:400">${c.group_name ? '· ' + esc(c.group_name) : ''}</span></span>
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
    resultsMessage(container, 'Results will be available after an election closes.');
    return;
  }
  let res, data;
  try {
    res  = await fetch(`../api/group_actions.php?action=results&election_id=${Number(closed.id)}`);
    data = await res.json();
  } catch (e) {
    resultsMessage(container, 'Could not load results.');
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
    const medal = ['🥇','🥈','🥉'][i] || '';
    return `<div class="result-wrap">
      <div class="result-head"><span>${medal} ${esc(c.name)}</span><span>${Number(c.vote_count)} votes</span></div>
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
    alert(data.success ? '✅ ' + data.message : '❌ ' + (data.message || 'Failed'));
    if (data.success) loadMyGroup();
  } catch (e) {
    alert('❌ Could not save group.');
  }
}

async function addCandidate() {
  const form = document.getElementById('candidateForm');
  const fd   = new FormData(form);
  if (!fd.get('name') || !fd.get('election_id')) { alert('⚠️ Name and election are required.'); return; }
  try {
    const res  = await apiFetch('../api/group_actions.php', { method: 'POST', body: fd });
    const data = await res.json();
    alert(data.success ? '✅ ' + data.message : '❌ ' + (data.message || 'Failed'));
    if (data.success) { form.reset(); loadMyCandidates(); }
  } catch (e) {
    alert('❌ Could not add candidate.');
  }
}

function showView(id, el) {
  const titles = { dashView:'Dashboard', groupView:'My Group', candidatesView:'Candidates', resultsView:'Results' };
  document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  if (el) el.classList.add('active');
  document.getElementById('pageTitle').textContent = titles[id] || '';
}

function esc(s) {
  return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
</script>
</body>
</html>
