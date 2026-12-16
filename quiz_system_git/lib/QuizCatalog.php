<?php

declare(strict_types=1);

/**
 * Read model for quiz catalogue lookups shared by public pages.
 */
final class QuizCatalog
{
    /** @return array<string, mixed>|false */
    public static function defaultQuiz(PDO $pdo): array|false
    {
        $stmt = $pdo->query(
            'SELECT id as quiz_id, display_questions, time_allotted, quiz_name FROM quizes WHERE set_default=1'
        );

        return $stmt->fetch();
    }
}
