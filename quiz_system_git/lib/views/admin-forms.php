<?php defined('APP_BOOT') || exit; ?>
		<?php $type = 'tf'; require __DIR__ . '/question-form.php'; ?>


		<?php $type = 'mc'; require __DIR__ . '/question-form.php'; ?>


		<div class="content" id="quesans"  style="margin-bottom: 100px;">
			<form id="deleteedit" name="deleteedit" action="deleteSomeQues.php" method="POST">
				<?php echo csrf_field(); ?>
				<div class="table-wrap">
					<table align="center" id="quesans_table" style="width:100%;max-width:780px;">
					</table>
				</div>
			</form>
		</div>


		<div id="register" class="white_content">

            <form action="register.php" class="login" method="POST" name="reg_name" id="regNewAdmin">
			<?php echo csrf_field(); ?>
			<p>
			      <label class="reg_label" for="login">Choose a Username:</label>
			      <input type="text" name="login" id="login" required="required">
			    </p>
			    <p>
			      <label class="reg_label" for="password">Choose a Password:</label>
			      <input type="password" name="password" id="password" required="required">
			    </p>
			    <p class="login-submit">
			      <button  onClick="submit_admin()" id="reg_button" class="login-button">Register</button>
			    </p>
			    <p id="required"></p>
			</form>

			<form action="addNewQuiz.php" class="newQuiz" method="POST" name="newQuiz_name" id="regNewQuiz">
				<?php echo csrf_field(); ?>
				<p>
			      <label class="reg_label" for="quizName">Quiz Name:</label><br>
			      <input type="text" name="quizName" id="quizName" required="required">
			    </p>
			    <p>
			      <label class="reg_label" for="quizTime">Time Allotted:</label><br>
			      <input type="text" name="quizTime" id="quizTime" required="required">
			    </p>
			    <p>
			      <label class="reg_label" for="numQues">No. of Questions to Display:</label><br>
			      <input type="text" name="numQues" id="numQues" required="required">
			    </p>
			    <p class="addQuiz-submit">
			      <button  onClick="submit()" id="addQuiz_button" class="addQuiz-button">Add</button>
			    </p>
			    <p id="required"></p>
			</form>

			<form action="reset_password.php" class="login" method="POST" name="reset_pass_name" id="regResetPass" style="display:none;">
				<?php echo csrf_field(); ?>
				<p>
			      <label class="reg_label" for="reset_username">Admin Username:</label><br>
			      <input type="text" name="username" id="reset_username" required="required">
			    </p>
			    <p>
			      <label class="reg_label" for="new_password">New Password (min 6 chars):</label><br>
			      <input type="password" name="new_password" id="new_password" required="required">
			    </p>
			    <p class="login-submit">
			      <button type="submit" class="login-button">Reset Password</button>
			    </p>
			</form>

        </div>



        <div id="fade_overlay">
            <a href="javascript:close_overlay();" style="cursor: default;">
                <div id="fade" class="black_overlay">
                </div>
            </a>
        </div>
