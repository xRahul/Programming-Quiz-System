<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveHttpTestCase.php';

/**
 * Scoring regression shield. Added as characterization in Step A, then the
 * tamper cases were flipped to the server-trusted expectations in Step G1.
 */
final class ScoringTamperCharacterizationTest extends LiveHttpTestCase
{
    private const QUIZ_FULL = 988100;      // 2 questions, display 2
    private const QUIZ_SUBSET = 988101;    // 2 questions, display 1
    private const QUIZ_SHORT = 988102;     // 3 questions, display 5, total 5
    private const QUIZ_EMPTY = 988103;     // 0 questions, display 2

    protected static function port(): int
    {
        return 8110;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::cleanup();
        self::seed();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            self::cleanup();
        }
        parent::tearDownAfterClass();
    }

    private static function cleanup(): void
    {
        foreach ([self::QUIZ_FULL, self::QUIZ_SUBSET, self::QUIZ_SHORT, self::QUIZ_EMPTY] as $quizId) {
            self::$pdo->exec('DELETE FROM quiz_takers WHERE quiz_id = ' . $quizId);
            self::$pdo->exec('DELETE FROM answers WHERE quiz_id = ' . $quizId);
            self::$pdo->exec('DELETE FROM questions WHERE quiz_id = ' . $quizId);
            self::$pdo->exec('DELETE FROM quizes WHERE id = ' . $quizId);
        }
    }

    private static function seed(): void
    {
        $quiz = self::$pdo->prepare(
            'INSERT INTO quizes (id, quiz_name, total_questions, display_questions, time_allotted, set_default)
             VALUES (:id, :name, :total, :display, 10, 0)'
        );
        $quiz->execute(['id' => self::QUIZ_FULL, 'name' => 'Char Score Full', 'total' => 2, 'display' => 2]);
        $quiz->execute(['id' => self::QUIZ_SUBSET, 'name' => 'Char Score Subset', 'total' => 2, 'display' => 1]);
        $quiz->execute(['id' => self::QUIZ_SHORT, 'name' => 'Char Score Short', 'total' => 5, 'display' => 5]);
        $quiz->execute(['id' => self::QUIZ_EMPTY, 'name' => 'Char Score Empty', 'total' => 0, 'display' => 2]);

        $q = self::$pdo->prepare(
            "INSERT INTO questions (id, quiz_id, question, code, code_type, type)
             VALUES (:id, :quiz, :text, '', '', 'tf')"
        );
        $a = self::$pdo->prepare(
            'INSERT INTO answers (id, quiz_id, question_id, answer, correct)
             VALUES (:id, :quiz, :qid, :text, :correct)'
        );

        foreach ([
            [988110, self::QUIZ_FULL, 988120],
            [988111, self::QUIZ_FULL, 988121],
            [988112, self::QUIZ_SUBSET, 988122],
            [988113, self::QUIZ_SUBSET, 988123],
            [988114, self::QUIZ_SHORT, 988124],
            [988115, self::QUIZ_SHORT, 988125],
            [988116, self::QUIZ_SHORT, 988126],
        ] as [$qid, $quizId, $aid]) {
            $q->execute(['id' => $qid, 'quiz' => $quizId, 'text' => 'char q ' . $qid]);
            $a->execute(['id' => $aid, 'quiz' => $quizId, 'qid' => $qid, 'text' => 'True', 'correct' => '1']);
            $a->execute(['id' => $aid + 50, 'quiz' => $quizId, 'qid' => $qid, 'text' => 'False', 'correct' => '0']);
        }
    }

    private static function newAttempt(string $user, int $quizId): void
    {
        self::$pdo->prepare('DELETE FROM quiz_takers WHERE username = :u AND quiz_id = :q')
            ->execute(['u' => $user, 'q' => $quizId]);
        self::$pdo->prepare(
            "INSERT INTO quiz_takers (username, quiz_id, marks, percentage, date_time, duration)
             VALUES (:u, :q, 0, '0', NOW() - INTERVAL 5 SECOND, 0)"
        )->execute(['u' => $user, 'q' => $quizId]);
    }

    /** @param list<int> $answerIds */
    private static function submit(string $user, int $quizId, int $totalQues, array $answerIds): array
    {
        $post = [
            'total_ques' => (string) $totalQues,
            'rollno' => $user,
            'quizID' => (string) $quizId,
        ];
        foreach ($answerIds as $i => $answerId) {
            $post['rads' . ($i + 1)] = (string) $answerId;
        }

        return self::request('POST', 'result.php', $post, self::$anonJar);
    }

    private static function storedResult(string $user, int $quizId): array
    {
        $stmt = self::$pdo->prepare('SELECT marks, percentage FROM quiz_takers WHERE username = :u AND quiz_id = :q');
        $stmt->execute(['u' => $user, 'q' => $quizId]);

        return $stmt->fetch() ?: [];
    }

    public function testDuplicateCorrectAnswerIdCountsOnlyOnce(): void
    {
        self::newAttempt('char_dup', self::QUIZ_FULL);

        // G1: the same correct answer id posted for both slots counts once: 1/2 = 50%.
        [$status, , $body] = self::submit('char_dup', self::QUIZ_FULL, 2, [988120, 988120]);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('1/2', $body);
        $this->assertSame(['marks' => 1, 'percentage' => '50'], self::storedResult('char_dup', self::QUIZ_FULL));
    }

    public function testClientChosenDenominatorIsRejected(): void
    {
        self::newAttempt('char_denom', self::QUIZ_FULL);

        // Server divisor is 2; posting total_ques=1 must redirect without scoring.
        [$status, $redirect] = self::submit('char_denom', self::QUIZ_FULL, 1, [988120]);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
        $this->assertSame(['marks' => 0, 'percentage' => '0'], self::storedResult('char_denom', self::QUIZ_FULL));
    }

    public function testAnswerIdFromAnotherQuizIsNotCounted(): void
    {
        self::newAttempt('char_foreign', self::QUIZ_SUBSET);

        // 988120 belongs to QUIZ_FULL, not QUIZ_SUBSET: G1 scores 0/1.
        [$status, , $body] = self::submit('char_foreign', self::QUIZ_SUBSET, 1, [988120]);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('0/1', $body);
        $this->assertSame(['marks' => 0, 'percentage' => '0'], self::storedResult('char_foreign', self::QUIZ_SUBSET));
    }

    public function testMissingAttemptRowRedirectsWithGenericError(): void
    {
        self::$pdo->exec("DELETE FROM quiz_takers WHERE username = 'char_no_attempt' AND quiz_id = " . self::QUIZ_FULL);

        [$status, $redirect] = self::submit('char_no_attempt', self::QUIZ_FULL, 2, [988120, 988121]);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
    }

    public function testUnknownQuizRedirectsWithGenericError(): void
    {
        [$status, $redirect] = self::submit('char_unknown', 999999, 1, [988120]);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
    }

    public function testSubsetQuizNormalPathIsFullScore(): void
    {
        self::newAttempt('char_subset', self::QUIZ_SUBSET);

        [$status, , $body] = self::submit('char_subset', self::QUIZ_SUBSET, 1, [988122]);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('1/1', $body);
        $this->assertSame(['marks' => 1, 'percentage' => '100'], self::storedResult('char_subset', self::QUIZ_SUBSET));
    }

    public function testShortBankNormalPathUsesRenderedCount(): void
    {
        self::newAttempt('char_short', self::QUIZ_SHORT);

        [$status, , $body] = self::submit('char_short', self::QUIZ_SHORT, 3, [988124, 988125, 988126]);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('3/3', $body);
        $this->assertSame(['marks' => 3, 'percentage' => '100'], self::storedResult('char_short', self::QUIZ_SHORT));
    }

    public function testZeroTotalQuesOnPopulatedQuizIsRejected(): void
    {
        self::newAttempt('char_zero_tamper', self::QUIZ_FULL);

        [$status, $redirect] = self::submit('char_zero_tamper', self::QUIZ_FULL, 0, []);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
        $this->assertSame(['marks' => 0, 'percentage' => '0'], self::storedResult('char_zero_tamper', self::QUIZ_FULL));
    }

    public function testNegativeTotalQuesIsRejectedAsTamper(): void
    {
        self::newAttempt('char_neg_tamper', self::QUIZ_FULL);

        [$status, $redirect] = self::submit('char_neg_tamper', self::QUIZ_FULL, -1, []);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
        $this->assertSame(['marks' => 0, 'percentage' => '0'], self::storedResult('char_neg_tamper', self::QUIZ_FULL));
    }

    public function testZeroQuestionQuizRetainsNoQuestionsRedirect(): void
    {
        [$status, $redirect] = self::submit('char_empty_bank', self::QUIZ_EMPTY, 0, []);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Weird%2C+but+it+seems+the+quiz+had+no+questions%21',
            $redirect
        );
    }

    public function testScoreWithZeroDivisorReturnsZeroPercent(): void
    {
        require_once dirname(__DIR__) . '/lib/Scoring.php';

        $this->assertSame(
            ['marks' => 0, 'percent' => 0],
            Scoring::score(self::$pdo, 0, [], self::QUIZ_FULL)
        );
    }

    public function testMissingKeysRedirectToStartPageMessage(): void
    {
        [$status, $redirect] = self::request('POST', 'result.php', [
            'rollno' => 'char_missing',
            'total_ques' => '1',
        ], self::$anonJar);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+This+is+the+start+Page%21%2C+So+enter+your+username+here+first',
            $redirect
        );
    }

    public function testPresentButEmptyValueRedirectsWithGenericError(): void
    {
        [$status, $redirect] = self::request('POST', 'result.php', [
            'rollno' => 'char_empty',
            'total_ques' => '',
            'quizID' => (string) self::QUIZ_FULL,
        ], self::$anonJar);

        $this->assertSame(302, $status);
        $this->assertSame(
            'index.php?user_msg=Hey%2C+Something+went+wrong%21+Tell+the+Admin%21%21',
            $redirect
        );
    }
}
