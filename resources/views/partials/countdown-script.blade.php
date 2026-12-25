<script>
(function () {
    if (window.coinDeletionCountdownStarted) {
        return;
    }

    window.coinDeletionCountdownStarted = true;

    function format(seconds) {
        if (seconds < 60) {
            return 'Less than 1 minute';
        }

        var days = Math.floor(seconds / 86400);
        var hours = Math.floor((seconds % 86400) / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var parts = [];

        if (days > 0) {
            parts.push(days + ' ' + (days === 1 ? 'day' : 'days'));
        }

        if (hours > 0) {
            parts.push(hours + ' ' + (hours === 1 ? 'hour' : 'hours'));
        }

        if (minutes > 0) {
            parts.push(minutes + ' ' + (minutes === 1 ? 'minute' : 'minutes'));
        }

        return parts.length ? parts.join(', ') : 'Less than 1 minute';
    }

    function update() {
        document.querySelectorAll('[data-coin-deletion-deadline]').forEach(function (element) {
            var deadline = Date.parse(element.getAttribute('data-coin-deletion-deadline'));

            if (isNaN(deadline)) {
                return;
            }

            element.textContent = format(Math.max(0, Math.floor((deadline - Date.now()) / 1000)));
        });
    }

    update();
    window.setInterval(update, 15000);
})();
</script>
