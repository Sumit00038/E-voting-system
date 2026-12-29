#!/usr/bin/env node
'use strict';

// Publishes one closed election record to the ElectionAnchor contract.
// The wallet private key is read from the environment only. It is never printed.
// Default mode is a dry run. Add --send to broadcast a transaction.

const fs = require('node:fs');
const { ethers } = require('ethers');
const { buildAnchorRecord, normalizeHex } = require('./lib/merkle');

const EXPLORER = (process.env.ANCHOR_EXPLORER_URL || 'https://sepolia.etherscan.io').replace(/\/+$/, '');

function usage() {
  console.log(`Usage:
  node publish.js --input <election-export.json> [--send] [--rpc-url <url>] [--contract <address>]

Environment for a real publication:
  SEPOLIA_RPC_URL          HTTPS RPC endpoint for Sepolia
  ANCHOR_CONTRACT_ADDRESS  Deployed ElectionAnchor contract address
  ANCHOR_PRIVATE_KEY       Test-only publisher wallet private key (never commit it)
  ANCHOR_PRIVATE_KEY_FILE  Optional file that contains the private key

Without --send the script only validates the export and prints the record.`);
}

function parseArgs(argv) {
  const args = { input: null, send: false, rpcUrl: null, contract: null };
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--input') args.input = argv[++i];
    else if (arg === '--send') args.send = true;
    else if (arg === '--rpc-url') args.rpcUrl = argv[++i];
    else if (arg === '--contract') args.contract = argv[++i];
    else if (arg === '--help' || arg === '-h') { usage(); process.exit(0); }
    else throw new Error(`Unknown argument: ${arg}`);
  }
  return args;
}

function readPrivateKey() {
  const fromFile = (process.env.ANCHOR_PRIVATE_KEY_FILE || '').trim();
  if (fromFile) {
    const value = fs.readFileSync(fromFile, 'utf8').trim();
    if (value) return value;
  }
  const fromEnv = (process.env.ANCHOR_PRIVATE_KEY || '').trim();
  if (fromEnv) return fromEnv;
  throw new Error('Set ANCHOR_PRIVATE_KEY or ANCHOR_PRIVATE_KEY_FILE on the trusted computer.');
}

function contractAddress(args) {
  const value = (args.contract || process.env.ANCHOR_CONTRACT_ADDRESS || '').trim();
  if (!/^0x[0-9a-fA-F]{40}$/.test(value)) {
    throw new Error('Set ANCHOR_CONTRACT_ADDRESS or pass --contract.');
  }
  return ethers.getAddress(value);
}

function rpcUrl(args) {
  const value = (args.rpcUrl || process.env.SEPOLIA_RPC_URL || '').trim();
  if (!value) throw new Error('Set SEPOLIA_RPC_URL or pass --rpc-url.');
  return value;
}

const ABI = [
  'function authorizedPublisher() view returns (address)',
  'function publish(uint256 electionId, bytes32 merkleRoot, uint64 ballotCount, bytes32 resultHash)',
  'function getRecord(uint256 electionId) view returns (bool exists, bytes32 merkleRoot, uint64 ballotCount, bytes32 resultHash, address publisher, uint64 publishedAt)',
  'function isPublished(uint256 electionId) view returns (bool)',
];

async function findPublishTx(provider, address, electionId, fromBlock) {
  const iface = new ethers.Interface(ABI);
  const topic = iface.getEvent('ElectionAnchored').topicHash;
  const electionTopic = ethers.zeroPadValue(ethers.toBeHex(electionId), 32);
  const latest = await provider.getBlockNumber();
  let start = Math.max(0, fromBlock);
  const step = 5000;
  for (let cursor = start; cursor <= latest; cursor += step) {
    const end = Math.min(latest, cursor + step - 1);
    const logs = await provider.getLogs({
      address,
      fromBlock: cursor,
      toBlock: end,
      topics: [topic, electionTopic],
    });
    if (logs.length > 0) return logs[logs.length - 1].transactionHash;
  }
  return null;
}

async function main() {
  const args = parseArgs(process.argv.slice(2));
  if (!args.input) {
    usage();
    throw new Error('--input is required.');
  }
  const exportData = JSON.parse(fs.readFileSync(args.input, 'utf8'));
  const record = buildAnchorRecord(exportData);

  if (!record.closed) {
    throw new Error(`Election ${record.electionId} is not closed. Only a closed election can be anchored.`);
  }

  console.log(`Election: ${record.electionId} (${record.title})`);
  console.log(`Merkle root:  ${record.merkleRoot}`);
  console.log(`Ballot count: ${record.ballotCount}`);
  console.log(`Result hash:  ${record.resultHash}`);

  if (!args.send) {
    console.log('\nDry run only. Re-run with --send to publish this record on Sepolia.');
    return;
  }

  const key = readPrivateKey();
  const address = contractAddress(args);
  const provider = new ethers.JsonRpcProvider(rpcUrl(args));
  const wallet = new ethers.Wallet(key, provider);
  const contract = new ethers.Contract(address, ABI, wallet);

  const authorized = await contract.authorizedPublisher();
  if (ethers.getAddress(authorized).toLowerCase() !== wallet.address.toLowerCase()) {
    throw new Error(`This wallet (${wallet.address}) is not the authorised publisher (${authorized}).`);
  }

  const existing = await contract.getRecord(record.electionId);
  if (existing.exists) {
    const same = normalizeHex(existing.merkleRoot) === record.merkleRoot
      && Number(existing.ballotCount) === record.ballotCount
      && normalizeHex(existing.resultHash) === record.resultHash;
    console.log(`\nAlready published on-chain at block ${existing.publishedAt}.`);
    if (same) {
      console.log('The existing record matches this export. Nothing to send.');
      const deployBlock = Number(process.env.ANCHOR_DEPLOY_BLOCK || 0);
      try {
        const txHash = await findPublishTx(provider, address, record.electionId, deployBlock);
        if (txHash) console.log(`Transaction: ${EXPLORER}/tx/${txHash}`);
      } catch (_) {
        // A missing transaction lookup does not change the published state.
      }
      return;
    }
    throw new Error('A different record is already published. The contract does not allow overwriting.');
  }

  console.log('\nSending publish transaction on Sepolia ...');
  const tx = await contract.publish(record.electionId, record.merkleRoot, record.ballotCount, record.resultHash);
  console.log(`Transaction sent: ${tx.hash}`);
  const receipt = await tx.wait();
  console.log(`Confirmed in block ${receipt.blockNumber}.`);

  const stored = await contract.getRecord(record.electionId);
  const ok = stored.exists
    && normalizeHex(stored.merkleRoot) === record.merkleRoot
    && Number(stored.ballotCount) === record.ballotCount
    && normalizeHex(stored.resultHash) === record.resultHash;
  if (!ok) throw new Error('On-chain record did not match after confirmation.');

  console.log(`Verified on-chain record. ${EXPLORER}/tx/${receipt.hash}`);
  console.log('The election stays closed. If this script is run again, the contract rejects an overwrite.');
}

main().catch((error) => {
  console.error(`Publish failed: ${error.message || error}`);
  console.error('The election stays closed. Fix the problem and run the same command again.');
  process.exitCode = 1;
});
