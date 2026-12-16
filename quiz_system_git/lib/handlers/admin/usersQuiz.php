<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['usersQuiz']) && $_POST['usersQuiz'] != ""){
		$usersQ = $_POST['usersQuiz'];

        $stmt = $pdo->prepare("SELECT id as quiz_id FROM quizes WHERE quiz_name = :quizName");
        $stmt->execute(['quizName' => $usersQ]);
        $row = $stmt->fetch();
		$get_quiz_id = $row['quiz_id'];

        $stmt = $pdo->prepare("SELECT * FROM quiz_takers WHERE quiz_id = :quizID ORDER BY marks desc, duration asc");
        $stmt->execute(['quizID' => $get_quiz_id]);

		echo render_results_table($stmt->fetchAll(), 20);
		exit();
	}
