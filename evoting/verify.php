<?php
/**
 * Public verification page.
 * Recomputes the election record from the app database and compares it with
 * the record published on Sepolia. Read-only: no login and no wallet key.
 */
declare(strict_types=1);
require_once __DIR__ . '/src/bootstrap.php';

$elections = [];
$res = db()->query(
    "SELECT id, title, end_time FROM elections
     WHERE status = 2 OR end_time < NOW()
     ORDER BY end_time DESC, id DESC"
);
while ($row = $res->fetch_assoc()) {
    $elections[] = $row;
}

$selectedId = (int) ($_GET['election_id'] ?? 0);
if ($selectedId <= 0 && $elections !== []) {
    $selectedId = (int) $elections[0]['id'];
}

$export = null;
$chain = null;
$comparison = null;
$error = null;
$selectedTitle = '';

if ($selectedId > 0) {
    try {
        $export = anchor_election_export($selectedId);
        $selectedTitle = (string) $export['title'];
        if (!$export['closed']) {
            $error = 'This election is not closed yet. Its record can be published only after it closes.';
            $export = null;
        } else {
            $chain = anchor_get_onchain_record($selectedId);
            $comparison = anchor_compare($export, $chain);
        }
    } catch (Throwable $e) {
        $error = 'Election not found.';
    }
}

