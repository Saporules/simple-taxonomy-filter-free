jQuery(document).ready(function ($) {
    // Admin Tabs
    $('.nav-tab').click(function (e) {
        e.preventDefault();
        $('.nav-tab').removeClass('nav-tab-active');
        $(this).addClass('nav-tab-active');
        $('.tab-content').hide();
        $($(this).attr('href')).show();
    });

    // Copy Shortcode functionality
    $('#stff-copy-shortcode').click(function (e) {
        e.preventDefault();
        const text = $('#stff-shortcode-text').text();
        const $status = $('#stff-copy-status');

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                showCopySuccess($status);
            }).catch(err => {
                console.error('Copy failed', err);
                fallbackCopyTextToClipboard(text, $status);
            });
        } else {
            fallbackCopyTextToClipboard(text, $status);
        }
    });

    function showCopySuccess($status) {
        $status.fadeIn(200);
        setTimeout(() => $status.fadeOut(500), 2000);
    }

    function fallbackCopyTextToClipboard(text, $status) {
        const textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.position = "fixed";
        textArea.style.left = "-9999px";
        textArea.style.top = "0";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            const successful = document.execCommand('copy');
            if (successful) showCopySuccess($status);
        } catch (err) {
            console.error('Fallback copy failed', err);
        }
        document.body.removeChild(textArea);
    }

    // Select All Chips
    $('.stff-select-all-chips').on('change', function () {
        const isChecked = $(this).is(':checked');
        $(this).closest('.stff-admin-child-group').find('input[type="checkbox"]').prop('checked', isChecked);
    });
});
