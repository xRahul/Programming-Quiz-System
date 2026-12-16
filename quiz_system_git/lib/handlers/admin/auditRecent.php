<?php

use function App\fetch_answers_by_question_ids;
use function App\render_questions_table;
use function App\render_results_table;

defined('APP_BOOT') || exit;

/** @var PDO $pdo */

if(isset($_POST['auditRecent']) && $_POST['auditRecent'] != ""){
		$stmt = $pdo->query("SELECT created_at, actor, action, detail FROM audit_log ORDER BY id DESC LIMIT 50");

		echo ' <tr align="center">
					<th>Time</th>
					<th>Actor</th>
					<th>Action</th>
					<th>Detail</th>
				</tr>
			 ';

		$any = false;
		while($row = $stmt->fetch()){
			$any = true;
			echo '<tr align="center">
					  <td>' . htmlspecialchars((string) $row['created_at'], ENT_QUOTES) . '</td>
					  <td>' . htmlspecialchars((string) $row['actor'], ENT_QUOTES) . '</td>
					  <td>' . htmlspecialchars((string) $row['action'], ENT_QUOTES) . '</td>
					  <td>' . htmlspecialchars((string) $row['detail'], ENT_QUOTES) . '</td>
				  </tr>
				 ';
		}

		if(!$any){
			echo '<tr><td colspan="4">No activity recorded yet.</td></tr>';
		}
		exit();
	}
