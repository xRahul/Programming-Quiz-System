<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DbConnectTest extends TestCase
{
    public function testConfigDefinesExpectedConstants(): void
    {
        $this->assertFileExists(__DIR__ . '/../lib/config.php');
        require_once __DIR__ . '/../lib/config.php';

        $this->assertSame((string) (getenv('DB_HOST') ?: 'localhost'), DB_HOST);
        $this->assertSame((string) (getenv('DB_NAME') ?: 'debug'), DB_NAME);
        // Credentials come strictly from the environment; no secret may be
        // baked into the repo.
        $this->assertSame((string) getenv('DB_USER'), DB_USER);
        $this->assertSame((string) getenv('DB_PASS'), DB_PASS);
        $src = (string) file_get_contents(__DIR__ . '/../lib/config.php');
        $this->assertStringContainsString("getenv('DB_USER') ?: ''", $src);
        $this->assertStringContainsString("getenv('DB_PASS') ?: ''", $src);
        $this->assertNotFalse(APP_ENV);
        $this->assertSame('Programming Quiz System', SITE_NAME);
        $this->assertSame('img/header.jpg', SITE_LOGO);
        $this->assertSame('', FOOTER_HTML);
    }

    public function testDbBootstrapProvidesPdoAndCountsQuizes(): void
    {
        require_live_db_credentials();

        require_once __DIR__ . '/../lib/Db.php';
        $pdo = Db::connect();

        $this->assertInstanceOf(PDO::class, $pdo);
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM quizes')->fetchColumn());

        // The phase-3 sql_mode shim is gone: app connections must inherit the
        // server default (strict) rather than relaxing it at connect time.
        $this->assertStringContainsString(
            'STRICT_TRANS_TABLES',
            (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn()
        );
    }

    public function testBadCredentialsFailSanitized(): void
    {
        $root = dirname(__DIR__);
        $out = tempnam(sys_get_temp_dir(), 'dbout');
        $err = tempnam(sys_get_temp_dir(), 'dberr');

        $code = 'require ' . var_export($root . '/lib/Db.php', true) . '; Db::connect();';
        $cmd = sprintf(
            'DB_PASS=definitely-wrong APP_ENV=production %s -r %s >%s 2>%s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($code),
            escapeshellarg($out),
            escapeshellarg($err)
        );
        exec($cmd);

        $stdout = (string) file_get_contents($out);
        unlink($out);
        unlink($err);

        $this->assertStringContainsString('Database connection failed.', $stdout);
        $this->assertStringNotContainsString('Access denied', $stdout);
        $this->assertStringNotContainsString('Uncaught PDOException', $stdout);
        $this->assertStringNotContainsString('Stack trace', $stdout);
    }
}
