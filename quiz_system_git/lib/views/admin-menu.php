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
							<a href="javascript:showDiv('tf', 'mc', 'quesans');">
								<li>True/False</li>
							</a>
							<a href="javascript:showDiv('mc', 'tf', 'quesans');">
								<li>Multiple Choice</li>
							</a>
						</ul>
						</li>
					<a href="javascript:view_questions('allthequestions');">
							<li>View All Questions</li>
						</a>
						<a href="javascript:edit_question('allthequestions');">
							<li>Edit a Question</li>
						</a>
						<a href="javascript:delete_some_questions('allthequestions');">
							<li>Delete Some Questions</li>
						</a>
					<a href="javascript:resetQuiz();">
							<li>Delete all Questions</li>
						</a>
					</ul>
			    </li>
				<li>Quiz Management
					<ul>
						<a href="javascript:open_overlay('regNewQuiz','regNewAdmin');">
							<li><span class="plus">+&nbsp;</span> Add New Quiz</li>
						</a>
						<?php echo $quizesMenu ?? ''; ?>
					</ul>
				</li>

				<li>Settings
				<ul>
					<a href="javascript:open_overlay('regNewAdmin','regNewQuiz');">
						<li>Register an Admin</li>
					</a>
					<a href="javascript:change_pass();">
						<li>Change Password</li>
					</a>
					<a href="javascript:open_overlay('regResetPass', 'regNewAdmin');">
						<li>Reset an Admin Password</li>
					</a>
					<a href="javascript:delete_account();">
						<li>Delete Your Account</li>
					</a>
					<a href="javascript:reset_tables();">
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
				<a href="javascript:{}" onclick="toggle_audit_panel();" class="myButton">Recent Activity</a>
				<div id="audit_wrap" style="display:none;">
					<div class="table-wrap">
						<table align="center" id="audit_table" style="width:100%;max-width:780px;">
						</table>
					</div>
				</div>
			</div>
		</div>
