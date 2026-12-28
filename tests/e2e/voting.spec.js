const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test.describe('Rule 1: one vote per voter', () => {
  test('a voter can vote once through the UI and a second vote is rejected', async ({ page }) => {
    await h.registerPasskey(page, h.VOTER_A);
    await page.locator('.nav-item').nth(0).click();

    await h.voteThroughUi(page, 'Candidate Alpha');
    await page.locator('#modalActions button', { hasText: 'Close' }).click();
    await expect(page.locator('#alreadyVoted')).toBeVisible();
    expect(await h.voteCountForVoter(h.VOTER_A)).toBe(1);

    const second = await h.getAssertion(page, h.CANDIDATE_OPEN_B);
    expect(second.ok, JSON.stringify(second)).toBe(true);
    const [result] = await h.submitAssertion(page, second, 1);
    expect(result.body.success).toBe(false);
    expect(result.body.message).toMatch(/already voted/i);
    expect(result.body.message).not.toMatch(/Passkey verification failed/i);
    expect(await h.voteCountForVoter(h.VOTER_A)).toBe(1);
    const counts = await h.allCandidateVoteCounts();
    expect(counts[h.CANDIDATE_OPEN_A]).toBeGreaterThanOrEqual(1);
  });

  test('two vote requests at the same time save only one ballot', async ({ page }) => {
    await h.registerPasskey(page, h.VOTER_B);
    const assertion = await h.getAssertion(page, h.CANDIDATE_OPEN_A);
    expect(assertion.ok, JSON.stringify(assertion)).toBe(true);

    const before = await h.allCandidateVoteCounts();
    const results = await h.submitAssertion(page, assertion, 2);
    const successes = results.filter((r) => r.body.success === true);
    expect(successes).toHaveLength(1);
    expect(results.filter((r) => r.body.success !== true)).toHaveLength(1);

    expect(await h.voteCountForVoter(h.VOTER_B)).toBe(1);
    const after = await h.allCandidateVoteCounts();
    expect(after[h.CANDIDATE_OPEN_A] - before[h.CANDIDATE_OPEN_A]).toBe(1);
  });
});

test.describe('Rule 2: election time window', () => {
  test('voting before opening, after ending, or in a closed election is rejected', async ({ page }) => {
    await h.registerPasskey(page, h.VOTER_C);
    const before = await h.allCandidateVoteCounts();

    const attempts = [
      { candidate: h.CANDIDATE_UPCOMING, message: /not active|closed/i },
      { candidate: h.CANDIDATE_ENDED, message: /not active|closed/i },
      { candidate: h.CANDIDATE_CLOSED, message: /not active/i },
    ];

    for (const attempt of attempts) {
      const assertion = await h.getAssertion(page, attempt.candidate);
      expect(assertion.ok, JSON.stringify(assertion)).toBe(true);
      const [result] = await h.submitAssertion(page, assertion, 1);
      expect(result.body.success, `candidate ${attempt.candidate}`).toBe(false);
      expect(result.body.message).toMatch(attempt.message);
    }

    expect(await h.voteCountForVoter(h.VOTER_C)).toBe(0);
    expect(await h.allCandidateVoteCounts()).toEqual(before);
  });
});

test.describe('Rule 4: challenge rules', () => {
  test('a wrong challenge is rejected and a used challenge cannot be replayed', async ({ page }) => {
    await h.registerPasskey(page, h.VOTER_E);

    // Create a valid assertion for challenge A, then replace the session challenge with B.
    const oldAssertion = await h.getAssertion(page, h.CANDIDATE_OPEN_A);
    expect(oldAssertion.ok, JSON.stringify(oldAssertion)).toBe(true);
    const replaced = await h.replaceChallenge(page);
    expect(replaced.status).toBe(200);

    const [wrong] = await h.submitAssertion(page, oldAssertion, 1);
    expect(wrong.body.success).toBe(false);
    expect(await h.voteCountForVoter(h.VOTER_E)).toBe(0);

    // A fresh challenge succeeds once, then the same assertion is rejected.
    const valid = await h.getAssertion(page, h.CANDIDATE_OPEN_A);
    expect(valid.ok, JSON.stringify(valid)).toBe(true);
    const [first] = await h.submitAssertion(page, valid, 1);
    expect(first.body.success).toBe(true);
    expect(await h.voteCountForVoter(h.VOTER_E)).toBe(1);

    const [replay] = await h.submitAssertion(page, valid, 1);
    expect(replay.body.success).toBe(false);
    expect(replay.body.message).toMatch(/expired|already voted/i);
    expect(await h.voteCountForVoter(h.VOTER_E)).toBe(1);
  });
});

test.describe('Rule 10: failed vote writes nothing', () => {
  test('a failed vote saves no vote row and does not change vote_count', async ({ page }) => {
    await h.registerPasskey(page, h.VOTER_F);
    const before = await h.allCandidateVoteCounts();

    // Pass WebAuthn, then fail at candidate validation.
    const assertion = await h.getAssertion(page, 999999);
    expect(assertion.ok, JSON.stringify(assertion)).toBe(true);
    const [result] = await h.submitAssertion(page, assertion, 1);
    expect(result.body.success).toBe(false);
    expect(result.body.message).toMatch(/Invalid candidate/i);

    expect(await h.voteCountForVoter(h.VOTER_F)).toBe(0);
    expect(await h.allCandidateVoteCounts()).toEqual(before);
  });
});
