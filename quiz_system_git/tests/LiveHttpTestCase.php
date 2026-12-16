<?php

declare(strict_types=1);

require_once __DIR__ . '/TestEnv.php';

/**
 * Shared live-HTTP harness for characterization tests added in Step A.
 * Spins one PHP built-in server on the subclass port against the configured
 * DB, exposes curl-based requests, admin login and CSRF token lookup.
 */
abstract class LiveHttpTestCase extends PHPUnit\Framework\TestCase
{
    protected static string $base;
    protected static ?PDO $pdo = null;
    protected static string $authJar;
    protected static string $anonJar;
    protected static string $lastBody = '';
    /** @var resource|null */
    private static $server = null;
    private static ?string $cachedToken = null;

    abstract protected static function port(): int;

    public static function setUpBeforeClass(): void
    {
        require_live_db_credentials();

        self::$base = sprintf('http://127.0.0.1:%d', static::port());
        self::$authJar = tempnam(sys_get_temp_dir(), 'lht_auth_');
        self::$anonJar = tempnam(sys_get_temp_dir(), 'lht_anon_');

        $docroot = dirname(__DIR__);
        $cmd = sprintf(
            'exec %s -S 127.0.0.1:%d -t %s',
            escapeshellarg(PHP_BINARY),
            static::port(),
            escapeshellarg($docroot)
        );
        self::$server = proc_open(
            $cmd,
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        self::assertIsResource(self::$server, 'Failed to start built-in server');

        $ready = false;
        for ($i = 0; $i < 50; $i++) {
            [$status] = self::request('GET', 'login.php', null, self::$anonJar);
            if ($status === 200) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        self::assertTrue($ready, 'built-in server did not become ready on ' . self::$base);

        require_once dirname(__DIR__) . '/lib/config.php';
        self::$pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            $status = proc_get_status(self::$server);
            if (!empty($status['pid'])) {
                exec('kill -9 ' . (int) $status['pid'] . ' >/dev/null 2>&1');
            }
            proc_close(self::$server);
        }
        @unlink(self::$authJar);
        @unlink(self::$anonJar);
        self::$pdo = null;
        self::$server = null;
        self::$cachedToken = null;
    }

    protected static function db(): PDO
    {
        return self::$pdo;
    }

    protected static function loginAs(string $user, string $pass): array
    {
        return self::request('POST', 'login_check.php', [
            'login' => $user,
            'password' => $pass,
        ], self::$authJar);
    }

    protected static function loginAdmin(): void
    {
        [$status, $redirect] = self::loginAs('admin', '12345');
        self::assertSame(302, $status, 'admin login should redirect');
        self::assertStringContainsString('admin.php', (string) $redirect, 'admin login should succeed');
    }

    protected static function token(): string
    {
        if (self::$cachedToken !== null) {
            return self::$cachedToken;
        }

        self::request('GET', 'admin.php', null, self::$authJar);
        self::assertSame(
            1,
            preg_match('/name="csrf_token" value="([^"]+)"/', self::$lastBody, $m),
            'admin page must expose a csrf token'
        );

        return self::$cachedToken = (string) $m[1];
    }

    /**
     * @param array<string, string>|null $form urlencoded form body
     * @param list<string>|null $rawArgs verbatim extra curl args (multipart -F pairs)
     * @return array{0: int, 1: string, 2: string} [status, redirect, body]
     */
    protected static function request(
        string $method,
        string $path,
        ?array $form = null,
        ?string $jar = null,
        ?array $rawArgs = null
    ): array {
        $args = [
            'curl', '-s', '--max-time', '15', '--max-redirs', '0',
            '-A', static::class . '/1.0',
            '-b', $jar ?? self::$authJar, '-c', $jar ?? self::$authJar,
            '-D', '-',
            '-w', "\n%{http_code}",
            '-X', $method,
            self::$base . '/' . $path,
        ];
        if ($form !== null && $form !== []) {
            array_push($args, '--data', http_build_query($form));
        }
        foreach ($rawArgs ?? [] as $rawArg) {
            $args[] = $rawArg;
        }

        $descriptors = [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']];
        $proc = proc_open($args, $descriptors, $pipes);
        self::assertIsResource($proc, 'failed to spawn curl');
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

        self::$lastBody = $body;

        return [$status, $redirect, $body];
    }
}
