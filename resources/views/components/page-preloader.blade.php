<div id="pz-page-preloader" aria-hidden="true" style="position:fixed;inset:0;z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;background:#ffffff;transition:opacity 0.35s ease,visibility 0.35s ease;">
    <div style="position:relative;width:76px;height:76px;display:flex;align-items:center;justify-content:center;">
        <div style="position:absolute;inset:0;border-radius:9999px;border:3px solid rgba(20,0,251,0.12);border-top-color:#1400FB;animation:pz-spin 0.85s linear infinite;"></div>
        <img src="{{ asset('logo/pzfav.jpg') }}" alt="{{ config('app.name') }}" style="width:48px;height:48px;border-radius:9999px;object-fit:cover;box-shadow:0 4px 12px rgba(20,0,251,0.12);">
    </div>
    <span style="margin-top:14px;font-size:12px;font-weight:600;letter-spacing:0.12em;text-transform:uppercase;color:#1400FB;">{{ config('app.name') }}</span>
</div>

<style>
    @keyframes pz-spin {
        to { transform: rotate(360deg); }
    }
    #pz-page-preloader.pz-preloader-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }
</style>

<script>
    (function () {
        var hidePreloader = function () {
            var el = document.getElementById('pz-page-preloader');
            if (!el || el.classList.contains('pz-preloader-hidden')) return;
            el.classList.add('pz-preloader-hidden');
            setTimeout(function () {
                if (el && el.parentNode) el.style.display = 'none';
            }, 400);
        };

        if (document.readyState === 'complete') {
            hidePreloader();
        } else {
            window.addEventListener('load', hidePreloader, { once: true });
            document.addEventListener('DOMContentLoaded', function () {
                setTimeout(hidePreloader, 1200);
            }, { once: true });
        }

        window.addEventListener('pageshow', function (e) {
            if (e.persisted) hidePreloader();
        });

        setTimeout(hidePreloader, 2500);
    })();
</script>

