<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveHttpTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Import bounds regression shield. Added as characterization in Step A, then
 * flipped in Step G2 to reject negative/zero bounds and empty question lists.
 */
final class ImportValidationCharacterizationTest extends LiveHttpTestCase
{
    private const PREFIX = 'CharImport_';
    private static int $auditBaseline = 0;

    protected static function port(): int
    {
        return 8111;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$pdo->exec("DELETE FROM audit_log WHERE detail LIKE '%" . self::PREFIX . "%'");
        self::$pdo->exec("DELETE FROM quizes WHERE quiz_name LIKE '" . self::PREFIX . "%'");
        self::$auditBaseline = (int) self::$pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_log')->fetchColumn();
        self::loginAdmin();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec(
                "DELETE FROM audit_log WHERE action = 'import_questions' AND id > " . self::$auditBaseline
            );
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

    /** @return array<string, mixed> */
    private static function validQuestion(): array
    {
        return [
            'question' => 'char import bounds',
            'type' => 'tf',
            'code' => '',
            'code_type' => '',
            'answers' => [
                ['text' => 'True', 'correct' => true],
                ['text' => 'False', 'correct' => false],
            ],
        ];
    }

    public function testEmptyQuestionListIsRejected(): void
    {
        $name = self::PREFIX . 'empty';
        [$status, $body] = self::importJson([
            'quiz' => ['name' => $name, 'time_allotted' => 5, 'display_questions' => 1],
            'questions' => [],
        ]);

        $this->assertSame(422, $status, $body);
        $this->assertSame(
            ['error' => 'At least one question is required.'],
            json_decode($body, true)
        );

        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $this->assertSame(0, (int) $stmt->fetchColumn(), 'empty import must create no quiz');
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: string}>
     */
    public static function invalidBoundsProvider(): array
    {
        $positive = 'time_allotted and display_questions must be positive integers.';
        $integers = 'time_allotted and display_questions must be integers.';

        return [
            'negative time' => ['time_allotted', -5, $positive],
            'negative display' => ['display_questions', -2, $positive],
            'zero time' => ['time_allotted', 0, $positive],
            'zero display' => ['display_questions', 0, $positive],
            'missing time' => ['time_allotted', null, $integers],
            'missing display' => ['display_questions', null, $integers],
            'non-integer time' => ['time_allotted', 'abc', $integers],
            'non-integer display' => ['display_questions', '1.5', $integers],
        ];
    }

    #[DataProvider('invalidBoundsProvider')]
    public function testInvalidBoundsAreRejectedWithStableMessage(
        string $field,
        mixed $value,
        string $expectedError
    ): void {
        $name = self::PREFIX . 'bad_' . $field . '_' . bin2hex(random_bytes(3));
        $meta = ['name' => $name, 'time_allotted' => 5, 'display_questions' => 1];
        if ($value === null) {
            unset($meta[$field]);
        } else {
            $meta[$field] = $value;
        }

        [$status, $body] = self::importJson([
            'quiz' => $meta,
            'questions' => [self::validQuestion()],
        ]);

        $this->assertSame(422, $status, $body);
        $this->assertSame(['error' => $expectedError], json_decode($body, true));

        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM quizes WHERE quiz_name = :n');
        $stmt->execute(['n' => $name]);
        $this->assertSame(0, (int) $stmt->fetchColumn(), 'rejected import must create no quiz');
    }
}
