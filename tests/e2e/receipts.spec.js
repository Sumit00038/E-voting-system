const { test } = require('@playwright/test');

// These tests are blocked until the secret-ballot and receipt code is present in the repository.
test.describe('Rules 8 and 9: receipts and Merkle root', () => {
  test('a valid receipt passes and a fake receipt fails', async () => {
    test.skip(true, 'Blocked: no encrypted ballot, receipt, Merkle tree or receipt checker exists in this repository.');
  });

  test('changing a ballot after closing breaks verification', async () => {
    test.skip(true, 'Blocked: no encrypted ballot, published root or receipt verification exists in this repository.');
  });

  test('failed vote saves neither participation nor ballot row (secret-ballot tables)', async () => {
    test.skip(true, 'Blocked: no election_participation or ballots tables exist in this repository.');
  });
});
