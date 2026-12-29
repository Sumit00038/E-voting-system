'use strict';

const crypto = require('node:crypto');

// Canonical format shared with evoting/src/merkle.php.
// A ballot leaf never contains a voter ID, name, mobile number or email.
const BALLOT_PREFIX = 'evoting-ballot-v1';
const MERKLE_PREFIX = 'evoting-merkle-v1';
const RESULT_PREFIX = 'evoting-result-v1';

function sha256(data) {
  return crypto.createHash('sha256').update(data).digest();
}

function toHex(buffer) {
  return '0x' + buffer.toString('hex');
}

function normalizeHex(value) {
  const text = String(value || '').trim().toLowerCase();
  if (!/^0x[0-9a-f]{64}$/.test(text)) {
    throw new Error('Expected a 32-byte hex value (0x followed by 64 hex characters).');
  }
  return text;
}

function intField(value, name) {
  const number = Number(value);
  if (!Number.isSafeInteger(number) || number < 0) {
    throw new Error(`Invalid ${name}.`);
  }
  return String(number);
}

function ballotLeaf(electionId, ballot) {
  const line = [
    BALLOT_PREFIX,
    intField(electionId, 'election_id'),
    intField(ballot.vote_id, 'vote_id'),
    intField(ballot.candidate_id, 'candidate_id'),
    intField(ballot.voted_at, 'voted_at'),
  ].join('|');
  return sha256(Buffer.from(line, 'utf8'));
}

function merkleRootFromLeaves(electionId, leaves) {
  if (leaves.length === 0) {
    return toHex(sha256(Buffer.from(`${MERKLE_PREFIX}|${intField(electionId, 'election_id')}|empty`, 'utf8')));
  }
  let level = leaves.slice();
  while (level.length > 1) {
    const next = [];
    for (let i = 0; i < level.length; i += 2) {
      const left = level[i];
      const right = i + 1 < level.length ? level[i + 1] : left;
      next.push(sha256(Buffer.concat([left, right])));
    }
    level = next;
  }
  return toHex(level[0]);
}

function computeMerkleRoot(electionId, ballots) {
  if (!Array.isArray(ballots)) {
    throw new Error('Ballots must be an array.');
  }
  const sorted = ballots.slice().sort((a, b) => Number(a.vote_id) - Number(b.vote_id));
  const leaves = sorted.map((ballot) => ballotLeaf(electionId, ballot));
  return merkleRootFromLeaves(electionId, leaves);
}

function computeResultHash(electionId, results) {
  if (!Array.isArray(results)) {
    throw new Error('Results must be an array.');
  }
  const sorted = results
    .slice()
    .sort((a, b) => Number(a.candidate_id) - Number(b.candidate_id))
    .map((row) => `${intField(row.candidate_id, 'candidate_id')}:${intField(row.vote_count, 'vote_count')}`);
  const line = `${RESULT_PREFIX}|${intField(electionId, 'election_id')}|${sorted.join('|')}`;
  return toHex(sha256(Buffer.from(line, 'utf8')));
}

/**
 * Recompute the public record from an app export. No voter data is present in
 * the export or in the record.
 */
function buildAnchorRecord(exportData) {
  if (!exportData || typeof exportData !== 'object') {
    throw new Error('Export data must be a JSON object.');
  }
  const electionId = Number(exportData.election_id);
  if (!Number.isSafeInteger(electionId) || electionId <= 0) {
    throw new Error('Export has an invalid election_id.');
  }
  const ballots = Array.isArray(exportData.ballots) ? exportData.ballots : [];
  const results = Array.isArray(exportData.results) ? exportData.results : [];
  const merkleRoot = computeMerkleRoot(electionId, ballots);
  const resultHash = computeResultHash(electionId, results);
  const ballotCount = ballots.length;

  if (exportData.merkle_root && normalizeHex(exportData.merkle_root) !== merkleRoot) {
    throw new Error('The export merkle_root does not match the recomputed Merkle root.');
  }
  if (exportData.result_hash && normalizeHex(exportData.result_hash) !== resultHash) {
    throw new Error('The export result_hash does not match the recomputed result hash.');
  }
  if (exportData.ballot_count !== undefined && Number(exportData.ballot_count) !== ballotCount) {
    throw new Error('The export ballot_count does not match the recomputed ballot count.');
  }

  return {
    electionId,
    title: String(exportData.title || `Election ${electionId}`),
    closed: exportData.closed === true,
    merkleRoot,
    ballotCount,
    resultHash,
  };
}

module.exports = {
  BALLOT_PREFIX,
  MERKLE_PREFIX,
  RESULT_PREFIX,
  normalizeHex,
  ballotLeaf,
  merkleRootFromLeaves,
  computeMerkleRoot,
  computeResultHash,
  buildAnchorRecord,
};
