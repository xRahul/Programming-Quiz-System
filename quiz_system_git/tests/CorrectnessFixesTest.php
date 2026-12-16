<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 correctness batch: regression tests for the small behavior fixes
 * (edit-question answer prefill, digit stripping in destructive handlers,
 * required-field validation of literal '0', truncated closing tag, message
 * escaping, quiz timer/validator JS, resubmission guard).
 */
final class CorrectnessFixesTest extends TestCase
{
    private const HOST = '127.0.0.1';
    private const PORT = 8095;
    private const ADMIN_USER = 'admin';
    private const ADMIN_PASS = '12345';
    private const FIXTURE_QID = 987001;

    private static string $base;
    private static string $authJar;
    /** @var resource|null */
    private static $server = null;
    private static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        require_live_db_credentials();
        self::$base = sprintf('http://%s:%d', self::HOST, self::PORT);
        self::$authJar = tempnam(sys_get_temp_dir(), 'p2fix_jar_');

        $docroot = dirname(__DIR__);
        $cmd = sprintf(
            '%s -S %s:%d -t %s',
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
        self::assertIsResource(self::$server, "Failed to start server: $cmd");

        $ready = false;
        for ($i = 0; $i < 50; $i++) {
            if ((int) proc_get_status(self::$server)['running'] !== 1) {
                break;
            }
            [$status] = self::request('GET', 'login.php');
            if ($status === 200) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        self::assertTrue($ready, 'PHP built-in server did not become ready on ' . self::$base);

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
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        @unlink(self::$authJar);
        self::$pdo = null;
    }

    public function testEditAqPrefillsRealMcAnswersNotUndefinedVar(): void
    {
        self::login();
        $token = self::sessionToken();

        // Explicit id keeps answers.question_id a valid FK reference to
        // questions.id.
        $stmtQ = self::$pdo->prepare(
            "INSERT INTO questions (id, quiz_id, question, code, code_type, type)
             VALUES (:qid, 1, 'P2 fixture MC question?', '', '', 'mc')"
        );
        $stmtQ->execute(['qid' => self::FIXTURE_QID]);
        $stmtA = self::$pdo->prepare(
            "INSERT INTO answers (quiz_id, question_id, answer, correct) VALUES (1, :qid, :answer, :correct)"
        );
        $answers = ['p2alpha', 'p2bravo', 'p2charlie', 'p2delta'];
        foreach ($answers as $i => $text) {
            $stmtA->execute([
                'qid' => self::FIXTURE_QID,
                'answer' => $text,
                'correct' => $i === 0 ? '1' : '0',
            ]);
        }

        try {
            [, , $body] = self::request('POST', 'admin.php', [
                'editAQ' => (string) self::FIXTURE_QID,
                'csrf_token' => $token,
            ]);

            // T4.5: the prefill ships as a JSON op list in #edit-state and is
            // applied by assets/js/admin.js instead of generated inline scripts.
            $this->assertSame(
                1,
                preg_match('/<script id="edit-state" type="application\/json">(.*?)<\/script>/s', $body, $island),
                'MC edit prefill must ship as the #edit-state JSON island'
            );
            $ops = json_decode((string) $island[1], true);
            $this->assertIsArray($ops, '#edit-state must decode to an op list');
            foreach ($answers as $i => $text) {
                $this->assertContains(
                    ['setValue', 'mcanswer' . ($i + 1), $text],
                    $ops,
                    'MC edit prefill must embed the real answer text'
                );
            }
            $this->assertStringNotContainsString('= null;', $body, '$gaq_answer undefined-variable artifact must be gone');
            $this->assertContains(['setChecked', 'mcans1'], $ops, 'correct option must be pre-checked');
        } finally {
            self::$pdo->prepare('DELETE FROM answers WHERE question_id = :qid')
                ->execute(['qid' => self::FIXTURE_QID]);
            self::$pdo->prepare('DELETE FROM questions WHERE id = :qid')
                ->execute(['qid' => self::FIXTURE_QID]);
        }
    }

    public function testClearResultStripsAllNonDigitsBeforeResolvingQuizId(): void
    {
        self::login();
        $token = self::sessionToken();
        $fixtureQuizId = 987002;

        // FK quiz_takers.quiz_id -> quizes.id needs a real parent row.
        self::$pdo->prepare(
            "INSERT INTO quizes (id, quiz_name, total_questions, display_questions, time_allotted, set_default)
             VALUES (:id, 'P2 clear-result fixture', 0, 1, 1, 0)"
        )->execute(['id' => $fixtureQuizId]);

        $stmtIns = self::$pdo->prepare(
            "INSERT INTO quiz_takers (username, percentage, date_time, quiz_id, duration, marks)
             VALUES (:username, '0', now(), :quizId, 0, 0)"
        );
        $usernames = ['p2clear_a', 'p2clear_b'];
        foreach ($usernames as $username) {
            $stmtIns->execute(['username' => $username, 'quizId' => $fixtureQuizId]);
        }
        $countFixture = static function () use ($fixtureQuizId): int {
            $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM quiz_takers WHERE quiz_id = :quizId');
            $stmt->execute(['quizId' => $fixtureQuizId]);

            return (int) $stmt->fetchColumn();
        };
        self::assertSame(2, $countFixture(), 'fixture rows must exist before the handler runs');

        try {
            // Two leading letters + trailing digits: a single-char strip leaves
            // 'x987002', which MySQL casts to 0 and misses the rows; full
            // non-digit stripping resolves the real id.
            [$status, , $body] = self::request('POST', 'admin.php', [
                'clearResult' => 'qx' . $fixtureQuizId,
                'csrf_token' => $token,
            ]);

            $this->assertSame(200, $status);
            $this->assertStringContainsString('Result has been cleared!', $body);
            $this->assertSame(0, $countFixture(), 'all fixture rows for the resolved quiz id must be deleted');
        } finally {
            self::$pdo->prepare('DELETE FROM quiz_takers WHERE quiz_id = :quizId')
                ->execute(['quizId' => $fixtureQuizId]);
            self::$pdo->prepare('DELETE FROM quizes WHERE id = :quizId')
                ->execute(['quizId' => $fixtureQuizId]);
        }
    }

    public function testNoSingleLeadingLetterRegexRemainsInAdminHandlers(): void
    {
        $src = file_get_contents(dirname(__DIR__) . '/admin.php');
        $this->assertNotFalse($src);
        $this->assertStringNotContainsString("/^[a-z]/", (string) $src, 'reset/clearResult handlers must strip all non-digits');
    }

    public function testCreateQuestionRejectsEmptyDescButAcceptsLiteralZero(): void
    {
        self::login();
        $token = self::sessionToken();
        $fixtureQuizId = $this->insertFixtureQuiz();

        try {
            // (a) empty desc with a '0' answer must be rejected (old guard was bypassed by the '0')
            [$status, , $body] = self::request('POST', 'admin.php', [
                'desc' => '',
                'code_desc' => '',
                'prog-lang' => '',
                'type' => 'tf',
                'quizID' => (string) $fixtureQuizId,
                'answer1' => 'True',
                'answer2' => '0',
                'iscorrect' => 'answer1',
                'csrf_token' => $token,
            ]);
            $this->assertSame(200, $status);
            $this->assertStringContainsString('All fields must be filled in', $body);
            $this->assertSame(0, $this->fixtureQuestionCount($fixtureQuizId), 'empty-desc submission must not create rows');

            // (b) literal '0' as question and as an answer option is legitimate content
            [$status, $redirect] = self::request('POST', 'admin.php', [
                'desc' => '0',
                'code_desc' => '',
                'prog-lang' => '',
                'type' => 'mc',
                'quizID' => (string) $fixtureQuizId,
                'answer1' => 'p2zero-opt',
                'answer2' => '0',
                'answer3' => 'p2three',
                'answer4' => 'p2four',
                'iscorrect' => 'answer1',
                'csrf_token' => $token,
            ]);
            $this->assertSame(302, $status, "literal-'0' content must pass validation");
            $this->assertStringContainsString('admin.php?msg=', (string) $redirect);

            $stmt = self::$pdo->prepare(
                'SELECT COUNT(*) FROM questions WHERE quiz_id = :quizId AND question = :question'
            );
            $stmt->execute(['quizId' => $fixtureQuizId, 'question' => '0']);
            $this->assertSame(1, (int) $stmt->fetchColumn(), "question row with literal '0' must exist");

            $stmt = self::$pdo->prepare(
                'SELECT COUNT(*) FROM answers a JOIN questions q ON a.question_id = q.id
                 WHERE q.quiz_id = :quizId AND a.answer = :answer'
            );
            $stmt->execute(['quizId' => $fixtureQuizId, 'answer' => '0']);
            $this->assertSame(1, (int) $stmt->fetchColumn(), "answer row with literal '0' must exist");
        } finally {
            $this->deleteFixtureQuiz($fixtureQuizId);
        }
    }

    public function testEditQuestionRejectsEmptyDescButAcceptsLiteralZero(): void
    {
        self::login();
        $token = self::sessionToken();
        $fixtureQuizId = $this->insertFixtureQuiz();
        $fixtureQid = 987005;

        // Explicit id keeps answers.question_id a valid FK reference.
        $stmtQ = self::$pdo->prepare(
            "INSERT INTO questions (id, quiz_id, question, code, code_type, type)
             VALUES (:qid, :quizId, 'P2 fixture original?', '', '', 'mc')"
        );
        $stmtQ->execute(['quizId' => $fixtureQuizId, 'qid' => $fixtureQid]);
        $stmtA = self::$pdo->prepare(
            "INSERT INTO answers (quiz_id, question_id, answer, correct) VALUES (:quizId, :qid, 'p2old-answer', '1')"
        );
        $stmtA->execute(['quizId' => $fixtureQuizId, 'qid' => $fixtureQid]);

        $baseParams = [
            'code_desc' => '',
            'prog-lang' => '',
            'type' => 'mc',
            'quizID' => (string) $fixtureQuizId,
            'questionID' => (string) $fixtureQid,
            'answer1' => 'p2zero-opt',
            'answer2' => '0',
            'answer3' => 'p2three',
            'answer4' => 'p2four',
            'iscorrect' => 'answer1',
            'csrf_token' => $token,
        ];

        try {
            // (c1) empty desc must be rejected and leave the stored row untouched
            [$status, , $body] = self::request('POST', 'editaquest.php', ['desc' => ''] + $baseParams);
            $this->assertSame(200, $status);
            $this->assertStringContainsString('All fields must be filled in', $body);

            $stmt = self::$pdo->prepare('SELECT question FROM questions WHERE id = :qid');
            $stmt->execute(['qid' => $fixtureQid]);
            $this->assertSame('P2 fixture original?', (string) $stmt->fetchColumn(), 'rejected update must not mutate the row');
            $this->assertSame(1, $this->fixtureAnswerCount($fixtureQid), 'rejected update must not touch answers');

            // (c2) literal '0' as question text is legitimate content and must save
            [$status, $redirect] = self::request('POST', 'editaquest.php', ['desc' => '0'] + $baseParams);
            $this->assertSame(302, $status, "literal-'0' content must pass validation");
            $this->assertStringContainsString('admin.php?msg=', (string) $redirect);

            $stmt = self::$pdo->prepare('SELECT question FROM questions WHERE id = :qid');
            $stmt->execute(['qid' => $fixtureQid]);
            $this->assertSame('0', (string) $stmt->fetchColumn(), "question text '0' must be stored");
            $this->assertSame(4, $this->fixtureAnswerCount($fixtureQid), 'answers must be rewritten on accepted update');

            $stmt = self::$pdo->prepare(
                "SELECT COUNT(*) FROM answers WHERE question_id = :qid AND answer = '0'"
            );
            $stmt->execute(['qid' => $fixtureQid]);
            $this->assertSame(1, (int) $stmt->fetchColumn(), "answer row with literal '0' must exist");
        } finally {
            self::$pdo->prepare('DELETE FROM answers WHERE question_id = :qid')->execute(['qid' => $fixtureQid]);
            self::$pdo->prepare('DELETE FROM questions WHERE id = :qid')->execute(['qid' => $fixtureQid]);
            $this->deleteFixtureQuiz($fixtureQuizId);
        }
    }

    public function testEditQuestionMissingDescRedirectsWithLegacyMessage(): void
    {
        self::login();

        [$status, $redirect] = self::request('GET', 'editaquest.php');

        $this->assertSame(302, $status);
        $this->assertSame(self::$base . '/admin.php?msg=Sorry%2C+but+Something+went+wrong', $redirect);
    }

    public function testEditQuestionInvalidCorrectOptionRejectedWithoutWipingAnswers(): void
    {
        self::login();
        $token = self::sessionToken();
        $fixtureQuizId = $this->insertFixtureQuiz();
        $fixtureQid = 987006;

        self::$pdo->prepare(
            "INSERT INTO questions (id, quiz_id, question, code, code_type, type)
             VALUES (:qid, :quizId, 'P2 invalid-correct original?', '', '', 'tf')"
        )->execute(['quizId' => $fixtureQuizId, 'qid' => $fixtureQid]);
        $stmtA = self::$pdo->prepare(
            "INSERT INTO answers (quiz_id, question_id, answer, correct) VALUES (:quizId, :qid, :answer, :correct)"
        );
        $stmtA->execute(['quizId' => $fixtureQuizId, 'qid' => $fixtureQid, 'answer' => 'True', 'correct' => '1']);
        $stmtA->execute(['quizId' => $fixtureQuizId, 'qid' => $fixtureQid, 'answer' => 'False', 'correct' => '0']);

        try {
            [$status, , $body] = self::request('POST', 'editaquest.php', [
                'desc' => 'P2 invalid-correct edited?',
                'code_desc' => '',
                'prog-lang' => '',
                'type' => 'tf',
                'quizID' => (string) $fixtureQuizId,
                'questionID' => (string) $fixtureQid,
                'answer1' => 'True',
                'answer2' => 'False',
                'answer3' => '',
                'answer4' => '',
                'iscorrect' => 'answer3',
                'csrf_token' => $token,
            ]);

            $this->assertSame(200, $status);
            $this->assertStringContainsString('important data to submit your question is missing', $body);

            $stmt = self::$pdo->prepare('SELECT question FROM questions WHERE id = :qid');
            $stmt->execute(['qid' => $fixtureQid]);
            $this->assertSame('P2 invalid-correct original?', (string) $stmt->fetchColumn());
            $this->assertSame(2, $this->fixtureAnswerCount($fixtureQid), 'rejected update must not delete answers');
        } finally {
            self::$pdo->prepare('DELETE FROM answers WHERE question_id = :qid')->execute(['qid' => $fixtureQid]);
            self::$pdo->prepare('DELETE FROM questions WHERE id = :qid')->execute(['qid' => $fixtureQid]);
            $this->deleteFixtureQuiz($fixtureQuizId);
        }
    }

    public function testQuizPageEndsWithClosedHtmlTag(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__) . '/quiz.php');
        $nonBlank = array_values(array_filter(
            explode("\n", $src),
            static fn (string $line): bool => trim($line) !== ''
        ));
        $this->assertNotEmpty($nonBlank);
        $this->assertSame('</html>', trim((string) end($nonBlank)), 'quiz.php must end with a closed </html> tag');
    }

    #[DataProvider('messageFlowProvider')]
    public function testUserMessagesCarryNoBackslashArtifacts(string $flow): void
    {
        self::login();
        $token = self::sessionToken();
        $newPass = 'p2-temp-pass-' . bin2hex(random_bytes(3));

        if ($flow === 'register') {
            [$status, $redirect] = self::request('POST', 'register.php', [
                'login' => self::ADMIN_USER,
                'password' => $newPass,
                'csrf_token' => $token,
            ]);
        } elseif ($flow === 'changePassword') {
            $stmtHash = self::$pdo->prepare('SELECT password FROM admins WHERE username = :username');
            $stmtHash->execute(['username' => self::ADMIN_USER]);
            $originalHash = (string) $stmtHash->fetchColumn();
            try {
                [$status, $redirect] = self::request('POST', 'changePassword.php', [
                    'login' => self::ADMIN_USER,
                    'password' => $newPass,
                    'csrf_token' => $token,
                ]);
            } finally {
                self::$pdo->prepare('UPDATE admins SET password = :hash WHERE username = :username')
                    ->execute(['hash' => $originalHash, 'username' => self::ADMIN_USER]);
            }
        } elseif ($flow === 'addNewQuiz') {
            [$status, $redirect] = self::request('POST', 'addNewQuiz.php', [
                'quizName' => 'LEVEL1(EASY)',
                'quizTime' => '30',
                'numQues' => '22',
                'csrf_token' => $token,
            ]);
        } else { // updateExistingQuiz
            $stmtRow = self::$pdo->query("SELECT display_questions, time_allotted FROM quizes WHERE quiz_name = 'LEVEL2(HARD)'");
            $originalRow = $stmtRow->fetch();
            try {
                [$status, $redirect] = self::request('POST', 'updateExistingQuiz.php', [
                    'quizName' => 'LEVEL2(HARD)',
                    'quizTime' => (string) $originalRow['time_allotted'],
                    'numQues' => (string) $originalRow['display_questions'],
                    'csrf_token' => $token,
                ]);
            } finally {
                self::$pdo->prepare(
                    'UPDATE quizes SET display_questions = :dq, time_allotted = :ta WHERE quiz_name = :name'
                )->execute([
                    'dq' => $originalRow['display_questions'],
                    'ta' => $originalRow['time_allotted'],
                    'name' => 'LEVEL2(HARD)',
                ]);
            }
        }

        $this->assertSame(302, $status, "$flow must succeed and redirect");
        $this->assertStringContainsString('admin.php?', (string) $redirect);
        $this->assertStringNotContainsString('%5C', (string) $redirect, "$flow message must not carry a backslash");
        parse_str((string) parse_url((string) $redirect, PHP_URL_QUERY), $query);
        $msg = $query['msg'] ?? $query['user_msg'] ?? '';
        $this->assertNotSame('', $msg, "$flow must set a message");
        $this->assertStringNotContainsString('\\ ', $msg, "decoded $flow message must have no '\\ ' artifact");
    }

    public static function messageFlowProvider(): array
    {
        return [
            ['register'],
            ['changePassword'],
            ['addNewQuiz'],
            ['updateExistingQuiz'],
        ];
    }

    public function testQuizTimerUsesIntervalAndStopsOnSubmit(): void
    {
        // T4.5 follow-up: the countdown lives in assets/js/quiz.js since the
        // inline scripts were externalized for a strict script-src CSP.
        $src = (string) file_get_contents(dirname(__DIR__) . '/assets/js/quiz.js');

        $this->assertStringNotContainsString('setTimeout(', $src, 'timer must not use the string-eval setTimeout form');
        $this->assertStringContainsString('setInterval(render_time, 1000)', $src, 'countdown must tick via a function-reference interval');
        $this->assertStringContainsString('clearInterval(time_again)', $src, 'an interval-clearing stop_timer must exist');
        $this->assertSame(
            1,
            preg_match('/function quiz_submit\(\)\{.*?stop_timer\(\);.*?\}/s', $src),
            'the submit path must stop the timer'
        );
    }

    public function testIndexSubmitValidatorReturnsFalseInsteadOfExit(): void
    {
        // T4.5 follow-up: submit() lives in assets/js/index.js since the
        // inline scripts were externalized for a strict script-src CSP.
        $src = (string) file_get_contents(dirname(__DIR__) . '/assets/js/index.js');
        $page = (string) file_get_contents(dirname(__DIR__) . '/index.php');
        $this->assertSame(
            1,
            preg_match('/function submit\(\)\{(?:(?!function ).)*?return false;.*?\}/s', $src),
            'submit() must bail with return false on invalid rollno'
        );
        $this->assertStringNotContainsString('exit();', $src . $page, 'browser-side exit() is a no-op and must be gone');
    }

    private function insertFixtureQuiz(): int
    {
        $fixtureQuizId = 987004;
        self::$pdo->prepare(
            "INSERT INTO quizes (id, quiz_name, total_questions, display_questions, time_allotted, set_default)
             VALUES (:id, 'P2 fixture quiz', 0, 5, 10, 0)"
        )->execute(['id' => $fixtureQuizId]);

        return $fixtureQuizId;
    }

    private function deleteFixtureQuiz(int $fixtureQuizId): void
    {
        self::$pdo->prepare('DELETE FROM answers WHERE quiz_id = :quizId')->execute(['quizId' => $fixtureQuizId]);
        self::$pdo->prepare('DELETE FROM questions WHERE quiz_id = :quizId')->execute(['quizId' => $fixtureQuizId]);
        self::$pdo->prepare('DELETE FROM quizes WHERE id = :quizId')->execute(['quizId' => $fixtureQuizId]);
    }

    private function fixtureQuestionCount(int $quizId): int
    {
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = :quizId');
        $stmt->execute(['quizId' => $quizId]);

        return (int) $stmt->fetchColumn();
    }

    private function fixtureAnswerCount(int $questionId): int
    {
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM answers WHERE question_id = :qid');
        $stmt->execute(['qid' => $questionId]);

        return (int) $stmt->fetchColumn();
    }

    public function testResultResubmissionGuardBlocksSecondSubmission(): void
    {
        $rollno = 'p2resub_' . bin2hex(random_bytes(4));

        $stmtAns = self::$pdo->query(
            "SELECT id FROM answers WHERE quiz_id = 2 AND correct = '1' ORDER BY id LIMIT 3"
        );
        $answerIds = $stmtAns->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(3, $answerIds, 'seed quiz 2 must have at least 3 correct answers for this fixture');

        // Start the quiz: creates the duration=0 row via the public flow.
        [$status, $redirect] = self::request('POST', 'quiz.php', ['rollno' => $rollno]);
        $this->assertSame(200, $status, 'quiz.php should render the quiz page, got redirect to ' . $redirect);

        // result.php derives the recorded duration (and the replay guard) from
        // TIMESTAMPDIFF(SECOND, date_time, now()); make sure the submission
        // lands in a later second than the taker insert even under load.
        sleep(2);

        $rowState = static function () use ($rollno): array {
            $stmt = self::$pdo->prepare(
                'SELECT COUNT(*) AS rows_count, MAX(duration) AS max_duration, MAX(marks) AS marks FROM quiz_takers WHERE username = :username'
            );
            $stmt->execute(['username' => $rollno]);

            return (array) $stmt->fetch();
        };

        try {
            // Seed quiz 2 displays min(10, 9 questions) = 9 slots (Step G1 server divisor).
            $post = [
                'total_ques' => '9',
                'rollno' => $rollno,
                'quizID' => '2',
                'rads1' => $answerIds[0],
                'rads2' => $answerIds[1],
                'rads3' => $answerIds[2],
            ];

            [$status, , $body] = self::request('POST', 'result.php', $post);
            $this->assertSame(200, $status, 'first submission must render the result page');
            $this->assertStringContainsString('You scored', $body);

            $afterFirst = $rowState();
            $this->assertSame(1, (int) $afterFirst['rows_count']);
            $this->assertGreaterThan(0, (int) $afterFirst['max_duration'], 'first submission must record a duration');
            $this->assertGreaterThan(0, (int) $afterFirst['marks'], 'marks must be recorded once');

            [$status, $redirect] = self::request('POST', 'result.php', $post);
            $this->assertSame(302, $status, 'replayed submission must be blocked');
            $this->assertStringContainsString('user_msg=', (string) $redirect);
            parse_str((string) parse_url((string) $redirect, PHP_URL_QUERY), $query);
            $this->assertStringContainsStringIgnoringCase('re-submission', (string) ($query['user_msg'] ?? ''));

            $afterSecond = $rowState();
            $this->assertSame($afterFirst, $afterSecond, 'replayed submission must not touch the recorded row');
        } finally {
            self::$pdo->prepare('DELETE FROM quiz_takers WHERE username = :username')
                ->execute(['username' => $rollno]);
        }
    }

    private static function login(): void
    {
        @unlink(self::$authJar);
        touch(self::$authJar);
        [$status, $redirect] = self::request('POST', 'login_check.php', [
            'login' => self::ADMIN_USER,
            'password' => self::ADMIN_PASS,
        ]);
        self::assertSame(302, $status, 'admin login should redirect');
        self::assertStringContainsString('admin.php', (string) $redirect, 'admin login should succeed');
    }

    private static function sessionToken(): string
    {
        [, , $body] = self::request('GET', 'admin.php');
        if (preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $body, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    /**
     * @param array<string, string> $post
     * @return array{0: int, 1: string, 2: string} [http status, redirect URL ('' if none), body]
     */
    private static function request(string $method, string $path, array $post = []): array
    {
        $args = [
            'curl', '-s', '--max-redirs', '0',
            '-X', $method,
            '-A', 'CorrectnessFixesTest/1.0',
            '-b', self::$authJar,
            '-c', self::$authJar,
            '-w', "\n%{http_code} %{redirect_url}",
            self::$base . '/' . $path,
        ];
        if ($post !== []) {
            array_splice($args, count($args) - 1, 0, ['--data', http_build_query($post)]);
        }

        $descriptors = [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']];
        $proc = proc_open($args, $descriptors, $pipes);
        self::assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($proc);

        $nl = strrpos($out, "\n");
        self::assertNotFalse($nl, "curl produced no status line for $method $path");
        $parts = explode(' ', trim(substr($out, $nl + 1)), 2);

        return [(int) ($parts[0] ?? 0), trim($parts[1] ?? ''), rtrim(substr($out, 0, $nl))];
    }
}
