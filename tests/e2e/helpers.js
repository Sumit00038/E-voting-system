const { expect } = require('@playwright/test');
const mysql = require('mysql2/promise');

const PASSWORD = 'TestPass123!';

const VOTER_A = 101;
const VOTER_B = 102;
const VOTER_C = 103;
const VOTER_D = 104;
const VOTER_E = 106;
const VOTER_F = 107;
const VOTER_UNAPPROVED = 105;
const GROUP_ADMIN = 201;

const ELECTION_OPEN = 401;
const ELECTION_UPCOMING = 402;
const ELECTION_ENDED = 403;
const ELECTION_CLOSED = 404;

const CANDIDATE_OPEN_A = 501;
const CANDIDATE_OPEN_B = 502;
const CANDIDATE_UPCOMING = 503;
const CANDIDATE_ENDED = 504;
const CANDIDATE_CLOSED = 505;

const MOBILE = {
  [VOTER_A]: '9000000001',
  [VOTER_B]: '9000000002',
  [VOTER_C]: '9000000003',
  [VOTER_D]: '9000000004',
  [VOTER_E]: '9000000006',
  [VOTER_F]: '9000000007',
  [VOTER_UNAPPROVED]: '9000000005',
  [GROUP_ADMIN]: '9000000010',
};

async function dbConnection() {
  return mysql.createConnection({
    host: process.env.TEST_DB_HOST || '127.0.0.1',
    port: Number(process.env.TEST_DB_PORT || 3306),
    user: process.env.TEST_DB_USER || 'root',
    password: process.env.TEST_DB_PASS || '',
    database: process.env.TEST_DB_NAME || 'voting_test',
  });
}

async function dbQuery(sql, params = []) {
  const conn = await dbConnection();
  try {
    const [rows] = await conn.execute(sql, params);
    return rows;
  } finally {
    await conn.end();
  }
}

async function voteCountForVoter(voterId) {
  const rows = await dbQuery('SELECT COUNT(*) AS c FROM votes WHERE voter_id = ?', [voterId]);
  return Number(rows[0].c);
}

async function allCandidateVoteCounts() {
  const rows = await dbQuery('SELECT id, vote_count FROM candidates ORDER BY id');
  return Object.fromEntries(rows.map((r) => [Number(r.id), Number(r.vote_count)]));
}

async function login(page, voterId, role = 1) {
  await page.goto('/index.php');
  await page.locator(`.role-tab:nth-child(${role})`).click();
  await page.fill('#loginMobile', MOBILE[voterId]);
  await page.fill('#loginPassword', PASSWORD);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.locator('button[type=submit]').click(),
  ]);
}

async function loginAsVoter(page, voterId) {
  await login(page, voterId, 1);
  await page.waitForURL('**/voter/dashboard.php');
  await expect(page.locator('#sideName')).not.toHaveText('Loading…');
}

async function csrfToken(page) {
  return page.locator('input[name="csrf_token"]').first().inputValue();
}

async function addVirtualAuthenticator(page) {
  const client = await page.context().newCDPSession(page);
  await client.send('WebAuthn.enable', { enableUI: false });
  const result = await client.send('WebAuthn.addVirtualAuthenticator', {
    options: {
      protocol: 'ctap2',
      transport: 'internal',
      hasResidentKey: true,
      hasUserVerification: true,
      isUserVerified: true,
      automaticPresenceSimulation: true,
    },
  });
  return { client, authenticatorId: result.authenticatorId };
}

async function registerPasskey(page, voterId) {
  const auth = await addVirtualAuthenticator(page);
  await loginAsVoter(page, voterId);
  await page.locator('.nav-item').nth(1).click();
  await expect(page.locator('#fpBtn')).toBeEnabled();
  await page.locator('#fpBtn').click();
  await expect(page.locator('#passkeyMsg')).toContainText('Passkey set up successfully', { timeout: 20000 });
  await expect(page.locator('#statFP')).toContainText('Ready');
  return auth;
}

/** Create a WebAuthn assertion using the page's virtual authenticator. */
async function getAssertion(page, candidateId) {
  return page.evaluate(async (candidateId) => {
    const token = document.querySelector('input[name="csrf_token"]').value;
    const chRes = await fetch('../api/webauthn/auth_challenge.php', {
      method: 'POST',
      headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
      body: '{}',
    });
    const options = await chRes.json();
    if (!chRes.ok || options.error || options.message) {
      return { ok: false, stage: 'challenge', status: chRes.status, body: options };
    }
    options.challenge = base64urlToBuffer(options.challenge);
    options.allowCredentials = (options.allowCredentials || []).map((c) => ({
      ...c,
      id: base64urlToBuffer(c.id),
    }));
    let assertion;
    try {
      assertion = await navigator.credentials.get({ publicKey: options });
    } catch (error) {
      return { ok: false, stage: 'webauthn', error: `${error.name}: ${error.message}` };
    }
    const payload = credentialToJSON(assertion);
    payload.candidate_id = candidateId;
    return { ok: true, csrf: token, payload };
  }, candidateId);
}

/** Replace the saved challenge in the session without using the old assertion. */
async function replaceChallenge(page) {
  return page.evaluate(async () => {
    const token = document.querySelector('input[name="csrf_token"]').value;
    const res = await fetch('../api/webauthn/auth_challenge.php', {
      method: 'POST',
      headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
      body: '{}',
    });
    return { status: res.status, body: await res.json() };
  });
}

/** Send the same assertion once or twice at the same time. */
async function submitAssertion(page, assertion, times = 1) {
  return page.evaluate(async ({ payload, csrf, times }) => {
    const sends = Array.from({ length: times }, () =>
      fetch('../api/webauthn/auth_verify.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      }).then(async (res) => ({ status: res.status, body: await res.json() }))
        .catch((error) => ({ status: 0, body: { success: false, message: error.message } }))
    );
    return Promise.all(sends);
  }, { payload: assertion.payload, csrf: assertion.csrf, times });
}

/** A complete vote through the real dashboard buttons and virtual authenticator. */
async function voteThroughUi(page, candidateName) {
  const card = page.locator('.candidate-card', { hasText: candidateName }).first();
  await expect(card).toBeVisible();
  await card.click();
  await expect(page.locator('#voteAction')).toBeVisible();
  await page.locator('#voteBtn').click();
  await expect(page.locator('#modalTitle')).toHaveText('Confirm your vote');
  await page.locator('#modalActions button', { hasText: 'Confirm vote' }).click();
  await expect(page.locator('#modalTitle')).toHaveText('Verify your passkey');
  await page.locator('#modalActions button', { hasText: 'Continue with passkey' }).click();
  await expect(page.locator('#modalTitle')).toHaveText('Vote cast', { timeout: 20000 });
}

module.exports = {
  PASSWORD,
  VOTER_A, VOTER_B, VOTER_C, VOTER_D, VOTER_E, VOTER_F, VOTER_UNAPPROVED, GROUP_ADMIN,
  ELECTION_OPEN, ELECTION_UPCOMING, ELECTION_ENDED, ELECTION_CLOSED,
  CANDIDATE_OPEN_A, CANDIDATE_OPEN_B, CANDIDATE_UPCOMING, CANDIDATE_ENDED, CANDIDATE_CLOSED,
  MOBILE,
  dbQuery,
  voteCountForVoter,
  allCandidateVoteCounts,
  login,
  loginAsVoter,
  csrfToken,
  addVirtualAuthenticator,
  registerPasskey,
  getAssertion,
  replaceChallenge,
  submitAssertion,
  voteThroughUi,
};
