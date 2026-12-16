<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['deleteAdmin']) && $_POST['deleteAdmin'] != ""){
		$deleteA = $_POST['deleteAdmin'];

        $stmt = $pdo->prepare("DELETE FROM admins WHERE username = :username");
        $stmt->execute(['username' => $deleteA]);

	//verifying the delete via the DML row count itself
		if($stmt->rowCount() < 1){
			echo "Sorry, there was a problem deleting the /".htmlspecialchars($deleteA, ENT_QUOTES)."/ admin. Please try again later.";
			exit();
		}else{
			audit_log($pdo, 'delete_admin', $deleteA);
			echo "Alright! The admin /".htmlspecialchars($deleteA, ENT_QUOTES)."/ has now been deleted. You just have to logout now!";
			exit();
		}
	}
