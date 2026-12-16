<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['defaultQuiz']) && $_POST['defaultQuiz'] != ""){
		$defaultQ = $_POST['defaultQuiz'];

	 ///////Updating value of set_default in quizes
        $pdo->exec("UPDATE quizes SET set_default=0 WHERE set_default=1");

        $stmt = $pdo->prepare("UPDATE quizes SET set_default=1 WHERE quiz_name=:quizName");
        $stmt->execute(['quizName' => $defaultQ]);


 //verifying the update via the DML row count itself
		if($stmt->rowCount() < 1){
			echo "Sorry, there was a problem setting /".htmlspecialchars($defaultQ, ENT_QUOTES)."/ default. Please try again later.";
			exit();
		}else{
			echo "Thanks! The quiz, /".htmlspecialchars($defaultQ, ENT_QUOTES)."/ has now been set as default.";
			exit();
		}
	}
