<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['questionsQuiz']) && $_POST['questionsQuiz'] != ""){
		$questionsQ = $_POST['questionsQuiz'];

        $get_quiz_id = '';
		$isAll = ($questionsQ == 'allthequestions');

        if(!$isAll) {
            $stmt = $pdo->prepare("SELECT id as quiz_id FROM quizes WHERE quiz_name = :quizName");
            $stmt->execute(['quizName' => $questionsQ]);
            $row = $stmt->fetch();
            $get_quiz_id = $row['quiz_id'];
        }

		if($isAll) {
			$stmt = $pdo->query("SELECT questions.*, quizes.quiz_name FROM questions JOIN quizes ON questions.quiz_id = quizes.id ORDER BY questions.id");
        } else {
            $stmt = $pdo->prepare("SELECT questions.*, quizes.quiz_name FROM questions JOIN quizes ON questions.quiz_id = quizes.id WHERE questions.quiz_id = :quizID ORDER BY questions.id");
            $stmt->execute(['quizID' => $get_quiz_id]);
        }

			$rows = $stmt->fetchAll();
			if($isAll){
				foreach($rows as $idx => $r){
					$rows[$idx]['_all'] = true;
				}
			}

			echo render_questions_table($rows, fetch_answers_by_question_ids($pdo, array_column($rows, 'id')), 'none');
			exit();
	}
