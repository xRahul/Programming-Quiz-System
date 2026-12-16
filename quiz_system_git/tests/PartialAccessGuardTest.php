<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Direct HTTP access to any lib/views partial must exit before rendering
 * (no fatal error, no output); entry points define APP_BOOT before including.
 */
final class PartialAccessGuardTest extends TestCase
{
    private const HOST = '127.0.0.1';
    private const PORT = 8124;

    /** @var resource|null */
    private static $server = null;

    public static function setUpBeforeClass(): void
    {
        $docroot = dirname(__DIR__);
        $cmd = sprintf(
            'exec %s -S %s:%d -t %s',
            escapeshellarg(PHP_BINARY),
            self::HOST,
            self::PORT,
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
            [$status] = self::request('login.php');
            if ($status === 200) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        self::assertTrue($ready, 'built-in server did not become ready');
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
        self::$server = null;
    }

    public function testDirectPartialAccessExitsWithNoOutput(): void
    {
        $partials = glob(dirname(__DIR__) . '/lib/views/*.php');
        $this->assertNotEmpty($partials, 'view partials must exist');

        foreach ($partials as $path) {
            $name = basename($path);
            [$status, $body] = self::request('lib/views/' . $name);
            $this->assertSame(200, $status, "$name should answer 200 (empty guard exit)");
            $this->assertSame('', $body, "$name must render nothing on direct access");
        }
    }

    public function testDirectAdminHandlerPostExitsWithNoOutput(): void
    {
        $handlers = glob(dirname(__DIR__) . '/lib/handlers/admin/*.php');
        $this->assertNotEmpty($handlers, 'admin handler files must exist');

        $payloads = [
            'auditRecent.php' => ['auditRecent' => '1'],
            'clearResult.php' => ['clearResult' => '1'],
            'defaultQuiz.php' => ['defaultQuiz' => '1'],
            'deleteAdmin.php' => ['deleteAdmin' => '1'],
            'deleteQuiz.php' => ['deleteQuiz' => '1'],
            'deleteSomeQuestions.php' => ['deleteSomeQuestions' => '1'],
            'desc.php' => [
                'desc' => 'guard probe',
                'type' => 'tf',
                'iscorrect' => 'answer1',
                'answer1' => 'True',
                'answer2' => 'False',
                'quizID' => '1',
            ],
            'editAQ.php' => ['editAQ' => '1'],
            'editaquestion.php' => ['editaquestion' => '1'],
            'questionsQuiz.php' => ['questionsQuiz' => '1'],
            'reset.php' => ['reset' => '1'],
            'resetTables.php' => ['resetTables' => '1'],
            'usersAll.php' => ['usersAll' => '1'],
            'usersQuiz.php' => ['usersQuiz' => '1'],
        ];

        foreach ($handlers as $path) {
            $name = basename($path);
            $this->assertArrayHasKey($name, $payloads, "$name needs a direct-access guard probe payload");
            $src = (string) file_get_contents($path);
            $this->assertMatchesRegularExpression(
                '/defined\(\'APP_BOOT\'\)\s*\|\|\s*exit;/',
                $src,
                "$name must guard direct access with APP_BOOT"
            );
            [$status, $body] = self::request('lib/handlers/admin/' . $name, $payloads[$name]);
            $this->assertSame(200, $status, "$name should answer 200 (empty guard exit)");
            $this->assertSame('', $body, "$name must not run handlers on direct access");
        }
    }

    /** @param array<string, string>|null $post
     *  @return array{0: int, 1: string} [status, body] */
    private static function request(string $path, ?array $post = null): array
    {
        $args = [
            'curl', '-s', '--max-time', '10', '--max-redirs', '0',
            '-A', 'PartialAccessGuardTest/1.0',
            '-w', "\n%{http_code}",
            sprintf('http://%s:%d/%s', self::HOST, self::PORT, $path),
        ];
        if ($post !== null) {
            array_push($args, '--data', http_build_query($post));
        }
        $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($proc, 'failed to spawn curl');
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($proc);

        if (preg_match('/\n(\d{3})\n?$/', $out, $m) === 1) {
            return [(int) $m[1], substr($out, 0, -1 * strlen($m[0]))];
        }

        return [0, $out];
    }
}
