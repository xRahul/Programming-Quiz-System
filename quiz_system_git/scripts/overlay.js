//hiding the overlay
    function close_overlay(){
        document.getElementById('video').style.display='none';
        document.getElementById('fade').style.display='none';
        var player = document.getElementById('video_player');
        if (player && typeof player.load === 'function') {
            player.load();
        }
    }

//showing the overlay
    function open_overlay(){
        document.getElementById('video').style.display='block';
        document.getElementById('fade').style.display='block';
    }
// CSP-safe interaction wiring: pages expose data-overlay-open / data-overlay-close
document.addEventListener('click', function (e) {
    var target = e.target && e.target.closest
        ? e.target.closest('[data-overlay-open], [data-overlay-close]')
        : null;
    if (!target) {
        return;
    }
    e.preventDefault();
    if (target.hasAttribute('data-overlay-close')) {
        close_overlay();
    } else {
        open_overlay();
    }
});
