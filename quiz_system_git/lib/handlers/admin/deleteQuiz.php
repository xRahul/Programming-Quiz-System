<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['deleteQuiz']) && $_POST['deleteQuiz'] != ""){
		$deleteQ = $_POST['deleteQuiz'];

	//resolving the quiz id
        $stmt = $pdo->prepare("SELECT id as quiz_id FROM quizes WHERE quiz_name = :quizName");
        $stmt->execute(['quizName' => $deleteQ]);
        $row = $stmt->fetch();
        $qz_id = $row['quiz_id'];

	 //transactional cascade: quiz -> questions -> answers
		try{
			$pdo->beginTransaction();

			$stmtDel = $pdo->prepare("DELETE FROM quizes WHERE id = :quizID");
			$stmtDel->execute(['quizID' => $qz_id]);

			$stmtDelQ = $pdo->prepare("DELETE FROM questions WHERE quiz_id = :quizID");
			$stmtDelQ->execute(['quizID' => $qz_id]);

			$stmtDelA = $pdo->prepare("DELETE FROM answers WHERE quiz_id = :quizID");
			$stmtDelA->execute(['quizID' => $qz_id]);

			$pdo->commit();
		}catch(Throwable $e){
			if($pdo->inTransaction()){
				$pdo->rollBack();
			}
			echo "Sorry, there was a problem deleting the /".htmlspecialchars($deleteQ)."/ quiz. Please try again later.";
			exit();
		}

	 //verifying the delete via the DML row count itself
		if((int) $stmtDel->rowCount() < 1)
			echo "Sorry, there was a problem deleting the /".htmlspecialchars($deleteQ)."/ quiz. Please try again later.";
		else{
			audit_log($pdo, 'delete_quiz', $deleteQ);
			echo "Thanks! The quiz /".htmlspecialchars($deleteQ)."/ has now been deleted.";
		}

		exit();
	}
