<?php
// Shows the ?message= or ?error= that an action redirected back with as a toast,
// then drops it from the address bar so a refresh doesn't show it again.
// ?undo= names a change that rememberUndo() kept: the toast gets an Undo button and stays.
$flashError = is_string($_GET['error'] ?? null) ? $_GET['error'] : '';
$flashText  = $flashError !== '' ? $flashError : (is_string($_GET['message'] ?? null) ? $_GET['message'] : '');
$undoToken  = is_string($_GET['undo'] ?? null) && isset($_SESSION['undo'][$_GET['undo']]) ? $_GET['undo'] : '';
$flashLabels = isset($_GET['labels']) && !empty($_SESSION['labels']['lines']) && $flashError === '';   // after a delivery
if ($flashText !== ''): ?>
<div class="toast-area">
    <div class="toast align-items-center<?php echo $flashError !== '' ? ' is-error' : ''; ?>" id="flashToast" role="<?php echo $flashError !== '' ? 'alert' : 'status'; ?>" aria-live="polite" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas <?php echo $flashError !== '' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>" aria-hidden="true"
                   style="color: <?php echo $flashError !== '' ? '#fff' : '#8FD9A8'; ?>"></i>
                <?php echo htmlspecialchars($flashText); ?>
            </div>
            <?php if ($flashLabels): ?><a class="toast-undo ms-auto" href="labels.php?delivery=1">Print labels</a><?php endif; ?>
            <?php if ($undoToken !== ''): ?>
            <form method="post" action="actions/undoChange.php" class="ms-auto">
                <?php echo csrfField(); ?>
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($returnQuery ?? ''); ?>">
                <button class="toast-undo" name="undo" value="<?php echo htmlspecialchars($undoToken); ?>">Undo</button>
            </form>
            <?php endif; ?>
            <button type="button" class="btn-close btn-close-white me-2 my-auto<?php echo $undoToken === '' && !$flashLabels ? ' ms-auto' : ''; ?>" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    bootstrap.Toast.getOrCreateInstance(document.getElementById('flashToast'), { delay: 5000, autohide: <?php echo $undoToken === '' && !$flashLabels ? 'true' : 'false'; ?> }).show();
    const url = new URL(window.location.href);
    url.searchParams.delete('message');
    url.searchParams.delete('error');
    url.searchParams.delete('undo');
    url.searchParams.delete('labels');
    window.history.replaceState(null, '', url.pathname + url.search);
});
</script>
<?php endif;
