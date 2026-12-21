@php($goBackClass = $goBackClass ?? 'inline-block px-4 py-2 bg-slate-500 hover:bg-slate-700 text-white font-bold rounded-sm shadow-sm transition-colors')
<button type="button" id="go-back-button" hidden data-show-class="{{ $goBackClass }}">
    Go Back
</button>
<script>
    (function () {
        var button = document.getElementById('go-back-button');
        if (!button) {
            return;
        }
        var referrer = document.referrer;
        var sameOrigin = false;
        try {
            sameOrigin = referrer !== '' && new URL(referrer).origin === window.location.origin;
        } catch (e) {
            sameOrigin = false;
        }
        if (!sameOrigin || referrer === window.location.href) {
            return;
        }
        button.className = button.getAttribute('data-show-class');
        button.hidden = false;
        button.addEventListener('click', function () {
            if (history.length > 1) {
                history.back();
            } else {
                window.location.href = referrer;
            }
        });
    })();
</script>
