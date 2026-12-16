<?php
    define('APP_BOOT', true);

	/*
    Short Programming Quiz Framework
        Copyright (C) 2014  Rahul Jain
    */

    require_once __DIR__ . '/lib/Db.php';
    $pdo = Db::connect();

    require_once __DIR__ . '/lib/auth.php';
    $login_session = require_admin($pdo, 'Please Login First!');

    require_once __DIR__ . '/lib/csrf.php';
    csrf_verify();

    require_once __DIR__ . '/lib/headers.php';
    send_security_headers();

    require_once __DIR__ . '/lib/render.php';
    require_once __DIR__ . '/lib/audit.php';
    require_once __DIR__ . '/lib/ResetService.php';
    require_once __DIR__ . '/lib/QuestionBank.php';
	use function App\fetch_answers_by_question_ids;
	use function App\render_questions_table;
	use function App\render_results_table;


//inserting the questions into the database
 //checking if the required data has been filled
	require __DIR__ . '/lib/handlers/admin/desc.php';
?>


<?php
//showing the message back to the user after a transaction is completed
//stored raw; escaped once at the echo site
	$msg = "";
	if(isset($_GET['msg'])){
		$msg = $_GET['msg'];
	}

	if(isset($_POST['msg'])){
		$msg = $_POST['msg'];
	}
?>




<?php
//if resetTables is clicked
	require __DIR__ . '/lib/handlers/admin/resetTables.php';

?>



<?php
//When editaquestion is clicked
	require __DIR__ . '/lib/handlers/admin/editaquestion.php';
?>



<?php
//When editAQ is clicked
	$editQops = array();
	$gaq_question_id='';

	require __DIR__ . '/lib/handlers/admin/editAQ.php';

//When deleteSomeQuestions is clicked
	require __DIR__ . '/lib/handlers/admin/deleteSomeQuestions.php';
?>



<?php
//if deleteAdmin is clicked, check--
	require __DIR__ . '/lib/handlers/admin/deleteAdmin.php';
?>




<?php
//if defaultQuiz is clicked, check--
	require __DIR__ . '/lib/handlers/admin/defaultQuiz.php';
?>






<?php
//if clearResult is clicked, check--
	require __DIR__ . '/lib/handlers/admin/clearResult.php';
?>






<?php
//if reset is clicked, check--
	require __DIR__ . '/lib/handlers/admin/reset.php';
?>




<?php
//if deleteQuiz is clicked, check--
	require __DIR__ . '/lib/handlers/admin/deleteQuiz.php';
?>





<?php
//PHP to get everything for menu quiz Management!

	$quizSelect = "";
	$quizesMenu = "";

	$stmt = $pdo->query("SELECT id as quiz_id, quiz_name, display_questions, time_allotted FROM quizes");

	 //getting individual quiz's info!
	 	while($quizID_row = $stmt->fetch()){
			$m_quizID = $quizID_row['quiz_id'];
			$m_quiz_name = $quizID_row['quiz_name'];
			$m_disp_ques = $quizID_row['display_questions'];
			$m_time_alot = $quizID_row['time_allotted'];
		 //quiz names travel into single/double-quoted JS onclick args inside
		 //a double-quoted HTML attribute: JSON hex-encodes quotes/tags for the
		 //JS layer, then ENT_QUOTES encodes the result for the attribute layer
			$m_quiz_name_js = htmlspecialchars(json_encode($m_quiz_name, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES);
			$m_quiz_name_html = htmlspecialchars($m_quiz_name, ENT_QUOTES);
		 //getting options for the selecting quiz part of create/edit question
			$quizSelect .= ' <option value="'.$m_quizID.'">'.$m_quiz_name_html.'</option>';
		 //getting the quiz menu!
			$quizesMenu .= '<li>'.$m_quiz_name_html.' (Q='.$m_disp_ques.', T='.$m_time_alot.')
								<ul>
									<li>Quiz Settings
										<ul>
											<a href="javascript:default_quiz('.$m_quiz_name_js.')">
												<li>Set Default</li>
											</a>
											<a href="javascript:update_quiz('.$m_quiz_name_js.')">
												<li>Update Metadata</li>
											</a>
											<a href="javascript:delete_quiz('.$m_quiz_name_js.')">
												<li>Delete this Quiz</li>
											</a>
										</ul>
									</li>

									<li>Manage Questions
										<ul>
											<a href="javascript:view_questions('.$m_quiz_name_js.')">
												<li>View all Questions</li>
											</a>
											<a href="javascript:edit_question('.$m_quiz_name_js.')">
												<li>Edit a Question</li>
											</a>
											<a href="javascript:delete_some_questions('.$m_quiz_name_js.')">
												<li>Delete Some Questions</li>
											</a>
										</ul>
									</li>



									<li>Results
										<ul>
											<a href="javascript:top_users('.$m_quiz_name_js.')">
												<li>Result(Top 20)</li>
											</a>
											<a href="javascript:all_users('.$m_quiz_name_js.')">
												<li>Result(All)</li>
											</a>
											<a href="javascript:clear_result(\''.$m_quizID.'\')">
												<li>Clear the Result</li>
											</a>
											<a href="export_results.php?quiz='.(int) $m_quizID.'&amp;scope=top">
												<li>Export Top 20 (CSV)</li>
											</a>
											<a href="export_results.php?quiz='.(int) $m_quizID.'&amp;scope=all">
												<li>Export All (CSV)</li>
											</a>
										</ul>
									</li>
								</ul>
							</li>';
		}
?>




<?php
//PHP for showing Top 20 Users

	require __DIR__ . '/lib/handlers/admin/usersQuiz.php';
?>




<?php
//PHP for showing All Users

	require __DIR__ . '/lib/handlers/admin/usersAll.php';
?>




<?php
//T5.3 audit viewer: recent 50 rows for the collapsible admin panel

	require __DIR__ . '/lib/handlers/admin/auditRecent.php';
?>





<?php
//PHP for showing all the questions

	require __DIR__ . '/lib/handlers/admin/questionsQuiz.php';
?>




































<?php $page_title = 'Admin'; require __DIR__ . '/lib/views/head.php'; ?>
<?php require __DIR__ . '/lib/views/favicon.php'; ?>
<?php require __DIR__ . '/lib/views/admin-head-assets.php'; ?>

<?php require __DIR__ . '/lib/views/admin-menu.php'; ?>

<?php require __DIR__ . '/lib/views/admin-forms.php'; ?>

<?php require __DIR__ . '/lib/views/admin-footer.php'; ?>
