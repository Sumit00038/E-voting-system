<?php
require_once __DIR__ . '/../src/bootstrap.php';
$GLOBALS['icon_base'] = '../assets/icons.svg';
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
  <link rel="stylesheet" href="../assets/ui.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f0f2f8; --card: #fff;
      --blue: #1a56db; --blue2: #1e40af; --blue-light: rgba(26,86,219,.08);
      --green: #047857; --green-light: rgba(5,150,105,.1);
      --red: #b91c1c; --red-light: rgba(220,38,38,.08);
      --amber: #b45309;
      --muted: #4b5563; --border: #e5e7eb; --radius: 14px;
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
      z-index: 200;
      overflow-y: auto;
    }
    .sidebar-brand {
      padding: 0 24px 28px;
      border-bottom: 1px solid rgba(255,255,255,.12);
    }
    .sidebar-brand .logo { color: #fff; display: block; }
    .sidebar-brand .logo .icon { width: 28px; height: 28px; vertical-align: 0; }
    .sidebar-brand h2 { color: #fff; font-size: 16px; font-weight: 700; margin-top: 8px; }
    .sidebar-brand p  { color: rgba(255,255,255,.75); font-size: 12px; }

    .sidebar-nav { padding: 20px 12px; flex: 1; }
    .nav-item {
      display: flex; align-items: center; gap: 12px;
      width: 100%; min-height: 44px;
      padding: 11px 16px;
      border: none; background: none; text-align: left;
      border-radius: 10px;
      cursor: pointer;
      font-family: inherit;
      color: rgba(255,255,255,.82);
      font-size: 14px; font-weight: 500;
      transition: background .2s, color .2s;
      margin-bottom: 4px;
    }
    .nav-item:hover  { background: rgba(255,255,255,.09); color: #fff; }
    .nav-item.active { background: rgba(26,86,219,.65); color: #fff; }
    .nav-item .icon  { width: 18px; height: 18px; vertical-align: 0; }
    .nav-item:focus-visible { outline-color: #fff; }

    .sidebar-footer {
      padding: 16px 12px;
      border-top: 1px solid rgba(255,255,255,.12);
    }
    .sidebar-user {
      display: flex; align-items: center; gap: 12px;
      padding: 10px 12px; border-radius: 10px;
      background: rgba(255,255,255,.07);
    }
    .sidebar-avatar {
      width: 38px; height: 38px; border-radius: 50%;
      background: rgba(255,255,255,.15);
      display: flex; align-items: center; justify-content: center;
      color: #fff;
      overflow: hidden; flex-shrink: 0;
    }
    .sidebar-avatar .icon { width: 20px; height: 20px; vertical-align: 0; }
    .sidebar-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .sidebar-user-info .name { color: #fff; font-size: 13px; font-weight: 600; }
    .sidebar-user-info .sub  { color: rgba(255,255,255,.75); font-size: 11px; }

    .sidebar-overlay {
      display: none;
      position: fixed; inset: 0;
      background: rgba(0,0,0,.45);
      z-index: 150;
    }
    .sidebar-overlay.show { display: block; }

    /* ── Main ─────────────────────────────────── */
    .main { margin-left: var(--sidebar); flex: 1; padding: 32px; min-height: 100vh; min-width: 0; }

    .topbar {
      display: flex; align-items: center; justify-content: space-between;
      gap: 12px; flex-wrap: wrap;
      margin-bottom: 32px;
    }
    .topbar h1 { font-size: 22px; font-weight: 700; }
    .topbar-right { display: flex; align-items: center; gap: 10px; }
    .topbar-left { display: flex; align-items: center; gap: 10px; }
    .btn.menu-btn { display: none; }

    .btn {
      min-height: 40px;
      padding: 9px 18px; border-radius: 10px; font-family: inherit; font-size: 14px; font-weight: 600;
      cursor: pointer; border: none; transition: background .2s, border-color .2s, color .2s;
      display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    }
    .btn .icon { width: 17px; height: 17px; vertical-align: 0; }
    .btn-outline { background: #fff; border: 1.5px solid #d1d5db; color: var(--ink); }
    .btn-outline:hover { border-color: var(--blue); color: var(--blue); }
    .btn-primary { background: var(--blue); color: #fff; }
    .btn-primary:hover { background: var(--blue2); }
    .btn-red { background: var(--red); color: #fff; }
    .btn-green { background: var(--green); color: #fff; }
    .btn:disabled { opacity: .65; cursor: not-allowed; }

    /* ── Stats Row ────────────────────────────── */
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px,1fr)); gap: 16px; margin-bottom: 28px; }
    .stat-card { background: var(--card); border-radius: var(--radius); padding: 20px; border: 1px solid var(--border); }
    .stat-card .stat-icon { color: var(--blue); margin-bottom: 8px; display: block; }
    .stat-card .stat-icon .icon { width: 26px; height: 26px; vertical-align: 0; }
    .stat-card .stat-val  { font-size: 22px; font-weight: 700; display: flex; align-items: center; gap: 7px; flex-wrap: wrap; }
    .stat-card .stat-val .icon { width: 22px; height: 22px; vertical-align: 0; }
    .stat-val.ok .icon { color: var(--green); }
    .stat-val.warn .icon { color: var(--red); }
    .stat-val.pending .icon { color: var(--amber); }
    .stat-card .stat-lbl  { font-size: 12px; color: var(--muted); margin-top: 4px; }

    /* ── Tab Views ────────────────────────────── */
    .view { display: none; }
    .view.active { display: block; }

    /* ── Info card / Passkey card ─────────────── */
    .fp-card {
      background: var(--card);
      border-radius: 20px;
      border: 2px solid var(--border);
      padding: 32px;
      max-width: 520px;
      text-align: center;
    }
    .fp-card.registered { border-color: var(--green); background: var(--green-light); }
    .fp-icon { color: var(--blue); margin-bottom: 16px; display: block; }
    .fp-icon .icon { width: 64px; height: 64px; vertical-align: 0; }
    .fp-card.registered .fp-icon { color: var(--green); }
    .fp-card h3 { font-size: 20px; font-weight: 700; }
    .fp-card p  { color: var(--muted); font-size: 14px; margin: 10px 0 24px; line-height: 1.6; }
    .fp-card .btn { margin-top: 0; }

    .inline-msg {
      display: flex; align-items: flex-start; gap: 10px;
      padding: 12px 14px; border-radius: 12px; font-size: 14px; line-height: 1.5;
      text-align: left; margin-top: 16px;
    }
    .inline-msg .icon { margin-top: 2px; }
    .inline-msg.error { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); }
    .inline-msg.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: var(--green); }
    .inline-msg.info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }

    /* ── Notice beside candidates ─────────────── */
    .notice {
      display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
      background: #fffbeb;
      border: 1px solid #fcd34d;
      border-radius: 16px;
      padding: 16px 18px;
      margin-bottom: 24px;
    }
    .notice.unsupported { background: #fef2f2; border-color: #fecaca; }
    .notice-icon { color: var(--amber); display: flex; }
    .notice.unsupported .notice-icon { color: var(--red); }
    .notice-icon .icon { width: 28px; height: 28px; vertical-align: 0; }
    .notice-body { flex: 1; min-width: 180px; }
    .notice-body strong { display: block; font-size: 15px; margin-bottom: 2px; }
    .notice-body p { font-size: 13px; color: var(--muted); line-height: 1.5; }
    .notice .btn { flex-shrink: 0; }

    /* ── Candidates ───────────────────────────── */
    .section-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
    .section-head h2 { font-size: 18px; font-weight: 700; }
    .section-head #electionTitle { font-size: 14px; color: var(--muted); }

    .election-tabs {
      display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 24px;
    }
    .etab {
      min-height: 38px;
      padding: 7px 16px; border-radius: 20px;
      border: 1.5px solid #d1d5db; background: #fff;
      font-family: inherit; font-size: 13px; font-weight: 500;
      cursor: pointer; transition: all .2s; color: var(--muted);
    }
    .etab.active { border-color: var(--blue); background: var(--blue-light); color: var(--blue); font-weight: 600; }

    .candidates-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr));
      gap: 20px;
    }
    .candidate-card {
      background: var(--card);
      border: 2px solid var(--border);
      border-radius: 18px;
      padding: 24px 20px;
      text-align: center;
      cursor: pointer;
      transition: border-color .2s, box-shadow .2s, background .2s, transform .2s;
      position: relative;
      font-family: inherit;
      color: var(--ink);
      width: 100%;
    }
    .candidate-card:hover { border-color: var(--blue); transform: translateY(-2px); box-shadow: 0 8px 24px rgba(26,86,219,.1); }
    .candidate-card.selected { border-color: var(--blue); background: var(--blue-light); }
    .candidate-card .check {
      position: absolute; top: 14px; right: 14px;
      width: 26px; height: 26px; border-radius: 50%;
      background: var(--blue); color: #fff;
      display: none; align-items: center; justify-content: center;
    }
    .candidate-card .check .icon { width: 15px; height: 15px; vertical-align: 0; }
    .candidate-card.selected .check { display: flex; }
    .candidate-photo {
      width: 80px; height: 80px; border-radius: 50%;
      object-fit: cover; margin: 0 auto 12px;
      background: #e5e7eb; color: var(--muted);
      display: flex; align-items: center; justify-content: center;
    }
    .candidate-photo .icon { width: 34px; height: 34px; vertical-align: 0; }
    .candidate-photo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
    .candidate-name  { display: block; font-size: 16px; font-weight: 700; }
    .candidate-group { display: flex; align-items: center; justify-content: center; gap: 5px; font-size: 12px; color: var(--muted); margin-top: 4px; }
    .candidate-group .icon { width: 14px; height: 14px; vertical-align: 0; }
    .candidate-manifesto {
      display: -webkit-box; font-size: 13px; color: var(--muted);
      margin-top: 8px; line-height: 1.5;
      -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .empty-text { color: var(--muted); font-size: 14px; }

    /* ── Vote Button area ─────────────────────── */
    .vote-action {
      position: sticky; bottom: 24px;
      background: rgba(255,255,255,.95);
      backdrop-filter: blur(12px);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 16px 24px;
      display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap;
      margin-top: 24px; gap: 16px;
      box-shadow: 0 4px 24px rgba(0,0,0,.08);
    }
    .vote-action .selected-info { font-size: 14px; }
    .vote-action .selected-info strong { display: block; font-size: 16px; }

    /* ── Modal ────────────────────────────────── */
    .modal-overlay {
      position: fixed; inset: 0;
      background: rgba(0,0,0,.5);
      backdrop-filter: blur(4px);
      z-index: 500;
      display: none; align-items: center; justify-content: center;
      padding: 16px;
    }
    .modal-overlay.open { display: flex; }
    .modal {
      background: #fff;
      border-radius: 24px;
      padding: 40px;
      max-width: 440px; width: 100%;
      max-height: calc(100vh - 32px);
      overflow-y: auto;
      text-align: center;
      animation: popIn .3s ease;
    }
    @keyframes popIn {
      from { transform: scale(.9); opacity: 0; }
      to   { transform: scale(1);  opacity: 1; }
    }
    .modal-icon { color: var(--blue); margin-bottom: 16px; display: block; }
    .modal-icon .icon { width: 56px; height: 56px; vertical-align: 0; }
    .modal-icon.success { color: var(--green); }
    .modal-icon.error { color: var(--red); }
    .modal h3 { font-size: 22px; font-weight: 700; }
    .modal p  { color: var(--muted); font-size: 14px; margin: 10px 0 24px; line-height: 1.6; white-space: pre-line; }
    .modal-actions { display: flex; gap: 12px; flex-wrap: wrap; }
    .modal-actions .btn { flex: 1; min-width: 120px; }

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
      background: #e5e7eb; color: var(--muted);
      display: flex; align-items: center; justify-content: center;
    }
    .big-avatar .icon { width: 44px; height: 44px; vertical-align: 0; }
    .big-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .badge {
      display: inline-block; padding: 4px 12px;
      border-radius: 20px; font-size: 12px; font-weight: 600;
      background: var(--green-light); color: var(--green);
      margin-top: 8px;
    }
    .badge.pending { background: #fffbeb; color: var(--amber); }
    .badge.rejected { background: #fef2f2; color: var(--red); }
    .info-card { background: var(--card); border-radius: 20px; padding: 28px; border: 1px solid var(--border); min-width: 0; }
    .info-card h3 { margin-bottom: 16px; font-size: 17px; }
    .info-row { display: flex; align-items: flex-start; gap: 16px; padding: 14px 0; border-bottom: 1px solid var(--border); }
    .info-row:last-child { border-bottom: none; }
    .info-row .lbl { font-size: 13px; color: var(--muted); min-width: 120px; }
    .info-row .val { font-size: 14px; font-weight: 500; overflow-wrap: anywhere; }

    @media (max-width: 900px) {
      .sidebar { transform: translateX(-100%); transition: transform .25s ease; }
      .sidebar.open { transform: none; }
      .main { margin-left: 0; }
      .btn.menu-btn { display: inline-flex; }
      .profile-wrap { grid-template-columns: 1fr; }
    }
    @media (max-width: 600px) {
      .main { padding: 18px 14px 24px; }
      .topbar { margin-bottom: 20px; }
      .topbar h1 { font-size: 20px; }
      .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
      .stat-card { padding: 15px; }
      .stat-card .stat-val { font-size: 18px; }
      .fp-card { padding: 24px 18px; }
      .modal { padding: 26px 20px; }
      .vote-action { padding: 14px 16px; flex-direction: column; align-items: stretch; bottom: 12px; }
      .vote-action .btn { width: 100%; }
      .notice { padding: 14px; }
      .notice .btn { width: 100%; }
      .info-card { padding: 20px 16px; }
      .info-row { flex-direction: column; gap: 2px; }
      .info-row .lbl { min-width: 0; }
    }
    @media (max-width: 420px) {
      .modal-actions { flex-direction: column; }
      .modal-actions .btn { min-width: 0; }
      .stats { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body data-icon-base="../assets/icons.svg">

<!-- ── Sidebar ── -->
<aside class="sidebar" id="sidebar" aria-label="Main menu">
  <div class="sidebar-brand">
    <div class="logo"><?= icon('vote') ?></div>
    <h2>E-Voting System</h2>
    <p>Voter Portal</p>
  </div>
  <nav class="sidebar-nav">
    <button type="button" class="nav-item active" aria-current="page" onclick="showView('voteView', this)">
      <?= icon('vote') ?><span>Cast Vote</span>
    </button>
    <button type="button" class="nav-item" onclick="showView('passkeyView', this)">
      <?= icon('key') ?><span>Passkey Setup</span>
    </button>
    <button type="button" class="nav-item" onclick="showView('profileView', this)">
      <?= icon('user') ?><span>My Profile</span>
    </button>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar" id="sideAvatar"><?= icon('user') ?></div>
      <div class="sidebar-user-info">
        <div class="name" id="sideName">Loading…</div>
        <div class="sub">Voter</div>
      </div>
    </div>
    <form action="../api/logout.php" method="POST" style="margin-top:12px;">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline" style="width:100%"><?= icon('logout') ?><span>Logout</span></button>
    </form>
  </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true" onclick="closeSidebar()"></div>

<!-- ── Main ── -->
<main class="main">

  <div class="topbar">
    <div class="topbar-left">
      <button type="button" class="btn btn-outline menu-btn" id="menuBtn" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
        <?= icon('menu') ?>
      </button>
      <h1 id="pageTitle">Cast Your Vote</h1>
    </div>
    <div class="topbar-right">
      <button type="button" class="btn btn-outline" id="refreshBtn" onclick="loadData()"><?= icon('refresh') ?><span>Refresh</span></button>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats" id="statsRow">
    <div class="stat-card">
      <div class="stat-icon"><?= icon('vote') ?></div>
      <div class="stat-val" id="statVoted">—</div>
      <div class="stat-lbl">Voting Status</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon"><?= icon('key') ?></div>
      <div class="stat-val" id="statFP">—</div>
      <div class="stat-lbl">Passkey</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon"><?= icon('list') ?></div>
      <div class="stat-val" id="statElections">—</div>
      <div class="stat-lbl">Open Elections</div>
    </div>
  </div>

  <!-- ── VOTE VIEW ── -->
  <div class="view active" id="voteView">

    <div id="voteSection">
      <div id="voteError" class="inline-msg error" role="alert" hidden></div>

      <div id="noElection" hidden>
        <div class="fp-card">
          <span class="fp-icon"><?= icon('inbox') ?></span>
          <h3>No open election</h3>
          <p>There is no open election for voting right now. Check back when an election opens.</p>
        </div>
      </div>

      <div id="electionList">
        <div class="election-tabs" id="electionTabs" aria-label="Open elections"></div>

        <div class="notice" id="passkeyNotice" hidden>
          <span class="notice-icon" id="passkeyNoticeIcon"></span>
          <div class="notice-body">
            <strong id="passkeyNoticeTitle"></strong>
            <p id="passkeyNoticeText"></p>
          </div>
          <button type="button" class="btn btn-primary" id="passkeySetupBtn" onclick="goToPasskeySetup()">
            <?= icon('key') ?><span>Set up passkey first</span>
          </button>
        </div>

        <div id="alreadyVoted" hidden>
          <div class="fp-card registered" style="margin-bottom:24px">
            <span class="fp-icon"><?= icon('check-circle') ?></span>
            <h3>You have already voted in this election</h3>
            <p>Your vote is recorded. Results appear after the election closes.</p>
          </div>
        </div>

        <div class="section-head" id="candidateHead">
          <h2>Select Your Candidate</h2>
          <span id="electionTitle"></span>
        </div>
        <div class="candidates-grid" id="candidatesGrid"></div>

        <div class="vote-action" id="voteAction" hidden>
          <div class="selected-info">
            <span style="font-size:12px;color:var(--muted)">Selected candidate</span>
            <strong id="selectedName">—</strong>
          </div>
          <button type="button" class="btn btn-primary" id="voteBtn" onclick="initiateVote()" style="padding:12px 28px;font-size:15px">
            <?= icon('key') ?><span>Vote with Passkey</span>
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- ── PASSKEY VIEW ── -->
  <div class="view" id="passkeyView">
    <div class="fp-card" id="fpCard">
      <span class="fp-icon" id="fpIcon"><?= icon('key') ?></span>
      <h3 id="fpTitle">Set up your passkey</h3>
      <p id="fpDesc">A passkey uses your fingerprint, face or PIN on your device. Set up a passkey before you vote.</p>
      <button type="button" class="btn btn-primary" id="fpBtn" onclick="registerFingerprint()" style="padding:12px 28px;font-size:15px">
        <?= icon('key') ?><span id="fpBtnText">Set up passkey</span>
      </button>
      <button type="button" class="btn btn-outline" id="fpRemoveBtn" onclick="removeFingerprint()" style="padding:12px 28px;font-size:15px;margin-top:10px;display:none">
        <?= icon('trash') ?><span>Remove passkey</span>
      </button>
      <div class="inline-msg error" id="passkeySupportMsg" role="alert" hidden>
        <?= icon('alert-triangle') ?>
        <span>This device or browser does not support passkeys. Use a device and browser that supports passkeys (fingerprint, face or PIN).</span>
      </div>
      <div class="inline-msg" id="passkeyMsg" role="status" hidden></div>
    </div>
  </div>

  <!-- ── PROFILE VIEW ── -->
  <div class="view" id="profileView">
    <div class="profile-wrap">
      <div class="profile-photo-card">
        <div class="big-avatar" id="profileAvatar"><?= icon('user') ?></div>
        <h3 id="profileName">Loading…</h3>
        <div class="badge" id="profileBadge">Active</div>
        <p style="margin-top:12px;font-size:13px;color:var(--muted)">Voter Account</p>
      </div>
      <div class="info-card">
        <h3>Account Information</h3>
        <div class="info-row"><span class="lbl">Full Name</span><span class="val" id="infoName">—</span></div>
        <div class="info-row"><span class="lbl">Mobile</span><span class="val" id="infoMobile">—</span></div>
        <div class="info-row"><span class="lbl">Address</span><span class="val" id="infoAddress">—</span></div>
        <div class="info-row"><span class="lbl">Account Status</span><span class="val" id="infoStatus">—</span></div>
        <div class="info-row"><span class="lbl">Voted</span><span class="val" id="infoVoted">—</span></div>
        <div class="info-row"><span class="lbl">Passkey</span><span class="val" id="infoFP">—</span></div>
      </div>
    </div>
  </div>

</main>

<!-- ── Passkey / Vote Modal ── -->
<div class="modal-overlay" id="fpModal">
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-describedby="modalDesc" tabindex="-1">
    <span class="modal-icon" id="modalIcon"></span>
    <h3 id="modalTitle">Confirm your vote</h3>
    <p id="modalDesc" aria-live="polite"></p>
    <div id="modalSpinner" style="display:none"><div class="spinner"></div></div>
    <div class="modal-actions" id="modalActions"></div>
  </div>
</div>

<script src="../assets/ui.js"></script>
<script>
// ── State ──────────────────────────────────────
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let userData        = null;
let elections       = [];
let currentElection = null;
let candidates      = [];
let selectedCandidate = null;
let modalBusy       = false;
let voteJustCast    = false;
let lastFocused     = null;

function apiFetch(url, options = {}) {
  const opts = Object.assign({}, options);
  opts.headers = Object.assign({ 'X-CSRF-Token': CSRF_TOKEN }, options.headers || {});
  return fetch(url, opts);
}

function passkeySupported() {
  return !!(window.PublicKeyCredential && window.isSecureContext);
}

function setInlineMessage(el, text, type) {
  el.className = 'inline-msg ' + (type || 'info');
  el.innerHTML = icon(type === 'success' ? 'check-circle' : type === 'error' ? 'alert-circle' : 'info') +
    '<span>' + escHtml(text) + '</span>';
  el.hidden = false;
}

// ── Boot ───────────────────────────────────────
document.addEventListener('DOMContentLoaded', loadData);

async function loadData() {
  const errBox = document.getElementById('voteError');
  errBox.hidden = true;
  try {
    const res  = await fetch('../api/voter_info.php');
    const data = await res.json();
    if (!res.ok || !data.user) {
      setInlineMessage(errBox, (data && data.message) || 'Could not load your account. Refresh the page and try again.', 'error');
      return;
    }
    userData   = data.user;
    elections  = data.elections || [];

    updateSidebar();
    updateStats();
    updateProfile();
    updateFPCard();

    if (elections.length === 0) {
      document.getElementById('noElection').hidden  = false;
      document.getElementById('electionList').hidden = true;
    } else {
      document.getElementById('noElection').hidden  = true;
      document.getElementById('electionList').hidden = false;
      renderElectionTabs();
      await loadCandidates(elections[0].id);
    }
  } catch (e) {
    setInlineMessage(errBox, 'Could not load your account. Check your connection and refresh the page.', 'error');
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
    el.innerHTML = icon('user');
  }
}

function updateSidebar() {
  document.getElementById('sideName').textContent = userData.name;
  setAvatar('sideAvatar', userData.photo);
}

function updateStats() {
  const votedCount = elections.filter(e => e.has_voted == 1).length;
  const votedEl = document.getElementById('statVoted');
  votedEl.className = 'stat-val ' + (votedCount > 0 ? 'ok' : 'pending');
  votedEl.innerHTML = votedCount > 0
    ? icon('check-circle') + '<span>' + votedCount + ' / ' + elections.length + '</span>'
    : icon('clock') + '<span>Pending</span>';

  const fpEl = document.getElementById('statFP');
  fpEl.className = 'stat-val ' + (userData.has_fingerprint ? 'ok' : 'warn');
  fpEl.innerHTML = userData.has_fingerprint
    ? icon('check-circle') + '<span>Ready</span>'
    : icon('alert-circle') + '<span>Not set</span>';

  document.getElementById('statElections').textContent = elections.length;
}

function updateProfile() {
  const u = userData;
  document.getElementById('profileName').textContent  = u.name;
  document.getElementById('infoName').textContent     = u.name;
  document.getElementById('infoMobile').textContent   = u.mobile;
  document.getElementById('infoAddress').textContent  = u.address || '—';
  const votedCount = elections.filter(e => e.has_voted == 1).length;
  document.getElementById('infoVoted').textContent    = votedCount > 0 ? 'Yes (' + votedCount + ' of ' + elections.length + ')' : 'Not yet';
  document.getElementById('infoFP').textContent       = u.has_fingerprint ? 'Ready' : 'Not set up';

  const statusMap = {0: 'Pending approval', 1: 'Approved', 2: 'Rejected'};
  document.getElementById('infoStatus').textContent = statusMap[u.status] || '—';
  const badge = document.getElementById('profileBadge');
  badge.textContent = statusMap[u.status] || '—';
  badge.className = 'badge' + (u.status == 0 ? ' pending' : u.status == 2 ? ' rejected' : '');

  setAvatar('profileAvatar', u.photo);
}

function updateFPCard() {
  const card = document.getElementById('fpCard');
  const iconBox = document.getElementById('fpIcon');
  const title = document.getElementById('fpTitle');
  const desc = document.getElementById('fpDesc');
  const btn = document.getElementById('fpBtn');
  const btnText = document.getElementById('fpBtnText');
  const removeBtn = document.getElementById('fpRemoveBtn');
  const supportMsg = document.getElementById('passkeySupportMsg');
  const registered = !!(userData && userData.has_fingerprint);
  const supported = passkeySupported();

  supportMsg.hidden = supported;
  removeBtn.style.display = 'none';
  btn.disabled = !supported;

  if (!supported) {
    card.classList.remove('registered');
    iconBox.innerHTML = icon('alert-triangle');
    title.textContent = 'Passkey not supported on this device';
    desc.textContent = 'Use a device and browser that supports passkeys (fingerprint, face or PIN). You cannot vote on this device.';
    btnText.textContent = 'Passkey unavailable';
    btn.disabled = true;
    return;
  }

  if (registered) {
    card.classList.add('registered');
    iconBox.innerHTML = icon('check-circle');
    title.textContent = 'Passkey is ready';
    desc.textContent = 'Your passkey is set up on your device. You can now vote.';
    btnText.textContent = 'Set up a new passkey';
    removeBtn.style.display = 'inline-flex';
  } else {
    card.classList.remove('registered');
    iconBox.innerHTML = icon('key');
    title.textContent = 'Set up your passkey';
    desc.textContent = 'A passkey uses your fingerprint, face or PIN on your device. Set up a passkey before you vote.';
    btnText.textContent = 'Set up passkey';
  }
}

function updatePasskeyNotice(voted) {
  const notice = document.getElementById('passkeyNotice');
  const hasPasskey = !!(userData && userData.has_fingerprint);
  notice.hidden = hasPasskey || !!voted;

  if (hasPasskey || voted) return;

  const supported = passkeySupported();
  notice.classList.toggle('unsupported', !supported);
  document.getElementById('passkeyNoticeIcon').innerHTML = icon(supported ? 'key' : 'alert-triangle');
  document.getElementById('passkeyNoticeTitle').textContent = supported
    ? 'Set up a passkey first'
    : 'This device does not support passkeys';
  document.getElementById('passkeyNoticeText').textContent = supported
    ? 'You need a passkey before you can vote. A passkey uses your fingerprint, face or PIN.'
    : 'Use a device and browser that supports passkeys (fingerprint, face or PIN). You cannot vote on this device.';
  const setupBtn = document.getElementById('passkeySetupBtn');
  setupBtn.hidden = !supported;
}

// ── Election Tabs ──────────────────────────────
function renderElectionTabs() {
  const tabs = document.getElementById('electionTabs');
  tabs.innerHTML = elections.map((e, i) =>
    `<button type="button" class="etab ${i===0?'active':''}" aria-pressed="${i===0 ? 'true' : 'false'}" onclick="switchElection(${Number(e.id)}, this)">${escHtml(e.title)}</button>`
  ).join('');
}

function switchElection(id, el) {
  document.querySelectorAll('.etab').forEach(t => {
    t.classList.remove('active');
    t.setAttribute('aria-pressed', 'false');
  });
  el.classList.add('active');
  el.setAttribute('aria-pressed', 'true');
  loadCandidates(id);
}

async function loadCandidates(electionId) {
  currentElection = elections.find(e => e.id == electionId);
  document.getElementById('electionTitle').textContent = currentElection?.title || '';

  selectedCandidate = null;
  document.getElementById('voteAction').hidden = true;

  const grid = document.getElementById('candidatesGrid');
  const head = document.getElementById('candidateHead');
  const voted = currentElection && currentElection.has_voted == 1;

  document.getElementById('alreadyVoted').hidden = !voted;
  head.hidden = voted;
  grid.hidden = voted;
  updatePasskeyNotice(voted);
  if (voted) {
    grid.innerHTML = '';
    return;
  }
  head.hidden = false;
  grid.hidden = false;

  let data = [];
  try {
    const res = await fetch(`../api/get_candidates.php?election_id=${electionId}`);
    data = await res.json();
    if (!res.ok) {
      grid.innerHTML = `<p class="empty-text">${escHtml((data && (data.message || data.error)) || 'Could not load candidates.')}</p>`;
      return;
    }
  } catch (e) {
    grid.innerHTML = '<p class="empty-text">Could not load candidates. Check your connection and try again.</p>';
    return;
  }
  candidates = Array.isArray(data) ? data : [];

  if (!candidates.length) {
    grid.innerHTML = '<p class="empty-text">No candidates registered for this election yet.</p>';
    return;
  }

  grid.innerHTML = candidates.map(c => `
    <button type="button" class="candidate-card" id="card_${Number(c.id)}" aria-pressed="false" onclick="selectCandidate(${Number(c.id)})">
      <span class="check">${icon('check')}</span>
      <span class="candidate-photo">
        ${c.photo && c.photo !== 'default.png'
          ? `<img src="../uploads/${escHtml(encodeURIComponent(c.photo))}" alt="${escHtml(c.name)}">`
          : icon('user')}
      </span>
      <span class="candidate-name">${escHtml(c.name)}</span>
      <span class="candidate-group">${c.group_name ? icon('briefcase') + escHtml(c.group_name) : 'Independent'}</span>
      ${c.manifesto ? `<span class="candidate-manifesto">${escHtml(c.manifesto)}</span>` : ''}
    </button>
  `).join('');
}

function selectCandidate(id) {
  if (currentElection && currentElection.has_voted == 1) return;

  const candidate = candidates.find(c => Number(c.id) === Number(id));
  if (!candidate) return;

  document.querySelectorAll('.candidate-card').forEach(c => {
    c.classList.remove('selected');
    c.setAttribute('aria-pressed', 'false');
  });
  const card = document.getElementById('card_' + Number(id));
  card.classList.add('selected');
  card.setAttribute('aria-pressed', 'true');

  selectedCandidate = { id: Number(id), name: candidate.name };
  document.getElementById('selectedName').textContent = candidate.name;
  document.getElementById('voteAction').hidden = false;
}

function goToPasskeySetup() {
  const navButtons = document.querySelectorAll('.nav-item');
  showView('passkeyView', navButtons[1]);
  const target = passkeySupported() ? document.getElementById('fpBtn') : document.getElementById('passkeySupportMsg');
  if (target && target.focus) target.focus();
}

// ── Passkey Registration (WebAuthn) ────────────
function setFPBtn(text, disabled) {
  const btn = document.getElementById('fpBtn');
  document.getElementById('fpBtnText').textContent = text;
  btn.disabled = disabled;
  btn.style.opacity = disabled ? '0.7' : '1';
}

function passkeyMessage(text, type) {
  const box = document.getElementById('passkeyMsg');
  if (!text) { box.hidden = true; return; }
  setInlineMessage(box, text, type || 'info');
}

async function registerFingerprint() {
  passkeyMessage('');
  if (!passkeySupported()) {
    document.getElementById('passkeySupportMsg').hidden = false;
    return;
  }

  try {
    let password = '';
    if (userData.has_fingerprint) {
      password = window.prompt('Enter your account password to replace your passkey:');
      if (!password) return;
    }

    setFPBtn('Getting request…', true);

    // 1. Get challenge from server (POST + CSRF)
    const res = await apiFetch('../api/webauthn/register_challenge.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password }),
    });
    const options = await res.json();

    if (!res.ok || options.error || options.message) {
      passkeyMessage(options.error || options.message || 'Could not start passkey setup.', 'error');
      setFPBtn('Set up passkey', false);
      updateFPCard();
      return;
    }

    // 2. Decode base64url fields
    options.challenge = base64urlToBuffer(options.challenge);
    options.user.id   = base64urlToBuffer(options.user.id);
    if (Array.isArray(options.excludeCredentials)) {
      options.excludeCredentials = options.excludeCredentials.map(c => ({ ...c, id: base64urlToBuffer(c.id) }));
    }

    setFPBtn('Follow your device prompt…', true);

    // 3. Call browser WebAuthn API
    const credential = await navigator.credentials.create({ publicKey: options });

    setFPBtn('Saving…', true);

    // 4. Send to server for verification
    const payload = credentialToJSON(credential);

    const verifyRes  = await apiFetch('../api/webauthn/register_verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const verifyData = await verifyRes.json();

    if (verifyData.success) {
      userData.has_fingerprint = true;
      updateFPCard();
      updateStats();
      updateProfile();
      passkeyMessage(verifyData.message || 'Passkey set up successfully.', 'success');
      await loadData();
      updatePasskeyNotice(false);
    } else {
      passkeyMessage(verifyData.message || 'Passkey setup failed. Please try again.', 'error');
    }
  } catch(err) {
    if (err.name === 'NotAllowedError') {
      passkeyMessage('The passkey prompt was cancelled or timed out. Please try again.', 'error');
    } else if (err.name === 'NotSupportedError' || err.name === 'SecurityError') {
      passkeyMessage('This device or browser does not support passkeys. Try another device or browser.', 'error');
    } else {
      passkeyMessage('Could not set up your passkey: ' + err.message, 'error');
    }
  } finally {
    setFPBtn('Set up passkey', false);
    updateFPCard();
  }
}

async function removeFingerprint() {
  passkeyMessage('');
  const password = window.prompt('Enter your account password to remove your passkey:');
  if (!password) return;
  try {
    const res = await apiFetch('../api/webauthn/revoke.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password }),
    });
    const data = await res.json();
    if (data.success) {
      userData.has_fingerprint = false;
      updateFPCard();
      updateStats();
      updateProfile();
      passkeyMessage(data.message || 'Passkey removed.', 'success');
      await loadData();
    } else {
      passkeyMessage(data.message || 'Could not remove your passkey.', 'error');
    }
  } catch (err) {
    passkeyMessage('Could not remove your passkey. Check your connection and try again.', 'error');
  }
}

// ── Vote Initiation ────────────────────────────
function initiateVote() {
  if (!selectedCandidate) return;
  if (!passkeySupported()) {
    openModal('alert-triangle', 'Passkey not supported', 'This device or browser does not support passkeys. Use another device or browser to vote.', [
      { label: 'Close', kind: 'outline', iconName: 'x', onClick: closeModal }
    ], 'error');
    return;
  }
  if (!userData.has_fingerprint) {
    goToPasskeySetup();
    return;
  }
  openConfirmModal();
}

function openConfirmModal() {
  if (!selectedCandidate) return;
  openModal('vote', 'Confirm your vote',
    `You selected ${selectedCandidate.name}. Your vote cannot be changed after you confirm.`,
    [
      { label: 'Cancel', kind: 'outline', iconName: 'x', onClick: closeModal },
      { label: 'Confirm vote', kind: 'primary', iconName: 'check', onClick: startPasskeyVerification }
    ]);
}

function startPasskeyVerification() {
  if (!selectedCandidate) return;
  openModal('key', 'Verify your passkey',
    `Use your fingerprint, face or PIN to confirm your vote for ${selectedCandidate.name}.`,
    [
      { label: 'Back', kind: 'outline', iconName: 'arrow-left', onClick: openConfirmModal },
      { label: 'Continue with passkey', kind: 'primary', iconName: 'key', onClick: authenticateAndVote }
    ]);
}

function setModalActions(buttons) {
  const actions = document.getElementById('modalActions');
  actions.innerHTML = '';
  buttons.forEach(cfg => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn ' + (cfg.kind === 'primary' ? 'btn-primary' : 'btn-outline');
    b.innerHTML = (cfg.iconName ? icon(cfg.iconName) : '') + '<span>' + escHtml(cfg.label) + '</span>';
    b.addEventListener('click', cfg.onClick);
    actions.appendChild(b);
  });
  actions.style.display = buttons.length ? 'flex' : 'none';
}

function openModal(iconName, title, desc, buttons, iconTone) {
  lastFocused = document.activeElement;
  modalBusy = false;
  voteJustCast = false;
  const iconBox = document.getElementById('modalIcon');
  iconBox.className = 'modal-icon' + (iconTone ? ' ' + iconTone : '');
  iconBox.innerHTML = icon(iconName);
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalDesc').textContent = desc;
  document.getElementById('modalSpinner').style.display = 'none';
  setModalActions(buttons || []);
  const overlay = document.getElementById('fpModal');
  overlay.classList.add('open');
  const first = document.querySelector('#modalActions .btn-primary') || document.querySelector('#modalActions .btn');
  if (first) first.focus();
  else document.querySelector('#fpModal .modal').focus();
}

function closeModal() {
  const overlay = document.getElementById('fpModal');
  if (!overlay.classList.contains('open')) return;
  overlay.classList.remove('open');
  modalBusy = false;
  if (lastFocused && lastFocused.focus) lastFocused.focus();
  if (voteJustCast) {
    voteJustCast = false;
    loadData();
  }
}

async function authenticateAndVote() {
  if (!selectedCandidate) return;
  modalBusy = true;
  document.getElementById('modalSpinner').style.display = 'block';
  document.getElementById('modalActions').style.display = 'none';
  document.getElementById('modalDesc').textContent = 'Getting verification request…';

  try {
    // 1. Get auth challenge
    const res = await apiFetch('../api/webauthn/auth_challenge.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: '{}',
    });
    const options = await res.json();
    if (!res.ok || options.error || options.message) {
      showModalResult('alert-circle', 'Could not start verification', options.error || options.message || 'Please try again.', false);
      return;
    }

    options.challenge = base64urlToBuffer(options.challenge);
    options.allowCredentials = options.allowCredentials.map(c => ({
      ...c, id: base64urlToBuffer(c.id)
    }));

    document.getElementById('modalDesc').textContent = 'Follow your device prompt to approve your vote…';

    // 2. WebAuthn authenticate
    const assertion = await navigator.credentials.get({ publicKey: options });

    document.getElementById('modalDesc').textContent = 'Recording your vote…';

    // 3. Send to server + cast vote
    const payload = Object.assign(credentialToJSON(assertion), { candidate_id: selectedCandidate.id });

    const vRes  = await apiFetch('../api/webauthn/auth_verify.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const vData = await vRes.json();

    if (vData.success) {
      if (currentElection) currentElection.has_voted = 1;
      updateStats();
      voteJustCast = true;
      showModalResult('check-circle', 'Vote cast', vData.message || 'Your vote has been recorded. Results appear after the election closes.', true);
    } else {
      showModalResult('alert-circle', 'Vote not cast', vData.message || 'Voting failed. Please try again.', false);
    }
  } catch(err) {
    if (err.name === 'NotAllowedError') {
      showModalResult('alert-circle', 'Passkey check cancelled', 'The passkey prompt was cancelled or timed out. Your vote was not cast. Try again.', false);
    } else if (err.name === 'NotSupportedError' || err.name === 'SecurityError') {
      showModalResult('alert-triangle', 'Passkey not supported', 'This device or browser does not support passkeys. Use another device or browser to vote.', false);
    } else {
      showModalResult('alert-circle', 'Vote not cast', err.message || 'Something went wrong. Please try again.', false);
    }
  }
}

function showModalResult(iconName, title, msg, success) {
  modalBusy = false;
  const iconBox = document.getElementById('modalIcon');
  iconBox.className = 'modal-icon ' + (success ? 'success' : 'error');
  iconBox.innerHTML = icon(iconName);
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalDesc').textContent = msg;
  document.getElementById('modalSpinner').style.display = 'none';
  setModalActions([
    { label: 'Close', kind: 'outline', iconName: 'x', onClick: closeModal }
  ]);
}

// ── Navigation ──────────────────────────────────
function showView(id, el) {
  const titles = {
    voteView: 'Cast Your Vote',
    passkeyView: 'Passkey Setup',
    profileView: 'My Profile',
  };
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
  if (e.key !== 'Escape') return;
  const overlay = document.getElementById('fpModal');
  if (overlay.classList.contains('open') && !modalBusy) {
    closeModal();
    return;
  }
  closeSidebar();
});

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
