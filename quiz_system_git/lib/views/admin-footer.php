<?php defined('APP_BOOT') || exit; ?>        <br><BR><BR><BR><br><BR><BR><BR>

		<?php $footer_video_link = false; ?><?php require __DIR__ . '/footer.php'; ?>












    <!-- Script for the codeMirror api -->
	<!-- Page config + per-request state for assets/js/admin.js (CSP-safe JSON islands) -->
	<script id="admin-boot" type="application/json"><?php echo json_encode(array('login_session' => $login_session ?? ''), JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<?php if (!empty($editQops)): ?>	<script id="edit-state" type="application/json"><?php echo json_encode($editQops, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<?php endif; ?>
	<script src="assets/js/code-highlight.js"></script>
	<script src="assets/js/admin.js"></script>


	</body>
</html>
