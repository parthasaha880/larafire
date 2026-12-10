{{--
  Loads ECharts once per page. Prefer local host asset when published;
  otherwise CDN. Call window.larafireLoadEcharts(fn) from page scripts.
--}}
@once
<script>
window.larafireLoadEcharts = window.larafireLoadEcharts || function (callback) {
    if (typeof callback !== 'function') {
        return;
    }

    if (typeof echarts !== 'undefined') {
        callback();
        return;
    }

    window.__larafireEchartsQueue = window.__larafireEchartsQueue || [];
    window.__larafireEchartsQueue.push(callback);

    if (window.__larafireEchartsLoading) {
        return;
    }

    window.__larafireEchartsLoading = true;

    var script = document.createElement('script');
    script.src = @json(larafire_echarts_src());
    script.async = true;
    script.onload = function () {
        var queue = window.__larafireEchartsQueue || [];
        window.__larafireEchartsQueue = [];
        window.__larafireEchartsLoading = false;
        queue.forEach(function (cb) {
            try { cb(); } catch (error) { console.error(error); }
        });
    };
    script.onerror = function () {
        window.__larafireEchartsLoading = false;
        console.error('Larafire: failed to load ECharts from', script.src);
    };
    document.head.appendChild(script);
};
</script>
@endonce