$statusLabels = [
    'verified' => 'Verified',
    'mismatch' => 'Mismatch',
    'not_published' => 'Not published',
    'not_configured' => 'Not configured',
    'error' => 'Unavailable',
];
$status = $comparison['status'] ?? 'not_published';
$checks = $comparison['checks'] ?? [];
$txUrl = $chain ? anchor_tx_url($chain['tx_hash'] ?? null) : null;
$addressUrl = anchor_address_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verify Election Record — E-Voting</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f0f2f8; --card: #fff; --blue: #1a56db;
      --green: #047857; --green-light: rgba(5,150,105,.1); --red: #b91c1c;
      --red-light: rgba(220,38,38,.08); --amber: #b45309; --muted: #4b5563;
      --border: #e5e7eb; --radius: 14px;
    }
    body { font-family: 'Outfit', system-ui, -apple-system, 'Segoe UI', sans-serif; background: var(--paper); color: var(--ink); padding: 28px 16px; }
    .wrap { max-width: 860px; margin: 0 auto; }
    h1 { font-size: 24px; margin-bottom: 6px; }
    .lead { color: var(--muted); font-size: 14px; line-height: 1.6; margin-bottom: 22px; }
    .card { background: var(--card); border: 1px solid var(--border); border-radius: 18px; padding: 24px; margin-bottom: 18px; }
    label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 7px; }
    select { width: 100%; padding: 11px 14px; border: 1.5px solid #d1d5db; border-radius: 10px; font: inherit; font-size: 15px; background: #fff; color: var(--ink); }
    button { margin-top: 12px; min-height: 42px; padding: 9px 18px; border: none; border-radius: 10px; background: var(--blue); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
    .badge { display: inline-block; padding: 5px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; margin-bottom: 10px; }
    .badge.verified { background: var(--green-light); color: var(--green); }
    .badge.mismatch, .badge.error { background: var(--red-light); color: var(--red); }
    .badge.not_published, .badge.not_configured { background: #fffbeb; color: var(--amber); }
    .status-message { font-size: 14px; line-height: 1.6; }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; min-width: 560px; }
    th, td { text-align: left; vertical-align: top; padding: 11px 10px; border-top: 1px solid var(--border); font-size: 13px; overflow-wrap: anywhere; }
    th { border-top: none; font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .4px; }
    td.mono { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 12px; }
    .ok { color: var(--green); font-weight: 700; }
    .bad { color: var(--red); font-weight: 700; }
    .muted { color: var(--muted); font-size: 13px; line-height: 1.6; }
    a { color: var(--blue); overflow-wrap: anywhere; }
    .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 14px; font-size: 14px; }
    .error { background: var(--red-light); border: 1px solid #fecaca; color: var(--red); padding: 14px; border-radius: 12px; }
    @media (max-width: 600px) { .card { padding: 18px 14px; } h1 { font-size: 21px; } }
  </style>
</head>
<body>
<main class="wrap">
  <h1>Verify Election Record</h1>
  <p class="lead">
    This page compares the election record computed from the app database with the
    record published on the Sepolia test network. The chain stores only the election ID,
    Merkle root, ballot count and result hash. It contains no names, mobile numbers,
    voter IDs or ballots.
  </p>

  <section class="card">
    <form method="get" action="verify.php">
      <label for="election_id">Closed election</label>
      <select id="election_id" name="election_id" required>
        <?php if ($elections === []): ?>
          <option value="">No closed elections</option>
        <?php else: ?>
          <?php foreach ($elections as $election): ?>
            <option value="<?= (int) $election['id'] ?>"<?= (int) $election['id'] === $selectedId ? ' selected' : '' ?>>
              #<?= (int) $election['id'] ?> — <?= e((string) $election['title']) ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
      <button type="submit">Check record</button>
    </form>
  </section>

  <?php if ($error !== null): ?>
    <section class="card"><div class="error"><?= e($error) ?></div></section>
  <?php elseif ($export === null): ?>
    <section class="card"><p class="muted">No closed election to verify yet.</p></section>
  <?php else: ?>
    <section class="card">
      <span class="badge <?= e($status) ?>"><?= e($statusLabels[$status] ?? 'Unknown') ?></span>
      <p class="status-message"><?= e($comparison['message'] ?? '') ?></p>
      <div class="actions">
        <?php if ($txUrl !== null): ?>
          <a href="<?= e($txUrl) ?>" rel="noopener noreferrer" target="_blank">View publishing transaction</a>
        <?php endif; ?>
        <?php if ($addressUrl !== null): ?>
          <a href="<?= e($addressUrl) ?>" rel="noopener noreferrer" target="_blank">View contract on explorer</a>
        <?php endif; ?>
      </div>
    </section>

    <section class="card">
      <h2 style="font-size:17px;margin-bottom:14px">
        #<?= (int) $export['election_id'] ?> — <?= e($selectedTitle) ?>
      </h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th scope="col">Value</th><th scope="col">App database</th><th scope="col">Sepolia</th><th scope="col">Match</th></tr>
          </thead>
          <tbody>
            <tr>
              <td>Merkle root</td>
              <td class="mono"><?= e((string) $export['merkle_root']) ?></td>
              <td class="mono"><?= e((string) ($chain['merkle_root'] ?? '—')) ?></td>
              <td>
                <?php if (!isset($checks['merkle_root'])): ?>—
                <?php elseif ($checks['merkle_root']): ?><span class="ok">Match</span>
                <?php else: ?><span class="bad">Mismatch</span><?php endif; ?>
              </td>
            </tr>
            <tr>
              <td>Ballot count</td>
              <td><?= (int) $export['ballot_count'] ?></td>
              <td><?= $chain && $chain['ballot_count'] !== null ? (int) $chain['ballot_count'] : '—' ?></td>
              <td>
                <?php if (!isset($checks['ballot_count'])): ?>—
                <?php elseif ($checks['ballot_count']): ?><span class="ok">Match</span>
                <?php else: ?><span class="bad">Mismatch</span><?php endif; ?>
              </td>
            </tr>
            <tr>
              <td>Result hash</td>
              <td class="mono"><?= e((string) $export['result_hash']) ?></td>
              <td class="mono"><?= e((string) ($chain['result_hash'] ?? '—')) ?></td>
              <td>
                <?php if (!isset($checks['result_hash'])): ?>—
                <?php elseif ($checks['result_hash']): ?><span class="ok">Match</span>
                <?php else: ?><span class="bad">Mismatch</span><?php endif; ?>
              </td>
            </tr>
            <?php if ($chain && $chain['published']): ?>
              <tr>
                <td>Publisher</td>
                <td>—</td>
                <td class="mono"><?= e((string) $chain['publisher']) ?></td>
                <td>—</td>
              </tr>
              <tr>
                <td>Published at</td>
                <td>—</td>
                <td><?= e(gmdate('Y-m-d H:i:s', (int) $chain['published_at']) . ' UTC') ?></td>
                <td>—</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <p class="muted" style="margin-top:14px">
        A mismatch means the stored ballots or results changed after the record was published.
        An independent checker is available in <code>anchor/check.js</code>.
      </p>
    </section>
  <?php endif; ?>

  <p class="muted"><a href="index.php">Back to the voting site</a></p>
</main>
</body>
</html>
