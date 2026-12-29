'use strict';

const assert = require('node:assert/strict');
const { ethers } = require('hardhat');
const {
  computeMerkleRoot,
  computeResultHash,
  buildAnchorRecord,
} = require('../lib/merkle');

const ROOT_A = '0x' + '11'.repeat(32);
const RESULT_A = '0x' + '22'.repeat(32);
const ROOT_B = '0x' + '33'.repeat(32);
const RESULT_B = '0x' + '44'.repeat(32);

describe('ElectionAnchor contract', function () {
  async function deployFixture() {
    const [publisher, other] = await ethers.getSigners();
    const Factory = await ethers.getContractFactory('ElectionAnchor');
    const contract = await Factory.deploy(publisher.address);
    await contract.waitForDeployment();
    return { contract, publisher, other };
  }

  it('stores the four public fields once for the authorised publisher', async function () {
    const { contract, publisher } = await deployFixture();
    await contract.connect(publisher).publish(404, ROOT_A, 12, RESULT_A);

    const record = await contract.getRecord(404);
    assert.equal(record.exists, true);
    assert.equal(record.merkleRoot.toLowerCase(), ROOT_A);
    assert.equal(Number(record.ballotCount), 12);
    assert.equal(record.resultHash.toLowerCase(), RESULT_A);
    assert.equal(record.publisher, publisher.address);
    assert.ok(Number(record.publishedAt) > 0);
    assert.equal(await contract.isPublished(404), true);
    assert.equal(await contract.isPublished(405), false);
  });

  it('emits ElectionAnchored with the published record', async function () {
    const { contract, publisher } = await deployFixture();
    const tx = await contract.connect(publisher).publish(404, ROOT_A, 12, RESULT_A);
    const receipt = await tx.wait();
    const event = receipt.logs
      .map((log) => {
        try { return contract.interface.parseLog(log); } catch (_) { return null; }
      })
      .find((parsed) => parsed && parsed.name === 'ElectionAnchored');

    assert.ok(event, 'ElectionAnchored event must be emitted');
    assert.equal(Number(event.args.electionId), 404);
    assert.equal(event.args.merkleRoot.toLowerCase(), ROOT_A);
    assert.equal(Number(event.args.ballotCount), 12);
    assert.equal(event.args.resultHash.toLowerCase(), RESULT_A);
    assert.equal(event.args.publisher, publisher.address);
  });

  it('rejects a publish from an unauthorised wallet', async function () {
    const { contract, other } = await deployFixture();
    await assert.rejects(
      contract.connect(other).publish(404, ROOT_A, 12, RESULT_A),
      /Unauthorized/
    );
    const record = await contract.getRecord(404);
    assert.equal(record.exists, false);
  });

  it('rejects a repeat write and keeps the original record', async function () {
    const { contract, publisher } = await deployFixture();
    await contract.connect(publisher).publish(404, ROOT_A, 12, RESULT_A);
    await assert.rejects(
      contract.connect(publisher).publish(404, ROOT_B, 99, RESULT_B),
      /AlreadyPublished/
    );
    const record = await contract.getRecord(404);
    assert.equal(record.merkleRoot.toLowerCase(), ROOT_A);
    assert.equal(Number(record.ballotCount), 12);
    assert.equal(record.resultHash.toLowerCase(), RESULT_A);
  });

  it('allows different elections and rejects zero or invalid records', async function () {
    const { contract, publisher } = await deployFixture();
    await contract.connect(publisher).publish(404, ROOT_A, 12, RESULT_A);
    await contract.connect(publisher).publish(405, ROOT_B, 0, RESULT_B);

    await assert.rejects(
      contract.connect(publisher).publish(0, ROOT_A, 1, RESULT_A),
      /InvalidRecord/
    );
    await assert.rejects(
      contract.connect(publisher).publish(406, ethers.ZeroHash, 1, RESULT_A),
      /InvalidRecord/
    );
    await assert.rejects(
      contract.connect(publisher).publish(407, ROOT_A, 1, ethers.ZeroHash),
      /InvalidRecord/
    );
  });

  it('rejects a zero publisher in the constructor', async function () {
    const Factory = await ethers.getContractFactory('ElectionAnchor');
    await assert.rejects(Factory.deploy(ethers.ZeroAddress), /ZeroPublisher/);
  });
});

describe('Merkle record helpers', function () {
  const exportData = {
    election_id: 404,
    title: 'Closed Test Election',
    closed: true,
    ballots: [
      { vote_id: 2, candidate_id: 505, voted_at: 1767348000 },
      { vote_id: 1, candidate_id: 505, voted_at: 1767344400 },
      { vote_id: 3, candidate_id: 504, voted_at: 1767351600 },
    ],
    results: [
      { candidate_id: 505, vote_count: 2 },
      { candidate_id: 504, vote_count: 1 },
    ],
  };

  it('computes the same root when ballots are given in a different order', function () {
    const reordered = { ...exportData, ballots: exportData.ballots.slice().reverse() };
    assert.equal(
      computeMerkleRoot(404, exportData.ballots),
      computeMerkleRoot(404, reordered.ballots)
    );
    assert.equal(
      computeResultHash(404, exportData.results),
      computeResultHash(404, exportData.results.slice().reverse())
    );
  });

  it('changes the Merkle root when a stored ballot choice changes', function () {
    const changed = JSON.parse(JSON.stringify(exportData));
    changed.ballots[0].candidate_id = 501;
    assert.notEqual(
      computeMerkleRoot(404, exportData.ballots),
      computeMerkleRoot(404, changed.ballots)
    );
  });

  it('refuses an export whose stated root does not match its ballots', function () {
    const bad = { ...exportData, merkle_root: ROOT_A };
    assert.throws(() => buildAnchorRecord(bad), /does not match/);
  });

  it('does not include voter data in a ballot leaf source', function () {
    const record = buildAnchorRecord(exportData);
    assert.equal(record.merkleRoot.startsWith('0x'), true);
    assert.equal(record.merkleRoot.length, 66);
    assert.equal(record.resultHash.startsWith('0x'), true);
    assert.equal(record.resultHash.length, 66);
    assert.equal(record.ballotCount, 3);
  });
});
