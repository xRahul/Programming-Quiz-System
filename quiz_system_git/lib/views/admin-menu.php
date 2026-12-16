<?php defined('APP_BOOT') || exit; ?>	<body style="font-family: Arial;">

		<?php require __DIR__ . '/header.php'; ?>


		<div id="admin_menu">
		<p style="color:#06F;" id="msg">
			<?php echo htmlspecialchars($msg ?? '', ENT_QUOTES); ?>
		</p>
			<br><br>
			<ul>
				<span id="Hello">Hello, <a href="admin.php"><span id="usr"><?php echo htmlspecialchars($login_session ?? '', ENT_QUOTES); ?>!</span></a></span>

				<a href="index.php" target="_blank">
					<li>Quiz Homepage</li>
				</a>

				<li>Manage Questions
					<ul>
						<li>Create a Question
							<ul>
							<a href="#" data-admin-action="showDiv" data-arg1="tf" data-arg2="mc" data-arg3="quesans">
								<li>True/False</li>
							</a>
							<a href="#" data-admin-action="showDiv" data-arg1="mc" data-arg2="tf" data-arg3="quesans">
								<li>Multiple Choice</li>
							</a>
						</ul>
						</li>
					<a href="#" data-admin-action="view_questions" data-arg1="allthequestions">
							<li>View All Questions</li>
						</a>
						<a href="#" data-admin-action="edit_question" data-arg1="allthequestions">
							<li>Edit a Question</li>
						</a>
						<a href="#" data-admin-action="delete_some_questions" data-arg1="allthequestions">
							<li>Delete Some Questions</li>
						</a>
					<a href="#" data-admin-action="resetQuiz">
							<li>Delete all Questions</li>
						</a>
					</ul>
			    </li>
				<li>Quiz Management
					<ul>
						<a href="#" data-admin-action="open_overlay" data-arg1="regNewQuiz" data-arg2="regNewAdmin">
							<li><span class="plus">+&nbsp;</span> Add New Quiz</li>
						</a>
						<?php echo $quizesMenu ?? ''; ?>
					</ul>
				</li>

				<li>Settings
				<ul>
					<a href="#" data-admin-action="open_overlay" data-arg1="regNewAdmin" data-arg2="regNewQuiz">
						<li>Register an Admin</li>
					</a>
					<a href="#" data-admin-action="change_pass">
						<li>Change Password</li>
					</a>
					<a href="#" data-admin-action="open_overlay" data-arg1="regResetPass" data-arg2="regNewAdmin">
						<li>Reset an Admin Password</li>
					</a>
					<a href="#" data-admin-action="delete_account">
						<li>Delete Your Account</li>
					</a>
					<a href="#" data-admin-action="reset_tables">
						<li>Reset all Tables</li>
					</a>
					<a href="logout.php">
						<li>LogOut</li>
					</a>
				</ul>
				</li>
			</ul>

		    <br /><br />

		    <span id="resetBtnMsg"></span>

		    <div id="audit_panel">
				<a href="#" data-admin-action="toggle_audit_panel" class="myButton">Recent Activity</a>
				<div id="audit_wrap" style="display:none;">
					<div class="table-wrap">
						<table align="center" id="audit_table" style="width:100%;max-width:780px;">
						</table>
					</div>
				</div>
			</div>
		</div>
