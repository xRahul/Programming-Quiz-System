<?php

declare(strict_types=1);

/**
 * Result scoring math. The divisor is derived server-side from the quiz's
 * rendered-question rule: min(display_questions, question bank count),
 * falling back to the bank count when display_questions is zero.
 */
final class Scoring
{
    /**
     * @return array{display_questions: int, question_count: int, divisor: int}|null
     *         null when the quiz row does not exist
     */
    public static function quizPlan(PDO $pdo, mixed $quizID): ?array
    {
        $stmt = $pdo->prepare('SELECT display_questions FROM quizes WHERE id = :id');
        $stmt->execute(['id' => $quizID]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = :id');
        $stmtCount->execute(['id' => $quizID]);
        $questionCount = (int) $stmtCount->fetchColumn();
        $display = (int) $row['display_questions'];
        $divisor = $display > 0 ? min($display, $questionCount) : $questionCount;

        return [
            'display_questions' => $display,
            'question_count' => $questionCount,
            'divisor' => $divisor,
        ];
    }

    /**
     * Score unique answer ids that belong to the quiz.
     *
     * @param list<mixed> $phpIds
     * @return array{marks: int, percent: int|float}
     */
    public static function score(PDO $pdo, mixed $totalQuestions, array $phpIds, mixed $quizID): array
    {
        if ((int) $totalQuestions <= 0) {
            return ['marks' => 0, 'percent' => 0];
        }

        $uniqueIds = array_values(array_unique($phpIds));
        $marks = 0;
        if (!empty($uniqueIds)) {
            $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));
            $stmtCheck = $pdo->prepare(
                "SELECT id, correct FROM answers WHERE quiz_id = ? AND id IN ($placeholders)"
            );
            $stmtCheck->execute(array_merge([$quizID], $uniqueIds));

            $correctMap = [];
            while ($qAnswer = $stmtCheck->fetch()) {
                $correctMap[$qAnswer['id']] = $qAnswer['correct'];
            }

            foreach ($uniqueIds as $pid) {
                if (isset($correctMap[$pid])) {
                    $marks += $correctMap[$pid];
                }
            }
        }

        $percent = ($marks / $totalQuestions) * 100;

        return ['marks' => $marks, 'percent' => $percent];
    }
}
