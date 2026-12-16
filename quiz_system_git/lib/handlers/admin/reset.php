<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['reset']) && $_POST['reset'] != ""){
		$reset = preg_replace('/[^0-9]/', "", $_POST['reset']);

		ResetService::resetQuestions($pdo);

        audit_log($pdo, 'reset_questions', 'questions and answers truncated; quiz counters zeroed');

		echo "Thanks! The all quizes have now been reset back to 0 questions.";
		exit();
	}
