<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/evoting/src/merkle.php';
require_once dirname(__DIR__, 2) . '/evoting/src/anchor.php';

final class AnchorTest extends TestCase
{
    /** Canonical vector also computed by anchor/lib/merkle.js. */
    private function ballotRows(): array
    {
        return [
            ['vote_id' => 3, 'candidate_id' => 504, 'voted_at' => 1767351600],
            ['vote_id' => 1, 'candidate_id' => 505, 'voted_at' => 1767344400],
            ['vote_id' => 2, 'candidate_id' => 505, 'voted_at' => 1767348000],
        ];
    }

    private function resultRows(): array
    {
        return [
            ['candidate_id' => 505, 'vote_count' => 2],
            ['candidate_id' => 504, 'vote_count' => 1],
        ];
    }

    public function testCanonicalRootAndResultHashMatchNodeHelpers(): void
    {
        $this->assertSame(
            '0xa5d0e724b1ecec855edd47cc75a0b870f68e06d10ec0784d22abe20b44b53e30',
            anchor_compute_merkle_root(404, $this->ballotRows())
        );
        $this->assertSame(
            '0xe847f6b9eb550142bd994a373c01f72548b100840972d492415ad2c4eecb402c',
            anchor_compute_result_hash(404, $this->resultRows())
        );
    }

    public function testChangingStoredBallotChoiceChangesTheRoot(): void
    {
        $rows = $this->ballotRows();
        $before = anchor_compute_merkle_root(404, $rows);
        $rows[0]['candidate_id'] = 501;
        $after = anchor_compute_merkle_root(404, $rows);
        $this->assertNotSame($before, $after, 'A changed stored ballot must change the Merkle root.');
    }

    public function testCompareReturnsVerifiedOnlyWhenAllThreeValuesMatch(): void
    {
        $app = [
            'merkle_root' => '0x' . str_repeat('a', 64),
            'ballot_count' => 3,
            'result_hash' => '0x' . str_repeat('b', 64),
        ];
        $chain = [
            'configured' => true,
            'published' => true,
            'error' => null,
            'merkle_root' => '0x' . str_repeat('a', 64),
            'ballot_count' => 3,
            'result_hash' => '0x' . str_repeat('b', 64),
        ];

        $match = anchor_compare($app, $chain);
        $this->assertSame('verified', $match['status']);
        $this->assertSame(['merkle_root' => true, 'ballot_count' => true, 'result_hash' => true], $match['checks']);

        $changed = $app;
        $changed['merkle_root'] = '0x' . str_repeat('c', 64);
        $mismatch = anchor_compare($changed, $chain);
        $this->assertSame('mismatch', $mismatch['status']);
        $this->assertFalse($mismatch['checks']['merkle_root']);
        $this->assertTrue($mismatch['checks']['ballot_count']);
        $this->assertTrue($mismatch['checks']['result_hash']);
    }

    public function testCompareReportsNotPublishedAndUnavailableStates(): void
    {
        $app = ['merkle_root' => '0x' . str_repeat('a', 64), 'ballot_count' => 0, 'result_hash' => '0x' . str_repeat('b', 64)];

        $notPublished = anchor_compare($app, [
            'configured' => true, 'published' => false, 'error' => null,
        ]);
        $this->assertSame('not_published', $notPublished['status']);

        $unavailable = anchor_compare($app, [
            'configured' => true, 'published' => false, 'error' => 'unavailable',
        ]);
        $this->assertSame('error', $unavailable['status']);

        $notConfigured = anchor_compare($app, [
            'configured' => false, 'published' => false, 'error' => 'not_configured',
        ]);
        $this->assertSame('not_configured', $notConfigured['status']);
    }
}
