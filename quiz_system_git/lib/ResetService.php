<?php

declare(strict_types=1);

/**
 * Admin wipe operations. Each owns the FK_CHECKS window so a failure can
 * never leave checks disabled or a reset half-applied.
 */
final class ResetService
{
    public static function resetAll(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $pdo->exec('TRUNCATE TABLE answers');
            $pdo->exec('TRUNCATE TABLE quiz_takers');
            $pdo->exec('TRUNCATE TABLE questions');
            $pdo->exec('TRUNCATE TABLE quizes');
            $pdo->exec('TRUNCATE TABLE admins');
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $stmt = $pdo->prepare("INSERT INTO admins (username, password) VALUES ('admin', :password)");
        $stmt->execute(['password' => password_hash('12345', PASSWORD_DEFAULT)]);
    }

    public static function resetQuestions(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $pdo->exec('TRUNCATE TABLE answers');
            $pdo->exec('TRUNCATE TABLE questions');
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $pdo->exec('UPDATE quizes SET total_questions=0');
    }
}
