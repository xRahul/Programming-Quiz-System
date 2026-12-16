<?php

//inserting the questions into the database
 //checking if the required data has been filled
	require_once __DIR__ . '/lib/Db.php';
	$pdo = Db::connect();

	require_once __DIR__ . '/lib/auth.php';
	require_admin($pdo);

	require_once __DIR__ . '/lib/csrf.php';
	csrf_verify();

	require_once __DIR__ . '/lib/QuestionBank.php';

	if(isset($_POST['desc'])){
		$form = QuestionBank::validateForm($_POST, true);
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

	 //transactional write: update question -> delete answers -> insert answers
		try{
			QuestionBank::update(
				$pdo,
				$form['questionID'],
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
			$msg = 'Thanks, question no.'.$form['questionID'].' has been edited';
			header('location: admin.php?msg='.urlencode($msg));
			exit();
		}
	}else{
        $user_msg = 'Sorry, but Something went wrong';
        header('location: admin.php?msg='.urlencode($user_msg));
        exit();
    }
?>
