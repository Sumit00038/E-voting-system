#!/usr/bin/env node
'use strict';

// Standalone checker. It reads the record from the blockchain directly, so it
// does not depend on the E-Voting website. Optionally recomputes the record
// from an app export and reports a match or mismatch.

const fs = require('node:fs');
const { ethers } = require('ethers');
const { buildAnchorRecord, normalizeHex } = require('./lib/merkle');

const EXPLORER = (process.env.ANCHOR_EXPLORER_URL || 'https://sepolia.etherscan.io').replace(/\/+$/, '');

const ABI = [
  'function getRecord(uint256 electionId) view returns (bool exists, bytes32 merkleRoot, uint64 ballotCount, bytes32 resultHash, address publisher, uint64 publishedAt)',
  'event ElectionAnchored(uint256 indexed electionId, bytes32 merkleRoot, uint64 ballotCount, bytes32 resultHash, address indexed publisher, uint64 publishedAt)',
];

function usage() {
  console.log(`Usage:
  node check.js --election-id <id> [--input <election-export.json>] [--rpc-url <url>] [--contract <address>]

Environment:
  SEPOLIA_RPC_URL          HTTPS RPC endpoint for Sepolia
  ANCHOR_CONTRACT_ADDRESS  Deployed ElectionAnchor contract address
  ANCHOR_DEPLOY_BLOCK      Optional deployment block, for the transaction link

Without --input the script prints the on-chain record. With --input it
recomputes the Merkle root and result hash from the export and exits non-zero
when they do not match the chain.`);
}

function parseArgs(argv) {
  const args = { electionId: null, input: null, rpcUrl: null, contract: null };
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '--election-id') args.electionId = Number(argv[++i]);
    else if (arg === '--input') args.input = argv[++i];
    else if (arg === '--rpc-url') args.rpcUrl = argv[++i];
    else if (arg === '--contract') args.contract = argv[++i];
    else if (arg === '--help' || arg === '-h') { usage(); process.exit(0); }
    else throw new Error(`Unknown argument: ${arg}`);
  }
  return args;
}

async function findPublishTx(provider, address, electionId, fromBlock) {
  const iface = new ethers.Interface(ABI);
  const topic = iface.getEvent('ElectionAnchored').topicHash;
  const electionTopic = ethers.zeroPadValue(ethers.toBeHex(electionId), 32);
  const latest = await provider.getBlockNumber();
  const start = Math.max(0, fromBlock);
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

function compare(expected, chain) {
  const checks = [];
  if (normalizeHex(expected.merkleRoot) !== normalizeHex(chain.merkleRoot)) checks.push('Merkle root differs');
  if (Number(expected.ballotCount) !== Number(chain.ballotCount)) checks.push('Ballot count differs');
  if (normalizeHex(expected.resultHash) !== normalizeHex(chain.resultHash)) checks.push('Result hash differs');
  return checks;
}

async function main() {
  const args = parseArgs(process.argv.slice(2));
  if (!Number.isSafeInteger(args.electionId) || args.electionId <= 0) {
    usage();
    throw new Error('--election-id is required.');
  }
  const rpc = (args.rpcUrl || process.env.SEPOLIA_RPC_URL || '').trim();
  const addressRaw = (args.contract || process.env.ANCHOR_CONTRACT_ADDRESS || '').trim();
  if (!rpc) throw new Error('Set SEPOLIA_RPC_URL or pass --rpc-url.');
  if (!/^0x[0-9a-fA-F]{40}$/.test(addressRaw)) {
    throw new Error('Set ANCHOR_CONTRACT_ADDRESS or pass --contract.');
  }
  const address = ethers.getAddress(addressRaw);

  let expected = null;
  if (args.input) {
    const exportData = JSON.parse(fs.readFileSync(args.input, 'utf8'));
    expected = buildAnchorRecord(exportData);
    if (expected.electionId !== args.electionId) {
      throw new Error('The export election_id does not match --election-id.');
    }
    if (!expected.closed) throw new Error('The export election is not closed.');
  }

  const provider = new ethers.JsonRpcProvider(rpc);
  const contract = new ethers.Contract(address, ABI, provider);
  const record = await contract.getRecord(args.electionId);

  console.log(`Contract: ${address}`);
  if (!record.exists) {
    console.log(`Election ${args.electionId}: no published record.`);
    process.exitCode = 1;
    return;
  }

  const chain = {
    merkleRoot: normalizeHex(record.merkleRoot),
    ballotCount: Number(record.ballotCount),
    resultHash: normalizeHex(record.resultHash),
    publisher: record.publisher,
    publishedAt: Number(record.publishedAt),
  };

  console.log(`Election ${args.electionId}: PUBLISHED`);
  console.log(`Merkle root:  ${chain.merkleRoot}`);
  console.log(`Ballot count: ${chain.ballotCount}`);
  console.log(`Result hash:  ${chain.resultHash}`);
  console.log(`Publisher:    ${chain.publisher}`);
  console.log(`Published at: ${new Date(chain.publishedAt * 1000).toISOString()}`);

  try {
    const deployBlock = Number(process.env.ANCHOR_DEPLOY_BLOCK || 0);
    const txHash = await findPublishTx(provider, address, args.electionId, deployBlock);
    if (txHash) console.log(`Transaction:  ${EXPLORER}/tx/${txHash}`);
  } catch (_) {
    // The published record is still valid when log lookup is unavailable.
  }

  if (!expected) {
    console.log('No export file supplied. Only the on-chain record was read.');
    return;
  }

  console.log('\nComparing recomputed app export with the on-chain record:');
  const differences = compare(expected, chain);
  if (differences.length === 0) {
    console.log('VERIFIED: all values match.');
  } else {
    console.log('FAILED: the stored election data differs from the published record.');
    for (const difference of differences) console.log(`- ${difference}`);
    process.exitCode = 1;
  }
}

main().catch((error) => {
  console.error(`Check failed: ${error.message || error}`);
  process.exitCode = 1;
});
