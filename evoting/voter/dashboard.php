<?php
require_once __DIR__ . '/../src/bootstrap.php';
$user = require_login(1, false, '../index.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Voter Dashboard — E-Voting</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f0f2f8; --card: #fff;
      --blue: #1a56db; --blue2: #1e40af; --blue-light: rgba(26,86,219,.08);
      --green: #059669; --green-light: rgba(5,150,105,.1);
      --red: #dc2626; --red-light: rgba(220,38,38,.08);
      --amber: #d97706;
      --muted: #6b7280; --border: #e5e7eb; --radius: 14px;
      --sidebar: 260px;
    }
    body { font-family: 'Outfit', sans-serif; background: var(--paper); color: var(--ink); display: flex; min-height: 100vh; }

    /* ── Sidebar ─────────────────────────────── */
    .sidebar {
      width: var(--sidebar); flex-shrink: 0;
      background: linear-gradient(175deg, #0d1f42 0%, #1a3a6b 100%);
      display: flex; flex-direction: column;
      padding: 28px 0;
      position: fixed; top: 0; bottom: 0; left: 0;
      z-index: 100;
    }
    .sidebar-brand {
      padding: 0 24px 28px;
      border-bottom: 1px solid rgba(255,255,255,.08);
    }
    .sidebar-brand .logo { font-size: 28px; }
    .sidebar-brand h2 { color: #fff; font-size: 16px; font-weight: 700; margin-top: 8px; }
    .sidebar-brand p  { color: rgba(255,255,255,.45); font-size: 12px; }

    .sidebar-nav { padding: 20px 12px; flex: 1; }
    .nav-item {
      display: flex; align-items: center; gap: 12px;
      padding: 11px 16px;
      border-radius: 10px;
      cursor: pointer;
      color: rgba(255,255,255,.6);
      font-size: 14px; font-weight: 500;
      transition: all .2s;
      margin-bottom: 4px;
    }
    .nav-item:hover  { background: rgba(255,255,255,.07); color: #fff; }
    .nav-item.active { background: rgba(26,86,219,.55); color: #fff; }
    .nav-item .icon  { width: 20px; text-align: center; font-size: 16px; }

    .sidebar-footer {
      padding: 16px 12px;
      border-top: 1px solid rgba(255,255,255,.08);
    }
    .sidebar-user {
      display: flex; align-items: center; gap: 12px;
      padding: 10px 12px; border-radius: 10px;
      background: rgba(255,255,255,.06);
    }
    .sidebar-avatar {
      width: 38px; height: 38px; border-radius: 50%;
      background: rgba(255,255,255,.15);
      display: flex; align-items: center; justify-content: center;
      font-size: 18px; overflow: hidden; flex-shrink: 0;
    }
    .sidebar-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .sidebar-user-info .name { color: #fff; font-size: 13px; font-weight: 600; }
    .sidebar-user-info .sub  { color: rgba(255,255,255,.4); font-size: 11px; }

    /* ── Main ─────────────────────────────────── */
    .main { margin-left: var(--sidebar); flex: 1; padding: 32px; min-height: 100vh; }

    .topbar {
      display: flex; align-items: center; justify-content: space-between;
      margin-bottom: 32px;
    }
    .topbar h1 { font-size: 22px; font-weight: 700; }
    .btn { padding: 9px 18px; border-radius: 10px; font-family: inherit; font-size: 14px; font-weight: 600; cursor: pointer; border: none; transition: all .2s; }
    .btn-outline { background: #fff; border: 1.5px solid var(--border); color: var(--ink); }
    .btn-outline:hover { border-color: var(--blue); color: var(--blue); }
    .btn-primary { background: var(--blue); color: #fff; }
    .btn-primary:hover { background: var(--blue2); }
    .btn-red { background: var(--red); color: #fff; }
    .btn-green { background: var(--green); color: #fff; }

    /* ── Stats Row ────────────────────────────── */
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px,1fr)); gap: 16px; margin-bottom: 28px; }
    .stat-card { background: var(--card); border-radius: var(--radius); padding: 20px; border: 1px solid var(--border); }
    .stat-card .stat-icon { font-size: 28px; margin-bottom: 10px; }
    .stat-card .stat-val  { font-size: 24px; font-weight: 700; }
    .stat-card .stat-lbl  { font-size: 12px; color: var(--muted); margin-top: 2px; }

    /* ── Tab Views ────────────────────────────── */
    .view { display: none; }
    .view.active { display: block; }

    /* ── Fingerprint Registration Card ───────── */
    .fp-card {
      background: var(--card);
      border-radius: 20px;
      border: 2px solid var(--border);
      padding: 32px;
      max-width: 520px;
      text-align: center;
    }
    .fp-card.registered { border-color: var(--green); background: var(--green-light); }
    .fp-icon { font-size: 72px; margin-bottom: 16px; display: block; }
    .fp-card h3 { font-size: 20px; font-weight: 700; }
    .fp-card p  { color: var(--muted); font-size: 14px; margin: 10px 0 24px; line-height: 1.6; }

    /* ── Candidates ───────────────────────────── */
    .section-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
    .section-head h2 { font-size: 18px; font-weight: 700; }

    .election-tabs {
      display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 24px;
    }
    .etab {
      padding: 7px 16px; border-radius: 20px;
      border: 1.5px solid var(--border); background: #fff;
      font-family: inherit; font-size: 13px; font-weight: 500;
      cursor: pointer; transition: all .2s; color: var(--muted);
    }
    .etab.active { border-color: var(--blue); background: var(--blue-light); color: var(--blue); }

    .candidates-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
      gap: 20px;
    }
    .candidate-card {
      background: var(--card);
      border: 2px solid var(--border);
      border-radius: 18px;
      padding: 24px 20px;
      text-align: center;
      cursor: pointer;
      transition: all .2s;
      position: relative;
    }
    .candidate-card:hover { border-color: var(--blue); transform: translateY(-2px); box-shadow: 0 8px 24px rgba(26,86,219,.1); }
    .candidate-card.selected { border-color: var(--blue); background: var(--blue-light); }
    .candidate-card .check {
      position: absolute; top: 14px; right: 14px;
      width: 24px; height: 24px; border-radius: 50%;
      background: var(--blue); color: #fff;
      display: none; align-items: center; justify-content: center;
      font-size: 13px;
    }
    .candidate-card.selected .check { display: flex; }
    .candidate-photo {
      width: 80px; height: 80px; border-radius: 50%;
      object-fit: cover; margin: 0 auto 12px;
      background: #e5e7eb;
      display: flex; align-items: center; justify-content: center;
      font-size: 32px;
    }
    .candidate-photo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
    .candidate-name  { font-size: 16px; font-weight: 700; }
    .candidate-group { font-size: 12px; color: var(--muted); margin-top: 4px; }
    .candidate-manifesto {
      font-size: 12px; color: var(--muted);
      margin-top: 8px; line-height: 1.5;
      display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }

    /* ── Vote Button area ─────────────────────── */
    .vote-action {
      position: sticky; bottom: 24px;
      background: rgba(255,255,255,.9);
      backdrop-filter: blur(12px);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 16px 24px;
      display: flex; align-items: center; justify-content: space-between;
      margin-top: 24px; gap: 16px;
      box-shadow: 0 4px 24px rgba(0,0,0,.08);
    }
    .vote-action .selected-info { font-size: 14px; }
    .vote-action .selected-info strong { display: block; font-size: 16px; }

    /* ── Modal ────────────────────────────────── */
    .modal-overlay {
      position: fixed; inset: 0;
      background: rgba(0,0,0,.45);
      backdrop-filter: blur(4px);
      z-index: 500;
      display: none; align-items: center; justify-content: center;
    }
    .modal-overlay.open { display: flex; }
    .modal {
      background: #fff;
      border-radius: 24px;
      padding: 40px;
      max-width: 420px; width: 90%;
      text-align: center;
      animation: popIn .3s ease;
    }
    @keyframes popIn {
      from { transform: scale(.9); opacity: 0; }
      to   { transform: scale(1);  opacity: 1; }
    }
    .modal-icon { font-size: 56px; margin-bottom: 16px; display: block; }
    .modal h3 { font-size: 22px; font-weight: 700; }
    .modal p  { color: var(--muted); font-size: 14px; margin: 10px 0 24px; line-height: 1.6; }
    .modal-actions { display: flex; gap: 12px; }
    .modal-actions .btn { flex: 1; }

    .spinner {
      width: 40px; height: 40px;
      border: 4px solid #e5e7eb;
      border-top-color: var(--blue);
      border-radius: 50%;
      animation: spin 1s linear infinite;
      margin: 0 auto 16px;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ── Profile view ─────────────────────────── */
    .profile-wrap { display: grid; grid-template-columns: 280px 1fr; gap: 24px; }
    .profile-photo-card {
      background: var(--card); border-radius: 20px; padding: 32px 24px;
      border: 1px solid var(--border); text-align: center;
    }
    .big-avatar {
      width: 100px; height: 100px; border-radius: 50%;
      margin: 0 auto 16px; overflow: hidden;
      background: #e5e7eb;
      display: flex; align-items: center; justify-content: center; font-size: 40px;
    }
    .big-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .badge {
      display: inline-block; padding: 4px 12px;
      border-radius: 20px; font-size: 12px; font-weight: 600;
      background: var(--green-light); color: var(--green);
      margin-top: 8px;
    }
    .badge.pending { background: #fffbeb; color: var(--amber); }
    .info-card { background: var(--card); border-radius: 20px; padding: 28px; border: 1px solid var(--border); }
    .info-row { display: flex; align-items: flex-start; gap: 16px; padding: 14px 0; border-bottom: 1px solid var(--border); }
    .info-row:last-child { border-bottom: none; }
    .info-row .lbl { font-size: 13px; color: var(--muted); min-width: 120px; }
    .info-row .val { font-size: 14px; font-weight: 500; }

    /* Results */
    .result-bar-wrap { margin-bottom: 16px; }
    .result-name { display: flex; justify-content: space-between; font-size: 14px; font-weight: 500; margin-bottom: 6px; }
    .result-bar { height: 10px; background: #e5e7eb; border-radius: 10px; overflow: hidden; }
    .result-fill { height: 100%; background: linear-gradient(90deg, var(--blue), #60a5fa); border-radius: 10px; transition: width 1s ease; }

    @media (max-width: 900px) {
      .sidebar { transform: translateX(-100%); transition: transform .3s; }
      .sidebar.open { transform: none; }
      .main { margin-left: 0; }
      .profile-wrap { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<!-- ── Sidebar ── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="logo">🗳️</div>
    <h2>E-Voting System</h2>
    <p>Voter Portal</p>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-item active" onclick="showView('voteView', this)">
      <span class="icon">🗳️</span> Cast Vote
    </div>
    <div class="nav-item" onclick="showView('fingerprintView', this)">
      <span class="icon">🔑</span> Fingerprint Setup
    </div>
    <div class="nav-item" onclick="showView('profileView', this)">
      <span class="icon">👤</span> My Profile
    </div>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar" id="sideAvatar">👤</div>
      <div class="sidebar-user-info">
        <div class="name" id="sideName">Loading…</div>
        <div class="sub">Voter</div>
      </div>
    </div>
    <form action="../api/logout.php" method="POST" style="margin-top:12px;">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline" style="width:100%;margin-top:4px">↩ Logout</button>
    </form>
  </div>
</aside>

<!-- ── Main ── -->
<main class="main">

  <div class="topbar">
    <h1 id="pageTitle">Cast Your Vote</h1>
    <div style="display:flex;gap:10px">
      <button class="btn btn-outline" id="refreshBtn" onclick="loadData()">↻ Refresh</button>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats" id="statsRow">
    <div class="stat-card">
      <div class="stat-icon">🗳️</div>
      <div class="stat-val" id="statVoted">—</div>
      <div class="stat-lbl">Voting Status</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">🔑</div>
      <div class="stat-val" id="statFP">—</div>
      <div class="stat-lbl">Fingerprint</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon">📋</div>
      <div class="stat-val" id="statElections">—</div>
      <div class="stat-lbl">Active Elections</div>
    </div>
  </div>

  <!-- ── VOTE VIEW ── -->
  <div class="view active" id="voteView">

    <div id="voteSection">
      <div id="noElection" style="display:none">
        <div class="fp-card">
          <span class="fp-icon">📭</span>
          <h3>No Active Elections</h3>
          <p>There are no elections currently open for voting. Check back later.</p>
        </div>
      </div>

      <div id="electionList">
        <div class="election-tabs" id="electionTabs"></div>

        <div id="alreadyVoted" style="display:none">
          <div class="fp-card registered">
            <span class="fp-icon">✅</span>
            <h3>You have already voted in this election!</h3>
            <p>Your vote has been recorded securely. Results will be displayed once the election closes.</p>
          </div>
        </div>

        <div class="section-head">
          <h2>Select Your Candidate</h2>
          <span id="electionTitle" style="font-size:14px;color:var(--muted)"></span>
        </div>
        <div class="candidates-grid" id="candidatesGrid"></div>

        <div class="vote-action" id="voteAction" style="display:none">
          <div class="selected-info">
            <span style="font-size:12px;color:var(--muted)">Selected candidate</span>
            <strong id="selectedName">—</strong>
          </div>
          <button class="btn btn-primary" onclick="initiateVote()" style="padding:12px 28px;font-size:15px">
            🔑 Vote with Fingerprint
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- ── FINGERPRINT VIEW ── -->
  <div class="view" id="fingerprintView">
    <div class="fp-card" id="fpCard">
      <span class="fp-icon" id="fpIcon">☝️</span>
      <h3 id="fpTitle">Register Your Fingerprint</h3>
      <p id="fpDesc">Register your biometric fingerprint to enable secure voting. You must register before you can cast a vote.</p>
      <button class="btn btn-primary" id="fpBtn" onclick="registerFingerprint()" style="padding:12px 28px;font-size:15px">
        🔑 Register Fingerprint
      </button>
      <button class="btn btn-outline" id="fpRemoveBtn" onclick="removeFingerprint()" style="padding:12px 28px;font-size:15px;margin-top:10px;display:none">
        🗑 Remove Fingerprint
      </button>
    </div>
  </div>

  <!-- ── PROFILE VIEW ── -->
  <div class="view" id="profileView">
    <div class="profile-wrap">
      <div class="profile-photo-card">
        <div class="big-avatar" id="profileAvatar">👤</div>
        <h3 id="profileName">Loading…</h3>
        <div class="badge" id="profileBadge">Active</div>
        <p style="margin-top:12px;font-size:13px;color:var(--muted)">Voter Account</p>
      </div>
      <div class="info-card">
        <h3 style="margin-bottom:16px;font-size:17px">Account Information</h3>
        <div class="info-row"><span class="lbl">Full Name</span><span class="val" id="infoName">—</span></div>
        <div class="info-row"><span class="lbl">Mobile</span><span class="val" id="infoMobile">—</span></div>
        <div class="info-row"><span class="lbl">Address</span><span class="val" id="infoAddress">—</span></div>
        <div class="info-row"><span class="lbl">Account Status</span><span class="val" id="infoStatus">—</span></div>
        <div class="info-row"><span class="lbl">Voted</span><span class="val" id="infoVoted">—</span></div>
        <div class="info-row"><span class="lbl">Fingerprint</span><span class="val" id="infoFP">—</span></div>
      </div>
    </div>
  </div>

</main>

<!-- ── Fingerprint Auth Modal ── -->
<div class="modal-overlay" id="fpModal">
  <div class="modal">
    <span class="modal-icon" id="modalIcon">☝️</span>
    <h3 id="modalTitle">Verify Your Fingerprint</h3>
    <p id="modalDesc">Place your finger on the sensor to authenticate and cast your vote securely.</p>
    <div id="modalSpinner" style="display:none"><div class="spinner"></div></div>
    <div class="modal-actions" id="modalActions">
      <button class="btn btn-outline" onclick="closeModal()">Cancel</button>
      <button class="btn btn-primary" id="modalConfirmBtn" onclick="authenticateAndVote()">Scan Fingerprint</button>
    </div>
  </div>
</div>

<script>
// ── State ──────────────────────────────────────
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let userData        = null;
let elections       = [];
let currentElection = null;
let candidates      = [];
let selectedCandidate = null;

function apiFetch(url, options = {}) {
  const opts = Object.assign({}, options);
  opts.headers = Object.assign({ 'X-CSRF-Token': CSRF_TOKEN }, options.headers || {});
  return fetch(url, opts);
}

// ── Boot ───────────────────────────────────────
document.addEventListener('DOMContentLoaded', loadData);

async function loadData() {
  try {
    const res  = await fetch('../api/voter_info.php');
    const data = await res.json();
    userData   = data.user;
    elections  = data.elections || [];

    updateSidebar();
    updateStats();
    updateProfile();
    updateFPCard();

    if (elections.length === 0) {
      document.getElementById('noElection').style.display  = 'block';
      document.getElementById('electionList').style.display= 'none';
    } else {
      document.getElementById('noElection').style.display  = 'none';
      document.getElementById('electionList').style.display= 'block';
      renderElectionTabs();
      loadCandidates(elections[0].id);
    }
  } catch(e) {
    console.error(e);
  }
}

function setAvatar(id, photo) {
  const el = document.getElementById(id);
  el.textContent = '';
  if (photo && photo !== 'default.png') {
    const img = document.createElement('img');
    img.src = '../uploads/' + encodeURIComponent(photo);
    img.alt = '';
    el.appendChild(img);
  } else {
    el.textContent = '👤';
  }
}

function updateSidebar() {
  document.getElementById('sideName').textContent = userData.name;
  setAvatar('sideAvatar', userData.photo);
}

function updateStats() {
  const votedCount = elections.filter(e => e.has_voted == 1).length;
  document.getElementById('statVoted').textContent    = votedCount > 0 ? '✅ ' + votedCount + ' / ' + elections.length : '⏳ Pending';
  document.getElementById('statFP').textContent       = userData.has_fingerprint ? '✅ Ready'   : '❌ Not Set';
  document.getElementById('statElections').textContent = elections.length;
}

function updateProfile() {
  const u = userData;
  document.getElementById('profileName').textContent  = u.name;
  document.getElementById('infoName').textContent     = u.name;
  document.getElementById('infoMobile').textContent   = u.mobile;
  document.getElementById('infoAddress').textContent  = u.address || '—';
  const votedCount = elections.filter(e => e.has_voted == 1).length;
  document.getElementById('infoVoted').textContent    = votedCount > 0 ? '✅ Yes (' + votedCount + ' of ' + elections.length + ')' : '❌ Not yet';
  document.getElementById('infoFP').textContent       = u.has_fingerprint ? '✅ Registered' : '❌ Not registered';

  const statusMap = {0: 'Pending Approval', 1: 'Approved', 2: 'Rejected'};
  document.getElementById('infoStatus').textContent = statusMap[u.status] || '—';
  document.getElementById('profileBadge').textContent = statusMap[u.status] || '—';
  document.getElementById('profileBadge').className = 'badge' + (u.status == 0 ? ' pending' : '');

  setAvatar('profileAvatar', u.photo);
}

function updateFPCard() {
  const card = document.getElementById('fpCard');
  const icon = document.getElementById('fpIcon');
  const title= document.getElementById('fpTitle');
  const desc = document.getElementById('fpDesc');
  const btn  = document.getElementById('fpBtn');

  if (userData.has_fingerprint) {
    card.classList.add('registered');
    icon.textContent  = '✅';
    title.textContent = 'Fingerprint Registered!';
    desc.textContent  = 'Your biometric fingerprint is registered. You can now cast your vote securely.';
    btn.textContent   = '🔄 Re-register Fingerprint';
    document.getElementById('fpRemoveBtn').style.display = 'block';
  } else {
    card.classList.remove('registered');
    document.getElementById('fpRemoveBtn').style.display = 'none';
  }
}

// ── Election Tabs ──────────────────────────────
function renderElectionTabs() {
  const tabs = document.getElementById('electionTabs');
  tabs.innerHTML = elections.map((e, i) =>
    `<button class="etab ${i===0?'active':''}" onclick="switchElection(${Number(e.id)}, this)">${escHtml(e.title)}</button>`
  ).join('');
}

function switchElection(id, el) {
  document.querySelectorAll('.etab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
  loadCandidates(id);
}

async function loadCandidates(electionId) {
  currentElection = elections.find(e => e.id == electionId);
  document.getElementById('electionTitle').textContent = currentElection?.title || '';

  selectedCandidate = null;
  document.getElementById('voteAction').style.display = 'none';

  const grid = document.getElementById('candidatesGrid');
  const voted = currentElection && currentElection.has_voted == 1;

  document.getElementById('alreadyVoted').style.display = voted ? 'block' : 'none';
  document.querySelector('#voteSection .section-head').style.display = voted ? 'none' : 'flex';
  grid.style.display = voted ? 'none' : 'grid';
  if (voted) {
    grid.innerHTML = '';
    return;
  }

  const res  = await fetch(`../api/get_candidates.php?election_id=${electionId}`);
  const data = await res.json();
  candidates = Array.isArray(data) ? data : [];

  if (!candidates.length) {
    grid.innerHTML = '<p style="color:var(--muted);font-size:14px">No candidates registered for this election yet.</p>';
    return;
  }

  grid.innerHTML = candidates.map(c => `
    <div class="candidate-card" id="card_${Number(c.id)}" onclick="selectCandidate(${Number(c.id)})">
      <div class="check">✓</div>
      <div class="candidate-photo">
        ${c.photo && c.photo !== 'default.png'
          ? `<img src="../uploads/${escHtml(encodeURIComponent(c.photo))}" alt="${escHtml(c.name)}">`
          : '👤'}
      </div>
      <div class="candidate-name">${escHtml(c.name)}</div>
      <div class="candidate-group">${c.group_name ? '🏛️ ' + escHtml(c.group_name) : 'Independent'}</div>
      ${c.manifesto ? `<div class="candidate-manifesto">${escHtml(c.manifesto)}</div>` : ''}
    </div>
  `).join('');
}

function selectCandidate(id) {
  if (currentElection && currentElection.has_voted == 1) return;
  if (!userData.has_fingerprint) {
    alert('⚠️ Please register your fingerprint first before voting!');
    showView('fingerprintView', document.querySelectorAll('.nav-item')[1]);
    return;
  }

  const candidate = candidates.find(c => Number(c.id) === Number(id));
  if (!candidate) return;
  const name = candidate.name;

  document.querySelectorAll('.candidate-card').forEach(c => c.classList.remove('selected'));
  document.getElementById('card_' + Number(id)).classList.add('selected');

  selectedCandidate = { id: Number(id), name };
  document.getElementById('selectedName').textContent = name;
  document.getElementById('voteAction').style.display = 'flex';
}

// ── Fingerprint Registration (WebAuthn) ────────
async function registerFingerprint() {
  if (!window.PublicKeyCredential) {
    alert('❌ Your browser or device does not support biometric authentication (WebAuthn).\nPlease use a modern browser on a device with a fingerprint sensor.');
    return;
  }

  try {
    let password = '';
    if (userData.has_fingerprint) {
      password = window.prompt('Enter your account password to replace your fingerprint:');
      if (!password) return;
    }

    setFPBtn('⏳ Getting challenge…', true);

    // 1. Get challenge from server (POST + CSRF)
    const res = await apiFetch('../api/webauthn/register_challenge.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password }),
    });
    const options = await res.json();

    if (!res.ok || options.error || options.message) {
      alert('❌ ' + (options.error || options.message || 'Could not start registration.'));
      setFPBtn('🔑 Register Fingerprint', false);
      return;
    }

    // 2. Decode base64url fields
    options.challenge = base64urlToBuffer(options.challenge);
    options.user.id   = base64urlToBuffer(options.user.id);
    if (Array.isArray(options.excludeCredentials)) {
      options.excludeCredentials = options.excludeCredentials.map(c => ({ ...c, id: base64urlToBuffer(c.id) }));
    }

    setFPBtn('☝️ Touch your fingerprint sensor…', true);

    // 3. Call browser WebAuthn API
    const credential = await navigator.credentials.create({ publicKey: options });

    setFPBtn('⏳ Saving…', true);

    // 4. Send to server for verification
    const payload = credentialToJSON(credential);

    const verifyRes  = await apiFetch('../api/webauthn/register_verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const verifyData = await verifyRes.json();

    if (verifyData.success) {
      alert('✅ ' + verifyData.message);
      userData.has_fingerprint = true;
      updateFPCard();
      updateStats();
    } else {
      alert('❌ ' + (verifyData.message || 'Registration failed.'));
    }
  } catch(err) {
    if (err.name === 'NotAllowedError') {
      alert('⚠️ Fingerprint scan was cancelled or timed out. Please try again.');
    } else {
      alert('❌ Error: ' + err.message);
    }
  } finally {
    setFPBtn('🔑 Register Fingerprint', false);
    updateFPCard();
  }
}

async function removeFingerprint() {
  const password = window.prompt('Enter your account password to remove your fingerprint:');
  if (!password) return;
  try {
    const res = await apiFetch('../api/webauthn/revoke.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password }),
    });
    const data = await res.json();
    if (data.success) {
      alert('✅ ' + data.message);
      userData.has_fingerprint = false;
      updateFPCard();
      updateStats();
      updateProfile();
    } else {
      alert('❌ ' + (data.message || 'Could not remove fingerprint.'));
    }
  } catch (err) {
    alert('❌ Error: ' + err.message);
  }
}

function setFPBtn(text, disabled) {
  const btn = document.getElementById('fpBtn');
  btn.textContent = text;
  btn.disabled    = disabled;
  btn.style.opacity = disabled ? '0.7' : '1';
}

// ── Vote Initiation ────────────────────────────
function initiateVote() {
  if (!selectedCandidate) return;
  openModal('☝️', 'Verify Your Fingerprint',
    `You are voting for ${selectedCandidate.name}.\n\nPlace your finger on the biometric sensor to confirm your vote. This action cannot be undone.`);
}

function openModal(icon, title, desc) {
  document.getElementById('modalIcon').textContent  = icon;
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalDesc').textContent  = desc;
  document.getElementById('modalSpinner').style.display  = 'none';
  document.getElementById('modalActions').style.display  = 'flex';
  document.getElementById('modalConfirmBtn').disabled    = false;
  document.getElementById('fpModal').classList.add('open');
}
function closeModal() {
  document.getElementById('fpModal').classList.remove('open');
}

async function authenticateAndVote() {
  try {
    document.getElementById('modalConfirmBtn').disabled  = true;
    document.getElementById('modalSpinner').style.display = 'block';
    document.getElementById('modalDesc').textContent      = 'Getting authentication challenge…';

    // 1. Get auth challenge
    const res = await apiFetch('../api/webauthn/auth_challenge.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: '{}',
    });
    const options = await res.json();
    if (!res.ok || options.error || options.message) {
      showModalResult('❌', 'Error', options.error || options.message || 'Could not start verification.', false);
      return;
    }

    options.challenge = base64urlToBuffer(options.challenge);
    options.allowCredentials = options.allowCredentials.map(c => ({
      ...c, id: base64urlToBuffer(c.id)
    }));

    document.getElementById('modalDesc').textContent = 'Touch your fingerprint sensor…';

    // 2. WebAuthn authenticate
    const assertion = await navigator.credentials.get({ publicKey: options });

    document.getElementById('modalDesc').textContent = 'Verifying & recording your vote…';

    // 3. Send to server + cast vote
    const payload = Object.assign(credentialToJSON(assertion), { candidate_id: selectedCandidate.id });

    const vRes  = await apiFetch('../api/webauthn/auth_verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const vData = await vRes.json();

    if (vData.success) {
      showModalResult('🎉', 'Vote Cast!', vData.message, true);
      if (currentElection) currentElection.has_voted = 1;
      updateStats();
      setTimeout(() => { closeModal(); loadData(); }, 2500);
    } else {
      showModalResult('❌', 'Failed', vData.message, false);
    }
  } catch(err) {
    if (err.name === 'NotAllowedError') {
      showModalResult('⚠️', 'Cancelled', 'Fingerprint scan was cancelled. Please try again.', false);
    } else {
      showModalResult('❌', 'Error', err.message, false);
    }
  }
}

function showModalResult(icon, title, msg, success) {
  document.getElementById('modalIcon').textContent  = icon;
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalDesc').textContent  = msg;
  document.getElementById('modalSpinner').style.display  = 'none';
  document.getElementById('modalActions').innerHTML = success ? '' :
    `<button class="btn btn-outline" onclick="closeModal()" style="flex:1">Close</button>`;
}

// ── Navigation ──────────────────────────────────
function showView(id, el) {
  const titles = {
    voteView: 'Cast Your Vote',
    fingerprintView: 'Fingerprint Setup',
    profileView: 'My Profile',
  };
  document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  if (el) el.classList.add('active');
  document.getElementById('pageTitle').textContent = titles[id] || '';
}

// ── WebAuthn Helpers ───────────────────────────
function base64urlToBuffer(base64url) {
  const padding = '='.repeat((4 - base64url.length % 4) % 4);
  const base64  = (base64url + padding).replace(/-/g,'+').replace(/_/g,'/');
  return Uint8Array.from(atob(base64), c => c.charCodeAt(0)).buffer;
}
function bufferToBase64url(buffer) {
  if (!buffer) return null;
  return btoa(String.fromCharCode(...new Uint8Array(buffer)))
    .replace(/\+/g,'-').replace(/\//g,'_').replace(/=/g,'');
}

// Convert a browser PublicKeyCredential to the JSON shape expected by web-auth/webauthn-lib.
function credentialToJSON(cred) {
  const r = cred.response || {};
  const response = {};
  for (const key of ['clientDataJSON', 'attestationObject', 'authenticatorData', 'signature', 'userHandle']) {
    if (r[key]) response[key] = bufferToBase64url(r[key]);
  }
  if (r.attestationObject) {
    let transports = [];
    try { transports = r.getTransports ? r.getTransports() : []; } catch (e) { transports = []; }
    response.transports = transports.length ? transports : ['internal'];
  }
  return {
    id: cred.id,
    rawId: bufferToBase64url(cred.rawId),
    type: cred.type,
    response,
    clientExtensionResults: cred.getClientExtensionResults ? cred.getClientExtensionResults() : {},
  };
}

function escHtml(str) {
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
</script>
</body>
</html>
