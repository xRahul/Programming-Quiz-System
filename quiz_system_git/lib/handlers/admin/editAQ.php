<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['editAQ']) && $_POST['editAQ'] != ""){
		$editAQ = $_POST['editAQ'];
		$editAQ = preg_replace('/[^0-9]/', "", $editAQ);

	 //getting everything about the question
        $stmt = $pdo->prepare("SELECT * FROM questions WHERE id=:questionID");
        $stmt->execute(['questionID' => $editAQ]);
		$getaquestion_row = $stmt->fetch();

		$gaq_id = $getaquestion_row['id'];
		$gaq_quiz_id = $getaquestion_row['quiz_id'];
		$gaq_question_id = $getaquestion_row['id'];
		$gaq_question = $getaquestion_row['question'];
		$gaq_code_editor = $getaquestion_row['code'];
		$gaq_code_type = $getaquestion_row['code_type'];
		$gaq_type = $getaquestion_row['type'];
	 //storage is raw since migration 005b + T4.4: no decode needed

        $stmtAns = $pdo->prepare("SELECT * FROM answers WHERE question_id=:questionID");
        $stmtAns->execute(['questionID' => $editAQ]);


	 //if question is true/false type
		if($gaq_type=='tf'){
			$editQops[] = array('showDiv', 'tf', 'mc', 'quesans');
			$editQops[] = array('setValue', 'quizIDtf', $gaq_quiz_id);
			$editQops[] = array('setValue', 'tfDesc', $gaq_question);
		 //if there's programming code attached to the question, add this
			if($gaq_code_type!=""){
				$editQops[] = array('setValue', 'prog-lang-tf', $gaq_code_type);
				$editQops[] = array('changeEditor', $gaq_code_type);
				$editQops[] = array('editorValue', 'tfeditor', $gaq_code_editor);
			}
		 //getting answers of T/F questions
			$ga_index=1;
			while($getanswers_row = $stmtAns->fetch()){
				$ga_answer = $getanswers_row['answer'];
				$ga_correct = $getanswers_row['correct'];

				if($ga_correct==1 && $ga_answer=="True"){
					$editQops[] = array('setChecked', 'tfans1');
				}
				else if($ga_correct==1 && $ga_answer=="False"){
					$editQops[] = array('setChecked', 'tfans2');
				}
				$ga_index++;
			}

		 //changing the submit button and action
			$editQops[] = array('setAction', 'addQuestion', 'editaquest.php');
			$editQops[] = array('setLabel', 'addToQuizTF', 'Save');

		}

	 //if the question is multiple choice!
		else if($gaq_type=='mc'){
			$editQops[] = array('showDiv', 'mc', 'tf', 'quesans');
			$editQops[] = array('setValue', 'quizIDmc', $gaq_quiz_id);
			$editQops[] = array('setValue', 'mcdesc', $gaq_question);
			if($gaq_code_type!=""){
				$editQops[] = array('setValue', 'prog-lang-mc', $gaq_code_type);
				$editQops[] = array('changeEditor', $gaq_code_type);
				$editQops[] = array('editorValue', 'mceditor', $gaq_code_editor);
			}

			$ga_index=1;
			while($getanswers_row = $stmtAns->fetch()){
				$ga_answer = $getanswers_row['answer'];
				$ga_correct = $getanswers_row['correct'];

				if($ga_correct==1){
					$editQops[] = array('setChecked', 'mcans'.$ga_index);
				}

				$editQops[] = array('setValue', 'mcanswer'.$ga_index, $ga_answer);

				$ga_index++;
			}

			$editQops[] = array('setAction', 'addMcQuestion', 'editaquest.php');
			$editQops[] = array('setLabel', 'addToQuizMC', 'Save');

		}
	}
