<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['desc'])){
		$form = QuestionBank::validateForm($_POST, false);
		if($form['error'] === 'iscorrect'){
			echo "Sorry, important data to submit your question is missing. Please press back in your browser and try again and make sure you select a correct answer for the question.";
			exit();
		}
		if($form['error'] === 'type'){
			echo "Sorry, there was an error parsing the form. Please press back in your browser and try again";
			exit();
		}
		if($form['error'] === 'fields'){
			echo "Sorry, All fields must be filled in to add a new question to the quiz. Please press back in your browser and try again.";
			exit();
		}

		$answerRows = QuestionBank::answerRows(
			$form['type'],
			$form['isCorrect'],
			$form['answer1'],
			$form['answer2'],
			$form['answer3'],
			$form['answer4']
		);

	 //transactional write: question -> quiz counter -> answers
		try{
			$lastId = QuestionBank::create(
				$pdo,
				$form['quizID'],
				$form['question'],
				$form['program'],
				$form['programType'],
				$form['type'],
				$answerRows
			);
		}catch(Throwable $e){
			$msg = 'Sorry, something went wrong while saving the question. Please try again.';
			header('location: admin.php?msg='.urlencode($msg));
			exit();
		}

		if(!empty($answerRows)){
			$msg = 'Thanks, question no.'.$lastId.' has been added';
			header('location: admin.php?msg='.urlencode($msg));
			exit();
		}
	}
