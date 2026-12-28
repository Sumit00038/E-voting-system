const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

test('Rule 7: app logs written during the tests do not link a voter to a choice', async () => {
  const logDir = path.join(__dirname, '..', '..', 'evoting', 'storage', 'logs');
  const issues = [];
  if (fs.existsSync(logDir)) {
    for (const name of fs.readdirSync(logDir).filter((f) => f.endsWith('.log'))) {
      const lines = fs.readFileSync(path.join(logDir, name), 'utf8').split(/\r?\n/);
      lines.forEach((line, index) => {
        const hasVoter = /"(?:user_id|voter_id)"\s*:\s*\d+/.test(line) || /\b(?:voter_id|user_id)\b/i.test(line);
        const hasChoice = /"(?:candidate_id|choice)"\s*:\s*\d+/.test(line) || /candidate[ _-]?(?:id|choice)/i.test(line);
        if (hasVoter && hasChoice) {
          issues.push(`${name}:${index + 1}: links voter data to a candidate choice`);
        }
      });
    }
  }
  expect(issues, issues.join('\n')).toEqual([]);
});
