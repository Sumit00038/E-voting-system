<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SecrecyTest extends TestCase
{
    public function testTablesWrittenByTheAppDoNotLinkVoterToChoice(): void
    {
        $conn = TestDatabase::connect();
        $res = $conn->query(
            "SELECT TABLE_NAME, COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
             ORDER BY TABLE_NAME, ORDINAL_POSITION"
        );
        $columnsByTable = [];
        while ($row = $res->fetch_assoc()) {
            $columnsByTable[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
        }

        $issues = [];

        // The intended design has a participation table and a ballot table with no voter link.
        foreach (['election_participation', 'ballots'] as $expectedTable) {
            if (!isset($columnsByTable[$expectedTable])) {
                $issues[] = "Secret-ballot table `{$expectedTable}` is missing.";
            }
        }

        foreach ($columnsByTable as $table => $columns) {
            $voterColumns = array_values(array_filter($columns, static fn(string $c): bool => (bool) preg_match('/^(voter_id|user_id|voter|member_id)$/i', $c)));
            $choiceColumns = array_values(array_filter($columns, static fn(string $c): bool => (bool) preg_match('/^(candidate_id|choice|option_id|ballot_id)$/i', $c)));

            if ($voterColumns && $choiceColumns) {
                $issues[] = "Table `{$table}` links a voter (" . implode(', ', $voterColumns) . ') to a choice (' . implode(', ', $choiceColumns) . ').';
            }
            if (in_array('vote_count', $columns, true)) {
                $issues[] = "Table `{$table}` stores a denormalized vote_count.";
            }
            if ($table === 'votes') {
                $issues[] = 'Legacy table `votes` still stores voter and candidate in one row.';
            }
        }

        $this->assertSame([], $issues, "Ballot secrecy schema check failed:\n- " . implode("\n- ", $issues));
    }

    public function testAppLogsDoNotLinkVoterToChoice(): void
    {
        $logDir = TestDatabase::rootDir() . '/evoting/storage/logs';
        $issues = [];
        foreach (glob($logDir . '/*.log') ?: [] as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $lineNumber => $line) {
                $hasVoter = (bool) preg_match('/"(?:user_id|voter_id)"\s*:\s*\d+/', $line)
                    || (bool) preg_match('/\b(?:voter_id|user_id)\b/i', $line);
                $hasChoice = (bool) preg_match('/"(?:candidate_id|choice)"\s*:\s*\d+/', $line)
                    || (bool) preg_match('/candidate[ _-]?(?:id|choice)/i', $line);
                if ($hasVoter && $hasChoice) {
                    $issues[] = basename($file) . ':' . ($lineNumber + 1) . ' links voter data to a candidate choice.';
                }
            }
        }
        $this->assertSame([], $issues, "App log secrecy check failed:\n- " . implode("\n- ", $issues));
    }
}
