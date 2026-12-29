# Election anchor on Sepolia

After an election closes, this tool records four public values on the Sepolia test network:

1. election ID
2. Merkle root of the stored ballots
3. ballot count
4. result hash

The contract allows one record per election. Only the authorised wallet can publish, and an existing record cannot be changed. If publishing fails, the election stays closed and you can run the same command again.

No names, mobile numbers, email addresses, voter IDs or ballot choices are sent to the contract. The leaf format uses only vote ID, candidate ID, election ID and vote time. Only the resulting root, count and result hash go on-chain.

**The web server never holds the publisher private key.** Publishing is a separate manual command run from a trusted computer.

## Files

- `contracts/ElectionAnchor.sol` — the Solidity contract.
- `scripts/deploy.js` — deploys the contract and prints the deployment block.
- `publish.js` — validates an export and publishes one record (dry run by default).
- `check.js` — standalone checker that reads the chain directly without the website.
- `lib/merkle.js` — canonical Merkle root and result hash, shared with the app export.
- `test/ElectionAnchor.test.js` — contract and helper tests, including unauthorised and repeat writes.
- `../evoting/src/merkle.php` — the same Merkle/result calculation for the app.
- `../evoting/bin/election_anchor_data.php` — exports one closed election's public data.
- `../evoting/verify.php` — public page that compares the app root with the on-chain root and links the transaction.

## Setup

```bash
cd anchor
npm ci
npm test
```

Contract tests run on the local Hardhat network and need no real wallet or network access after the Solidity compiler is cached.

## Deploy the contract (only when you are ready)

Use a test-only Sepolia wallet. Keep its private key in an environment variable or a local file that is not committed or stored on the web server.

```bash
cd anchor
export SEPOLIA_RPC_URL="https://your-sepolia-rpc.example"
export ANCHOR_PRIVATE_KEY="0x..."              # test-only wallet; never commit or paste in chat
export ANCHOR_PUBLISHER_ADDRESS="0x..."        # the authorised publisher wallet address
npx hardhat run scripts/deploy.js --network sepolia
```

The script prints the contract address and deployment block. Set these **read-only** values in `evoting/.env` on the web server:

```env
ANCHOR_RPC_URL=https://your-sepolia-rpc.example
ANCHOR_CONTRACT_ADDRESS=0x...
ANCHOR_CHAIN_ID=11155111
ANCHOR_DEPLOY_BLOCK=12345678
ANCHOR_EXPLORER_URL=https://sepolia.etherscan.io
```

Never put `ANCHOR_PRIVATE_KEY` or a wallet file on the web server.

## Publish a closed election

On the trusted computer, export the public election data from the app database:

```bash
php evoting/bin/anchor_data.php <election_id> > election-<election_id>.json
```

The export contains no voter names, mobile numbers, voter IDs or email addresses. It contains ballot rows with vote ID, candidate ID and vote time, plus aggregate results.

Validate the export and print the record (no transaction is sent):

```bash
node anchor/publish.js --input election-<election_id>.json
```

Publish it on Sepolia:

```bash
export SEPOLIA_RPC_URL="https://your-sepolia-rpc.example"
export ANCHOR_CONTRACT_ADDRESS="0x..."
export ANCHOR_PRIVATE_KEY="0x..."              # test-only publisher wallet
node anchor/publish.js --input election-<election_id>.json --send
```

The script:

- refuses an election that is not closed;
- recomputes the Merkle root, ballot count and result hash from the export;
- checks that the wallet is the authorised publisher;
- checks for an existing record before sending;
- checks the stored record again after confirmation;
- prints the transaction link.

You can also set `ANCHOR_PRIVATE_KEY_FILE` to a local file instead of `ANCHOR_PRIVATE_KEY`.

### If publishing fails

The app election state is not changed by this script. A failed transaction or a wrong wallet leaves the election closed and leaves no chain record. Fix the problem and run the same command again. If the transaction already succeeded before a connection error, the script detects the existing matching record and does not try to overwrite it. A different record for the same election is rejected by the contract.

## Verify on the website

Open:

```text
https://your-site/verify.php?election_id=<election_id>
```

The page recomputes the record from the app database and reads the on-chain record with read-only RPC calls. It shows:

- Verified when the Merkle root, ballot count and result hash all match;
- Mismatch when stored ballot data changed or values differ;
- Not published when the closed election has no chain record yet;
- a link to the publishing transaction and the contract on the Sepolia explorer.

The page never signs a transaction and has no wallet key.

## Standalone checker (no website trust)

Use `check.js` to read the chain directly:

```bash
export SEPOLIA_RPC_URL="https://your-sepolia-rpc.example"
export ANCHOR_CONTRACT_ADDRESS="0x..."
export ANCHOR_DEPLOY_BLOCK=12345678

node anchor/check.js --election-id <election_id>
```

To also verify an app export, pass `--input`:

```bash
php evoting/bin/anchor_data.php <election_id> > election-<election_id>.json
node anchor/check.js --election-id <election_id> --input election-<election_id>.json
```

The checker recomputes the Merkle root and result hash from the export's ballot rows and compares them with the on-chain record. It exits 0 on a match and 1 on a mismatch or missing record. If a stored ballot was changed after publishing, the recomputed root differs and the checker prints `FAILED`.

## Canonical hashing format

The PHP and Node code use the same format:

- Ballot leaf: `sha256("evoting-ballot-v1|<election_id>|<vote_id>|<candidate_id>|<voted_at_epoch>")`
- Pair node: `sha256(left_bytes || right_bytes)`, duplicating the last node when a level has an odd count
- Empty root: `sha256("evoting-merkle-v1|<election_id>|empty")`
- Result hash: `sha256("evoting-result-v1|<election_id>|<candidate_id>:<vote_count>|...")`, sorted by candidate ID

The canonical test vectors are checked in both `tests/php/AnchorTest.php` and `anchor/test/ElectionAnchor.test.js`.
