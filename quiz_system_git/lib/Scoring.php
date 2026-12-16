<?php

declare(strict_types=1);

/**
 * Result scoring math. Extracted behavior-identical from result.php:
 * duplicate/foreign answer ids and the caller-supplied total still behave
 * exactly as before until Step G1 changes them with sign-off.
 */
final class Scoring
{
    /**
     * @param list<mixed> $phpIds
     * @return array{marks: int, percent: int|float}
     */
    public static function score(PDO $pdo, mixed $totalQuestions, array $phpIds): array
    {
        $marks = 0;
        if (!empty($phpIds)) {
            $uniqueIds = array_unique($phpIds);
            $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));
            $stmtCheck = $pdo->prepare("SELECT id, correct FROM answers WHERE id IN ($placeholders)");
            $stmtCheck->execute(array_values($uniqueIds));

            $correctMap = [];
            while ($qAnswer = $stmtCheck->fetch()) {
                $correctMap[$qAnswer['id']] = $qAnswer['correct'];
            }

            foreach ($phpIds as $pid) {
                if (isset($correctMap[$pid])) {
                    $marks += $correctMap[$pid];
                }
            }
        }

        $percent = ($marks / $totalQuestions) * 100;

        return ['marks' => $marks, 'percent' => $percent];
    }
}
