<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveHttpTestCase.php';

/**
 * admin.php auth-path shield. Added as characterization in Step A, then
 * flipped in Step G3 when admin.php moved to require_admin() and the vanished
 * row started unsetting the session key.
 */
final class AdminAuthCharacterizationTest extends LiveHttpTestCase
{
    private const USER = 'char_auth_admin';

    protected static function port(): int
    {
        return 8113;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$pdo->exec("DELETE FROM admins WHERE username = '" . self::USER . "'");
        self::$pdo->prepare('INSERT INTO admins (username, password) VALUES (:u, :p)')
            ->execute(['u' => self::USER, 'p' => password_hash('char-pass', PASSWORD_DEFAULT)]);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec("DELETE FROM admins WHERE username = '" . self::USER . "'");
        }
        parent::tearDownAfterClass();
    }

    public function testUnauthenticatedAdminRedirectsWithLegacyMessage(): void
    {
        [$status, $redirect] = self::request('GET', 'admin.php', null, self::$anonJar);

        $this->assertSame(302, $status);
        $this->assertSame('login.php?user_msg=Please+Login+First%21', $redirect);
    }

    public function testVanishedAdminRowRedirectsAndUnsetsSessionKey(): void
    {
        [$status, $redirect] = self::loginAs(self::USER, 'char-pass');
        $this->assertSame(302, $status);
        $this->assertStringContainsString('admin.php', (string) $redirect);

        [$status] = self::request('GET', 'admin.php');
        $this->assertSame(200, $status, 'a live admin row must open admin.php');

        self::$pdo->exec("DELETE FROM admins WHERE username = '" . self::USER . "'");
        [$status, $redirect] = self::request('GET', 'admin.php');
        $this->assertSame(302, $status);
        $this->assertSame('login.php?user_msg=Please+Login+First%21', $redirect);

        // G3: require_admin() unsets login_username when the row vanished, so
        // restoring the row must not resurrect the same cookie jar.
        self::$pdo->prepare('INSERT INTO admins (username, password) VALUES (:u, :p)')
            ->execute(['u' => self::USER, 'p' => password_hash('char-pass', PASSWORD_DEFAULT)]);
        [$status, $redirect] = self::request('GET', 'admin.php');
        $this->assertSame(302, $status, 'vanished row must have unset the session key');
        $this->assertSame('login.php?user_msg=Please+Login+First%21', $redirect);
    }
}
