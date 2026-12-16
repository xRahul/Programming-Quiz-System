<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveHttpTestCase.php';

/**
 * Import bounds regression shield. Added as characterization in Step A, then
 * flipped in Step G2 to reject negative bounds and empty question lists (F-11).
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

    public function testNegativeTimeAndDisplayAreRejected(): void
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

        $this->assertSame(422, $status, $body);
        $this->assertArrayHasKey('error', (array) json_decode($body, true));

        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $this->assertSame(0, (int) $stmt->fetchColumn(), 'rejected import must create no quiz');
    }

    public function testEmptyQuestionListIsRejected(): void
    {
        $name = self::PREFIX . 'empty';
        [$status, $body] = self::importJson([
            'quiz' => ['name' => $name, 'time_allotted' => 5, 'display_questions' => 1],
            'questions' => [],
        ]);

        $this->assertSame(422, $status, $body);
        $this->assertArrayHasKey('error', (array) json_decode($body, true));

        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $this->assertSame(0, (int) $stmt->fetchColumn(), 'empty import must create no quiz');
    }
}
