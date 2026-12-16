<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Characterization of admin.php's two wipe blocks (F-09), run on a scratch
 * database because resetTables truncates the shared debug DB.
 */
final class ResetBlockCharacterizationTest extends TestCase
{
    private const HOST = '127.0.0.1';
    private const PORT = 8122;

    private static string $base;
    private static string $scratchDb;
    private static string $authJar;
    /** @var resource|null */
    private static $server = null;
    private static ?PDO $controller = null;
    private static ?string $cachedToken = null;

    public static function setUpBeforeClass(): void
    {
        require_live_db_credentials();
        self::$base = sprintf('http://%s:%d', self::HOST, self::PORT);
        self::$scratchDb = 'debug_test_char_resetblock_' . bin2hex(random_bytes(4));
        self::$authJar = tempnam(sys_get_temp_dir(), 'char_resetblock_jar_');

        exec('command -v mysql 2>/dev/null', $out, $cliCode);
        if ($cliCode !== 0) {
            self::markTestSkipped('mysql CLI unavailable; cannot provision a scratch database');
        }

        self::$controller = TestEnv::adminPdo();
        if (self::$controller === null) {
            self::markTestSkipped('scratch DB control unavailable (no working admin credentials)');
        }

        self::refreshDatabase();

        $docroot = dirname(__DIR__);
        $cmd = sprintf(
            'exec %s -S %s:%d -t %s',
            escapeshellarg(PHP_BINARY),
            self::HOST,
            self::PORT,
            escapeshellarg($docroot)
        );
        $env = getenv();
        $env['DB_NAME'] = self::$scratchDb;
        self::$server = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
        self::assertIsResource(self::$server, "Failed to start server: $cmd");

        $ready = false;
        for ($i = 0; $i < 50; $i++) {
            [$status] = self::request('GET', 'login.php');
            if ($status === 200) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        self::assertTrue($ready, 'PHP built-in server did not become ready on ' . self::$base);

        [$status] = self::request('POST', 'login_check.php', ['login' => 'admin', 'password' => '12345']);
        self::assertSame(302, $status, 'admin login should redirect on the scratch database');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$controller !== null) {
            try {
                self::$controller->exec('DROP DATABASE IF EXISTS `' . self::$scratchDb . '`');
                self::$controller->exec(
                    'REVOKE ALL PRIVILEGES ON `' . self::$scratchDb . '`.* FROM ' . TestEnv::grantPrincipal()
                );
            } catch (PDOException $e) {
                fwrite(STDERR, '[ResetBlockCharacterizationTest] scratch teardown failed: ' . $e->getMessage() . "\n");
            }
        }
        if (is_resource(self::$server)) {
            $status = proc_get_status(self::$server);
            if (!empty($status['pid'])) {
                exec('kill -9 ' . (int) $status['pid'] . ' >/dev/null 2>&1');
            }
            proc_close(self::$server);
        }
        @unlink(self::$authJar);
        self::$controller = null;
    }

