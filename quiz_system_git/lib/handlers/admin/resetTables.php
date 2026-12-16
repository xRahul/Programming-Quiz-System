<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['resetTables']) && $_POST['resetTables'] != ""){
		$resetT = $_POST['resetTables'];

		$resetT = preg_replace('/[^a-z]/', "", $resetT);

		if($resetT=='yes'){
			ResetService::resetAll($pdo);

            audit_log($pdo, 'reset_tables', 'all tables truncated; default admin restored');
		}

		echo "Alright then, your database is now reset! Just re-login with new ID.";
		exit();

	}
