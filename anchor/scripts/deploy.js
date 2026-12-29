'use strict';

const hre = require('hardhat');

async function main() {
  const publisher = (process.env.ANCHOR_PUBLISHER_ADDRESS || '').trim();
  if (!/^0x[0-9a-fA-F]{40}$/.test(publisher)) {
    throw new Error('Set ANCHOR_PUBLISHER_ADDRESS to the authorised publisher wallet address.');
  }
  const [deployer] = await hre.ethers.getSigners();
  if (!deployer) {
    throw new Error('No deployer account. Set ANCHOR_PRIVATE_KEY for the trusted computer only.');
  }

  const Factory = await hre.ethers.getContractFactory('ElectionAnchor');
  const contract = await Factory.deploy(publisher);
  await contract.waitForDeployment();
  const address = await contract.getAddress();
  const deployment = await contract.deploymentTransaction();
  const receipt = deployment ? await deployment.wait() : null;

  console.log(`ElectionAnchor deployed at ${address}`);
  console.log(`Authorised publisher: ${publisher}`);
  if (receipt) {
    console.log(`Deployment block: ${receipt.blockNumber}`);
    console.log(`Deployment transaction: ${receipt.hash}`);
  }
  console.log('Set ANCHOR_CONTRACT_ADDRESS and ANCHOR_DEPLOY_BLOCK on the web server and CLI computer.');
}

main().catch((error) => {
  console.error(error.message || error);
  process.exitCode = 1;
});