    private static function refreshDatabase(): void
    {
        self::$controller->exec('DROP DATABASE IF EXISTS `' . self::$scratchDb . '`');
        self::$controller->exec(
            'CREATE DATABASE `' . self::$scratchDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        self::$controller->exec('GRANT ALL PRIVILEGES ON `' . self::$scratchDb . '`.* TO ' . TestEnv::grantPrincipal());
        $dump = dirname(__DIR__) . '/database/debug-v2.sql';
        exec(
            'mysql --default-character-set=utf8mb4' . TestEnv::cliFlags() . ' ' . escapeshellarg(self::$scratchDb)
            . ' < ' . escapeshellarg($dump) . ' 2>&1',
            $importOut,
            $importCode
        );
        self::assertSame(0, $importCode, 'scratch import failed: ' . implode("\n", $importOut));
    }

    private static function db(): PDO
    {
        return new PDO(
            'mysql:host=' . getenv('DB_HOST') . ';dbname=' . self::$scratchDb . ';charset=utf8mb4',
            getenv('DB_USER') ?: 'quiz',
            getenv('DB_PASS') ?: '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }

    private static function tableCount(string $table): int
    {
        return (int) self::db()->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }

    private static function token(): string
    {
        if (self::$cachedToken !== null) {
            return self::$cachedToken;
        }
        [, , $body] = self::request('GET', 'admin.php');
        self::assertSame(1, preg_match('/name="csrf_token" value="([^"]+)"/', $body, $m));
        return self::$cachedToken = (string) $m[1];
    }

    /**
     * @param array<string, string> $post
     * @return array{0: int, 1: string, 2: string} [status, redirect, body]
     */
    private static function request(string $method, string $path, array $post = []): array
    {
        $args = [
            'curl', '-s', '--max-time', '15', '--max-redirs', '0',
            '-A', 'ResetBlockCharacterizationTest/1.0',
            '-b', self::$authJar, '-c', self::$authJar,
            '-D', '-',
            '-w', "\n%{http_code}",
            '-X', $method,
            self::$base . '/' . $path,
        ];
        if ($post !== []) {
            array_push($args, '--data', http_build_query($post));
        }
        $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($proc);

        $split = strpos($out, "\r\n\r\n");
        $headerBlock = $split === false ? '' : substr($out, 0, $split);
        $rest = $split === false ? $out : substr($out, $split + 4);

        $status = 0;
        $body = $rest;
        if (preg_match('/\n(\d{3})\n?$/', $rest, $m) === 1) {
            $status = (int) $m[1];
            $body = substr($rest, 0, -1 * strlen($m[0]));
        }
        $redirect = '';
        foreach (explode("\r\n", $headerBlock) as $line) {
            if (stripos($line, 'location:') === 0) {
                $redirect = trim((string) substr($line, 9));
            }
        }

        return [$status, $redirect, $body];
    }

    public function testResetHandlerTruncatesOnlyQuestionsAndAnswers(): void
    {
        self::refreshDatabase();
        $adminsBefore = self::tableCount('admins');
        $takersBefore = self::tableCount('quiz_takers');
        $this->assertGreaterThan(0, self::tableCount('quizes'));

        [$status, , $body] = self::request('POST', 'admin.php', [
            'reset' => 'yes',
            'csrf_token' => self::token(),
        ]);

        $this->assertSame(200, $status, $body);
        $this->assertStringContainsString('Thanks! The all quizes have now been reset back to 0 questions.', $body);
        $this->assertSame(0, self::tableCount('answers'));
        $this->assertSame(0, self::tableCount('questions'));
        $this->assertSame($adminsBefore, self::tableCount('admins'), 'reset must not touch admins');
        $this->assertSame($takersBefore, self::tableCount('quiz_takers'), 'reset must not touch quiz_takers');
        $this->assertGreaterThan(0, self::tableCount('quizes'), 'reset must not truncate quizes');
        $totals = self::db()->query('SELECT COALESCE(SUM(total_questions), -1) FROM quizes')->fetchColumn();
        $this->assertSame(0, (int) $totals, 'reset must zero every quiz total_questions');
    }

    public function testResetTablesTruncatesEverythingAndReseedsAdmin(): void
    {
        self::refreshDatabase();
        $db = self::db();
        $db->exec(
            "INSERT INTO admins (username, password) VALUES ('char_extra_admin', '"
            . password_hash('extra-pass', PASSWORD_DEFAULT) . "')"
        );
        $db->exec(
            "INSERT INTO quiz_takers (username, quiz_id, percentage, date_time, duration)
             VALUES ('char_taker', 1, '0', NOW(), 0)"
        );
        $this->assertGreaterThan(0, self::tableCount('quiz_takers'));

        [$status, , $body] = self::request('POST', 'admin.php', [
            'resetTables' => 'yes',
            'csrf_token' => self::token(),
        ]);

        $this->assertSame(200, $status, $body);
        $this->assertStringContainsString('your database is now reset', $body);
        foreach (['answers', 'quiz_takers', 'questions', 'quizes'] as $table) {
            $this->assertSame(0, self::tableCount($table), "$table must be truncated");
        }
        $this->assertSame(1, self::tableCount('admins'), 'only the reseeded admin remains');
        $row = $db->query('SELECT username, password FROM admins')->fetch();
        $this->assertSame('admin', $row['username'] ?? null);
        $this->assertTrue(password_verify('12345', (string) ($row['password'] ?? '')));
    }
}
