<?php
// The server-wide notice is configured in the parent heuristConfigIni.php.
global $heuristMessageOfTheDay;

$message = $heuristMessageOfTheDay['text'] ?? '';
$expiresAt = $heuristMessageOfTheDay['expiresAt'] ?? null;
if (!is_string($message) || trim($message) === ''
    || ($expiresAt !== null && (!is_int($expiresAt) || $expiresAt <= time()))) {
    return;
}
?>
<dialog id="heurist-message-of-the-day" aria-labelledby="heurist-message-of-the-day-title"
        style="box-sizing:border-box;width:min(36rem,calc(100% - 2rem));max-height:calc(100% - 2rem);padding:1.5rem;">
    <h2 id="heurist-message-of-the-day-title" style="margin-top:0;">Message of the day</h2>
    <div style="white-space:pre-line;overflow-wrap:anywhere;line-height:1.5;"><?= htmlspecialchars(trim($message), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
    <form method="dialog" style="margin-top:1.25rem;">
        <button type="submit" autofocus>Close</button>
    </form>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('heurist-message-of-the-day');
    if (window.self !== window.top || typeof dialog.showModal !== 'function') {
        return;
    }

    const now = new Date();
    const day = [now.getFullYear(), now.getMonth() + 1, now.getDate()].join('-');
    const storageKey = 'heurist.messageOfTheDay.lastShown';
    let storage;

    try {
        storage = window.localStorage;
        if (storage.getItem(storageKey) === day) {
            return;
        }
    } catch {
        // The notice can still display if the browser blocks storage.
    }

    dialog.showModal();
    try {
        storage?.setItem(storageKey, day);
    } catch {
        // The browser may show the notice again if it cannot record the day.
    }
})();
</script>
