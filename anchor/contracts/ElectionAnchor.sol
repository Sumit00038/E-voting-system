// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

/// @title ElectionAnchor
/// @notice Stores one immutable public record for each closed election.
/// @dev Only the authorised publisher wallet can publish. A record cannot be overwritten.
contract ElectionAnchor {
    struct Record {
        bytes32 merkleRoot;
        uint64 ballotCount;
        bytes32 resultHash;
        address publisher;
        uint64 publishedAt;
        bool exists;
    }

    address public immutable authorizedPublisher;

    mapping(uint256 => Record) private _records;

    event ElectionAnchored(
        uint256 indexed electionId,
        bytes32 merkleRoot,
        uint64 ballotCount,
        bytes32 resultHash,
        address indexed publisher,
        uint64 publishedAt
    );

    error ZeroPublisher();
    error InvalidRecord();
    error Unauthorized(address caller);
    error AlreadyPublished(uint256 electionId);

    constructor(address publisher) {
        if (publisher == address(0)) revert ZeroPublisher();
        authorizedPublisher = publisher;
    }

    /// @notice Publish the election record once.
    function publish(
        uint256 electionId,
        bytes32 merkleRoot,
        uint64 ballotCount,
        bytes32 resultHash
    ) external {
        if (msg.sender != authorizedPublisher) revert Unauthorized(msg.sender);
        if (_records[electionId].exists) revert AlreadyPublished(electionId);
        if (electionId == 0 || merkleRoot == bytes32(0) || resultHash == bytes32(0)) {
            revert InvalidRecord();
        }

        uint64 publishedAt = uint64(block.timestamp);
        _records[electionId] = Record({
            merkleRoot: merkleRoot,
            ballotCount: ballotCount,
            resultHash: resultHash,
            publisher: msg.sender,
            publishedAt: publishedAt,
            exists: true
        });

        emit ElectionAnchored(
            electionId,
            merkleRoot,
            ballotCount,
            resultHash,
            msg.sender,
            publishedAt
        );
    }

    /// @notice Read the public record for an election.
    function getRecord(uint256 electionId)
        external
        view
        returns (
            bool exists,
            bytes32 merkleRoot,
            uint64 ballotCount,
            bytes32 resultHash,
            address publisher,
            uint64 publishedAt
        )
    {
        Record storage record = _records[electionId];
        return (
            record.exists,
            record.merkleRoot,
            record.ballotCount,
            record.resultHash,
            record.publisher,
            record.publishedAt
        );
    }

    /// @notice Check whether an election has a published record.
    function isPublished(uint256 electionId) external view returns (bool) {
        return _records[electionId].exists;
    }
}
