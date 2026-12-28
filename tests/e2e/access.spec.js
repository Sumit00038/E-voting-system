const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test.describe('Rule 3: blocked voters', () => {
  test('an unapproved voter cannot sign in or reach the voter dashboard', async ({ page }) => {
    await h.login(page, h.VOTER_UNAPPROVED, 1);
    await expect(page).toHaveURL(/index\.php/);
    await expect(page.locator('.alert')).toContainText('waiting for approval');

    await page.goto('/voter/dashboard.php');
    await expect(page).toHaveURL(/index\.php/);
    expect(await h.voteCountForVoter(h.VOTER_UNAPPROVED)).toBe(0);
  });

  test('a voter without a passkey is blocked from voting', async ({ page }) => {
    await h.loginAsVoter(page, h.VOTER_D);
    await expect(page.locator('#passkeyNotice')).toBeVisible();
    await expect(page.locator('#passkeySetupBtn')).toContainText('Set up passkey first');

    const challenge = await page.evaluate(async () => {
      const token = document.querySelector('input[name="csrf_token"]').value;
      const res = await fetch('../api/webauthn/auth_challenge.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
        body: '{}',
      });
      return { status: res.status, body: await res.json() };
    });
    expect(challenge.status).toBe(400);
    expect(challenge.body.message).toMatch(/No passkey set up/i);

    // Clicking vote without a passkey opens passkey setup instead of voting.
    await page.locator('.candidate-card', { hasText: 'Candidate Alpha' }).first().click();
    await expect(page.locator('#voteBtn')).toBeVisible();
    await page.locator('#voteBtn').click();
    await expect(page.locator('#passkeyView')).toHaveClass(/active/);
    await expect(page.locator('#fpModal')).not.toHaveClass(/open/);
    expect(await h.voteCountForVoter(h.VOTER_D)).toBe(0);
  });
});
