import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import process from 'node:process';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const wrapper = fileURLToPath(new URL('../../.infrastructure/scripts/mcp-wait.sh', import.meta.url));

function runWrapper(context, { maxAttempts, succeedAt = 99, signal = false }) {
    const directory = mkdtempSync(join(tmpdir(), 'moers-mcp-wait-'));
    context.after(() => rmSync(directory, { recursive: true, force: true }));

    const command = join(directory, 'command');
    const countFile = join(directory, 'attempts');
    const sleepFile = join(directory, 'sleeps');

    writeFileSync(
        command,
        `#!/usr/bin/env bash
attempt=0
if [ -f "$MCP_WAIT_TEST_COUNT" ]; then
    read -r attempt < "$MCP_WAIT_TEST_COUNT"
fi
attempt=$((attempt + 1))
printf '%s\\n' "$attempt" > "$MCP_WAIT_TEST_COUNT"
printf 'attempt %s: %s\\n' "$attempt" "$1"
printf 'command stderr %s\\n' "$attempt" >&2
if [ "$MCP_WAIT_TEST_SIGNAL" = true ]; then
    kill -TERM "$$"
fi
if [ "$attempt" -lt "$MCP_WAIT_TEST_SUCCEED_AT" ]; then
    exit 7
fi
`,
        { mode: 0o755 },
    );
    writeFileSync(join(directory, 'sleep'), '#!/usr/bin/env bash\nprintf \'%s\\n\' "$*" >> "$MCP_WAIT_TEST_SLEEPS"\n', { mode: 0o755 });

    const result = spawnSync('bash', [wrapper, command, 'argument with spaces'], {
        encoding: 'utf8',
        timeout: 5000,
        env: {
            ...process.env,
            PATH: `${directory}:${process.env.PATH}`,
            MCP_WAIT_MAX_RETRIES: String(maxAttempts),
            MCP_WAIT_SLEEP_SECONDS: '13',
            MCP_WAIT_TEST_COUNT: countFile,
            MCP_WAIT_TEST_SLEEPS: sleepFile,
            MCP_WAIT_TEST_SUCCEED_AT: String(succeedAt),
            MCP_WAIT_TEST_SIGNAL: String(signal),
        },
    });

    assert.ifError(result.error);

    return {
        ...result,
        attempts: Number(readFileSync(countFile, 'utf8').trim()),
        sleeps: existsSync(sleepFile) ? readFileSync(sleepFile, 'utf8').trim().split('\n') : [],
    };
}

test('returns immediate success without a retry or delay and preserves command output', (context) => {
    const result = runWrapper(context, { maxAttempts: 3, succeedAt: 1 });

    assert.equal(result.status, 0);
    assert.equal(result.attempts, 1);
    assert.deepEqual(result.sleeps, []);
    assert.equal(result.stdout, 'attempt 1: argument with spaces\n');
    assert.equal(result.stderr, 'command stderr 1\n');
});

test('does not announce or delay a retry when only one attempt is allowed', (context) => {
    const result = runWrapper(context, { maxAttempts: 1 });

    assert.equal(result.status, 1);
    assert.equal(result.attempts, 1);
    assert.deepEqual(result.sleeps, []);
    assert.doesNotMatch(result.stderr, /retrying/);
    assert.match(result.stderr, /gave up after 1 attempts/);
});

test('waits between a failed attempt and a successful retry', (context) => {
    const result = runWrapper(context, { maxAttempts: 3, succeedAt: 2 });

    assert.equal(result.status, 0);
    assert.equal(result.attempts, 2);
    assert.deepEqual(result.sleeps, ['13']);
    assert.match(result.stderr, /attempt 1\/3 failed \(exit 7\), retrying in 13s/);
    assert.doesNotMatch(result.stderr, /gave up/);
});

test('returns a signal exit code immediately without retrying', (context) => {
    const result = runWrapper(context, { maxAttempts: 3, signal: true });

    assert.equal(result.status, 143);
    assert.equal(result.attempts, 1);
    assert.deepEqual(result.sleeps, []);
    assert.doesNotMatch(result.stderr, /retrying|gave up/);
});

test('uses every allowed attempt but waits only between attempts', (context) => {
    const result = runWrapper(context, { maxAttempts: 3 });

    assert.equal(result.status, 1);
    assert.equal(result.attempts, 3);
    assert.deepEqual(result.sleeps, ['13', '13']);
    assert.equal((result.stderr.match(/retrying/g) ?? []).length, 2);
    assert.match(result.stderr, /gave up after 3 attempts/);
});
