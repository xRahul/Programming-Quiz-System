<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveHttpTestCase.php';

/**
 * Characterization of import_questions.php's accepted malformed bounds (F-11).
 * Step G2 rejects these shapes.
 */
final class ImportValidationCharacterizationTest extends LiveHttpTestCase
{
    private const PREFIX = 'CharImport_';

    protected static function port(): int
    {
        return 8111;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$pdo->exec("DELETE FROM audit_log WHERE detail LIKE '" . self::PREFIX . "%'");
        self::$pdo->exec("DELETE FROM quizes WHERE quiz_name LIKE '" . self::PREFIX . "%'");
        self::loginAdmin();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec("DELETE FROM audit_log WHERE detail LIKE '%" . self::PREFIX . "%'");
            self::$pdo->exec("DELETE FROM quizes WHERE quiz_name LIKE '" . self::PREFIX . "%'");
        }
        parent::tearDownAfterClass();
    }

    /** @return array{0: int, 1: string} */
    private static function importJson(array $payload): array
    {
        $file = tempnam(sys_get_temp_dir(), 'char_imp_');
        file_put_contents($file, json_encode($payload));
        try {
            [$status, , $body] = self::request(
                'POST',
                'import_questions.php',
                null,
                self::$authJar,
                ['-F', 'jsonfile=@' . $file, '-F', 'csrf_token=' . self::token()]
            );

            return [$status, $body];
        } finally {
            @unlink($file);
        }
    }

    public function testNegativeTimeAndDisplayAreAccepted(): void
    {
        $name = self::PREFIX . 'neg';
        [$status, $body] = self::importJson([
            'quiz' => ['name' => $name, 'time_allotted' => -5, 'display_questions' => -2],
            'questions' => [[
                'question' => 'char negative bounds',
                'type' => 'tf',
                'code' => '',
                'code_type' => '',
                'answers' => [
                    ['text' => 'True', 'correct' => true],
                    ['text' => 'False', 'correct' => false],
                ],
            ]],
        ]);

        $this->assertSame(200, $status, $body);
        $this->assertSame(1, json_decode($body, true)['imported'] ?? null);

        $stmt = self::$pdo->prepare('SELECT time_allotted, display_questions FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $row = $stmt->fetch();
        $this->assertSame(-5, (int) ($row['time_allotted'] ?? 0));
        $this->assertSame(-2, (int) ($row['display_questions'] ?? 0));

        self::$pdo->exec("DELETE FROM quizes WHERE quiz_name = '" . $name . "'");
    }

    public function testEmptyQuestionListCreatesZeroQuestionQuiz(): void
    {
        $name = self::PREFIX . 'empty';
        [$status, $body] = self::importJson([
            'quiz' => ['name' => $name, 'time_allotted' => 5, 'display_questions' => 1],
            'questions' => [],
        ]);

        $this->assertSame(200, $status, $body);
        $this->assertSame(0, json_decode($body, true)['imported'] ?? null);

        $stmt = self::$pdo->prepare('SELECT total_questions FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $this->assertNotFalse($stmt->fetch(), 'a zero-question quiz must be created today');
        $stmt->execute(['n' => $name]);
        $this->assertSame(0, (int) $stmt->fetch()['total_questions']);

        self::$pdo->exec("DELETE FROM quizes WHERE quiz_name = '" . $name . "'");
    }
}
