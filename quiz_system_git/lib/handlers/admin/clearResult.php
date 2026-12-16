<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['clearResult']) && $_POST['clearResult'] != ""){
		$clearR = preg_replace('/[^0-9]/', "", $_POST['clearResult']);

	//deleting; the DELETE row count is the verification (zero rows remain either way)
        $stmt = $pdo->prepare("DELETE FROM quiz_takers WHERE quiz_id=:quizID");
        $stmt->execute(['quizID' => $clearR]);

        audit_log($pdo, 'clear_result', 'quiz_id=' . $clearR);

		echo "Result has been cleared!";
		exit();
	}
