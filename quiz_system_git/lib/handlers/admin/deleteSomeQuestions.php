<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['deleteSomeQuestions']) && $_POST['deleteSomeQuestions'] != ""){
		$deleteSQ = $_POST['deleteSomeQuestions'];

        $get_quiz_id = '';
        if($deleteSQ != 'allthequestions') {
            $stmt = $pdo->prepare("SELECT id as quiz_id FROM quizes WHERE quiz_name = :quizName");
            $stmt->execute(['quizName' => $deleteSQ]);
            $row = $stmt->fetch();
            $get_quiz_id = $row['quiz_id'];
        }

		$isAll = ($deleteSQ == 'allthequestions');

		if($isAll) {
			$stmt = $pdo->query("SELECT questions.*, quizes.quiz_name FROM questions LEFT JOIN quizes ON questions.quiz_id = quizes.id ORDER BY questions.id");
        } else {
            $stmt = $pdo->prepare("SELECT questions.*, quizes.quiz_name FROM questions LEFT JOIN quizes ON questions.quiz_id = quizes.id WHERE questions.quiz_id = :quizID ORDER BY questions.id");
            $stmt->execute(['quizID' => $get_quiz_id]);
        }

			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
			if($isAll){
				foreach($rows as $idx => $r){
					$rows[$idx]['_all'] = true;
				}
			}

			echo render_questions_table($rows, fetch_answers_by_question_ids($pdo, array_column($rows, 'id')), 'checkbox');
			exit();
	}
