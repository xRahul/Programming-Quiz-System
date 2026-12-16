<?php

declare(strict_types=1);

/**
 * Shared question validation and persistence core for the admin insert flow,
 * editaquest.php and JSON import. It never reads superglobals, echoes, or
 * exits: callers own HTTP responses and legacy user messages.
 */
final class QuestionBank
{
    /**
     * Validate and normalize the legacy add/edit question form.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed> error is null|iscorrect|type|fields
     */
    public static function validateForm(array $post, bool $requireIds): array
    {
        if (!isset($post['iscorrect']) || $post['iscorrect'] == '') {
            return ['error' => 'iscorrect'];
        }
        if (!isset($post['type']) || $post['type'] == '') {
            return ['error' => 'type'];
        }

        $question = $post['desc'];
        $program = $post['code_desc'];
        $programType = $post['prog-lang'];
        $answer1 = $post['answer1'];
        $answer2 = $post['answer2'];
        $answer3 = $post['answer3'];
        $answer4 = $post['answer4'];
        $type = (string) preg_replace('/[^a-z]/', '', (string) $post['type']);
        $quizID = (string) preg_replace('/[^0-9]/', '', (string) $post['quizID']);
        $questionID = '';
        if ($requireIds) {
            $questionID = (string) preg_replace('/[^0-9]/', '', (string) $post['questionID']);
        }
        $isCorrect = (string) preg_replace('/[^0-9a-z]/', '', (string) $post['iscorrect']);

        if ($type !== 'tf' && $type !== 'mc') {
            return ['error' => 'type'];
        }

        $missing = false;
        if ($type == 'tf') {
            $missing = $question == '' || $answer1 == '' || $answer2 == '' || $isCorrect == '';
            if ($requireIds) {
                $missing = $missing || $questionID == '' || $quizID == '';
            }
        }
        if ($type == 'mc') {
            $missing = $question == '' || $answer1 == '' || $answer2 == ''
                || $answer3 == '' || $answer4 == '' || $isCorrect == '';
            if ($requireIds) {
                $missing = $missing || $questionID == '' || $quizID == '';
            }
        }
        if ($missing) {
            return ['error' => 'fields'];
        }

        $validCorrect = $type === 'tf'
            ? ['answer1', 'answer2']
            : ['answer1', 'answer2', 'answer3', 'answer4'];
        if (!in_array($isCorrect, $validCorrect, true)) {
            return ['error' => 'iscorrect'];
        }

        return [
            'error' => null,
            'question' => $question,
            'program' => $program,
            'programType' => $programType,
            'answer1' => $answer1,
            'answer2' => $answer2,
            'answer3' => $answer3,
            'answer4' => $answer4,
            'type' => $type,
            'quizID' => $quizID,
            'questionID' => $questionID,
            'isCorrect' => $isCorrect,
        ];
    }

    /**
     * Resolve legacy form answer ordering for the marked correct option.
     *
     * @return list<array{0: mixed, 1: string}>
     */
    public static function answerRows(
        mixed $type,
        mixed $isCorrect,
        mixed $answer1,
        mixed $answer2,
        mixed $answer3,
        mixed $answer4
    ): array {
        $answerRows = [];
        if ($type == 'tf') {
            if ($isCorrect == 'answer1') {
                $answerRows = [[$answer1, '1'], [$answer2, '0']];
            } elseif ($isCorrect == 'answer2') {
                $answerRows = [[$answer2, '1'], [$answer1, '0']];
            }
        } elseif ($type == 'mc') {
            if ($isCorrect == 'answer1') {
                $answerRows = [[$answer1, '1'], [$answer2, '0'], [$answer3, '0'], [$answer4, '0']];
            } elseif ($isCorrect == 'answer2') {
                $answerRows = [[$answer2, '1'], [$answer1, '0'], [$answer3, '0'], [$answer4, '0']];
            } elseif ($isCorrect == 'answer3') {
                $answerRows = [[$answer3, '1'], [$answer1, '0'], [$answer2, '0'], [$answer4, '0']];
            } elseif ($isCorrect == 'answer4') {
                $answerRows = [[$answer4, '1'], [$answer1, '0'], [$answer2, '0'], [$answer3, '0']];
            }
        }

        if ($answerRows === []) {
            throw new InvalidArgumentException('Invalid question type or correct-answer option.');
        }

        return $answerRows;
    }

    /**
     * Transactional create: question -> quiz counter -> answers.
     *
     * @param list<array{0: mixed, 1: mixed}> $answerRows
     */
    public static function create(
        PDO $pdo,
        mixed $quizID,
        mixed $question,
        mixed $program,
        mixed $programType,
        mixed $type,
        array $answerRows
    ): int {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO questions (quiz_id, question, code, code_type, type)
                 VALUES (:quizID, :question, :program, :programType, :type)'
            );
            $stmt->execute([
                'quizID' => $quizID,
                'question' => $question,
                'program' => $program,
                'programType' => $programType,
                'type' => $type,
            ]);
            $lastId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare('UPDATE quizes SET total_questions=total_questions+1 WHERE id=:quizID LIMIT 1');
            $stmt->execute(['quizID' => $quizID]);

            if (!empty($answerRows)) {
                self::insertAnswers($pdo, $quizID, $lastId, $answerRows);
            }

            $pdo->commit();
            return $lastId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Transactional edit: update question -> delete old answers -> insert answers.
     *
     * @param list<array{0: mixed, 1: mixed}> $answerRows
     */
    public static function update(
        PDO $pdo,
        mixed $questionID,
        mixed $quizID,
        mixed $question,
        mixed $program,
        mixed $programType,
        mixed $type,
        array $answerRows
    ): void {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'UPDATE questions SET quiz_id=:quizID, question=:question, code=:program, code_type=:programType, type=:type WHERE id=:q_id'
            );
            $stmt->execute([
                'quizID' => $quizID,
                'question' => $question,
                'program' => $program,
                'programType' => $programType,
                'type' => $type,
                'q_id' => $questionID,
            ]);

            $stmtDel = $pdo->prepare('DELETE FROM answers WHERE question_id=:q_id');
            $stmtDel->execute(['q_id' => $questionID]);

            if (!empty($answerRows)) {
                self::insertAnswers($pdo, $quizID, $questionID, $answerRows);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Insert one questions row and return its id (import path). */
    public static function insertQuestionRow(
        PDO $pdo,
        mixed $quizID,
        mixed $question,
        mixed $code,
        mixed $codeType,
        mixed $type
    ): int {
        $stmt = $pdo->prepare(
            'INSERT INTO questions (quiz_id, question, code, code_type, type)
             VALUES (:quizID, :question, :code, :codeType, :type)'
        );
        $stmt->execute([
            'quizID' => $quizID,
            'question' => $question,
            'code' => $code,
            'codeType' => $codeType,
            'type' => $type,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Insert answer rows as [answer, correct] pairs.
     *
     * @param list<array{0: mixed, 1: mixed}> $answerRows
     */
    public static function insertAnswers(PDO $pdo, mixed $quizID, mixed $questionID, array $answerRows): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO answers (quiz_id, question_id, answer, correct)
             VALUES (:quizID, :questionID, :answer, :correct)'
        );
        foreach ($answerRows as $answerRow) {
            $stmt->execute([
                'quizID' => $quizID,
                'questionID' => $questionID,
                'answer' => $answerRow[0],
                'correct' => $answerRow[1],
            ]);
        }
    }
}
